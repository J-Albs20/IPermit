<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\Permit;
use App\Models\ReceiptInfo;
use App\Services\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PermitController extends Controller
{
    /**
     * New Sanitary Permit. One request creates the establishment (or finds it again by entity number), keeps its
     * employees, and issues the permit: SP-YYYY-00000, issued today, expiring on the last day of the year.
     * Renewal: send the existing establishment_id; only the receipt and the signatories are asked again.
     */
    public function store(Request $request)
    {
        // Stored as NEW / RENEWAL, whatever case the form sends.
        $request->merge(['application_type' => strtoupper(trim((string) $request->input('application_type')))]);
        $renewal = $request->input('application_type') === 'RENEWAL';

        $data = $request->validate([
            'application_type' => ['required', Rule::in(Permit::APPLICATION_TYPES)],
            'establishment_id' => [$renewal ? 'required' : 'nullable', 'exists:establishments,id'],

            'entity_no' => [$renewal ? 'nullable' : 'required', 'string', 'max:15'],
            'etracs_id' => ['nullable', 'string', 'max:100'],
            'business_name' => [$renewal ? 'nullable' : 'required', 'string', 'max:200'],
            'owner_name' => ['nullable', 'string', 'max:200'],
            'nature_of_business' => ['nullable', 'string', 'max:200'],
            'classification' => [$renewal ? 'nullable' : 'required', Rule::in(Establishment::CLASSIFICATIONS)],
            'street' => ['nullable', 'string', 'max:200'],
            'barangay' => [$renewal ? 'nullable' : 'required', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'night_shift' => ['nullable', 'boolean'],

            'employees' => ['nullable', 'array', 'max:500'],
            'employees.*.entity_no' => ['required', 'string', 'max:15'],
            'employees.*.full_name' => ['required', 'string', 'max:150'],
            'employees.*.occupation' => ['nullable', 'string', 'max:100'],
            'employees.*.employment_status' => ['nullable', 'string', 'max:50'],
            'employees.*.employment_type' => ['nullable', 'string', 'max:50'],

            'inspector_id' => ['required', Rule::exists('personnel', 'id')->where('role', 'inspector')],
            'physician_id' => ['required', Rule::exists('personnel', 'id')->where('role', 'physician')],
            'or_no' => ['required', 'string', 'max:11'],
            'or_amount' => ['required', 'numeric', 'min:0'],
            'or_date' => ['required', 'date'],
            'cedula_no' => ['nullable', 'string', 'max:11'],
            'cedula_amount' => ['nullable', 'numeric', 'min:0'],
            'cedula_date' => ['nullable', 'required_with:cedula_no', 'date'],
        ]);

        $permit = DB::transaction(function () use ($data, $renewal, $request) {
            $est = $renewal
                ? Establishment::findOrFail($data['establishment_id'])
                : $this->upsertEstablishment($data);

            $today = now()->startOfDay();
            $year = $today->year;

            if ($est->permits()->whereYear('created_at', $year)->exists()) {
                abort(422, "{$est->business_name} already has a sanitary permit for {$year}.");
            }

            foreach ($data['employees'] ?? [] as $emp) {
                $est->employees()->updateOrCreate(['entity_no' => $emp['entity_no']], $emp);
            }

            $permit = $est->permits()->create([
                'permit_id' => DocumentNumber::permit($year),
                'application_type' => $data['application_type'],
                'type_establishment' => $est->typeLabel(),
                'status' => $data['application_type'],
                'created_by' => $request->user()?->entity_no,
                'issued_at' => $today,
                'expires_at' => $today->copy()->endOfYear(),
                'inspector_id' => $data['inspector_id'],
                'physician_id' => $data['physician_id'],
            ]);
            $this->saveReceipts($permit, $data);

            return $permit;
        });

        return response()->json($permit->load('receipts', 'business', 'inspector', 'physician'), 201);
    }

    /** Fix the receipt or the signatories of an issued permit. */
    public function update(Request $request, Permit $permit)
    {
        $data = $request->validate([
            'or_no' => ['required', 'string', 'max:11'],
            'or_amount' => ['required', 'numeric', 'min:0'],
            'or_date' => ['required', 'date'],
            'cedula_no' => ['nullable', 'string', 'max:11'],
            'cedula_amount' => ['nullable', 'numeric', 'min:0'],
            'cedula_date' => ['nullable', 'required_with:cedula_no', 'date'],
            'inspector_id' => ['required', Rule::exists('personnel', 'id')->where('role', 'inspector')],
            'physician_id' => ['required', Rule::exists('personnel', 'id')->where('role', 'physician')],
        ]);
        $permit->update(['inspector_id' => $data['inspector_id'], 'physician_id' => $data['physician_id']]);
        $this->saveReceipts($permit, $data);

        return response()->json($permit->load('receipts', 'business', 'inspector', 'physician'));
    }

    public function destroy(Permit $permit)
    {
        $permit->delete();

        return response()->json(['message' => 'Permit deleted.']);
    }

    /** The official receipt (required) and the cedula (optional) of a permit, kept in receipt_info. */
    private function saveReceipts(Permit $permit, array $data): void
    {
        ReceiptInfo::record($permit->permit_id, ReceiptInfo::OFFICIAL, $data['or_no'], $data['or_date'], $data['or_amount']);
        ReceiptInfo::record($permit->permit_id, ReceiptInfo::CEDULA, $data['cedula_no'] ?? null, $data['cedula_date'] ?? null, $data['cedula_amount'] ?? 0);
    }

    private function upsertEstablishment(array $d): Establishment
    {
        $fields = collect($d)->only([
            'etracs_id', 'business_name', 'owner_name', 'nature_of_business', 'classification',
            'street', 'barangay', 'city', 'province', 'latitude', 'longitude', 'night_shift',
        ])->all();

        $est = Establishment::withTrashed()->where('entity_no', $d['entity_no'])->first();
        abort_if($est?->trashed(), 422, 'This establishment is in Deleted items. Ask an admin to restore it first.');
        if ($est) {
            // Same business again (e.g. a renewal typed as New): refresh its details, keep its pin if none was sent.
            $est->update(array_filter($fields, fn ($v) => $v !== null && $v !== ''));

            return $est;
        }

        return Establishment::create(['entity_no' => $d['entity_no']] + $fields);
    }
}
