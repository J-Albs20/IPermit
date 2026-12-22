<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\ReceiptInfo;
use App\Services\DocumentNumber;
use App\Services\HealthCardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Health certificates. A certificate does not need an establishment: it can be issued to any person, with the
 * place of work typed or chosen (optional).
 */
class HealthCardController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'entity_no' => ['nullable', 'string', 'max:15'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'affiliation' => ['nullable', Rule::in(['with', 'without'])],
            'status' => ['nullable', Rule::in(['Active', 'Expiring', 'Expired'])],
            'per_page' => ['nullable', 'string'],
        ]);
        $today = now()->toDateString();
        $window = now()->addDays(config('sanitary.expiring_days'))->toDateString();

        $query = HealthCard::query()
            ->when($f['entity_no'] ?? null, fn ($q, $v) => $q->where('employee', $v))
            ->when($f['year'] ?? null, fn ($q, $v) => $q->whereYear('created_at', $v))
            ->when(($f['affiliation'] ?? null) === 'with', fn ($q) => $q->whereNotNull('permit_id'))
            ->when(($f['affiliation'] ?? null) === 'without', fn ($q) => $q->whereNull('permit_id'))
            ->when(($f['status'] ?? null) === 'Expired', fn ($q) => $q->where('date_expiration', '<', $today))
            ->when(($f['status'] ?? null) === 'Expiring', fn ($q) => $q->whereBetween('date_expiration', [$today, $window]))
            ->when(($f['status'] ?? null) === 'Active', fn ($q) => $q->where('date_expiration', '>', $window))
            ->when($f['q'] ?? null, function ($q, $term) {
                $like = '%'.$term.'%';
                $q->where(fn ($w) => $w->where('full_name', 'like', $like)->orWhere('healthcard_id', 'like', $like)
                    ->orWhere('employee', 'like', $like)->orWhere('place_work', 'like', $like));
            })
            ->orderByDesc('created_at')->orderByDesc('healthcard_id');

        if (($f['per_page'] ?? null) === 'all') {
            return response()->json(['data' => $query->limit(2000)->get()]);
        }

        return response()->json($query->paginate(min(max((int) ($f['per_page'] ?? 15), 5), 100)));
    }

    public function show(HealthCard $healthCard)
    {
        return response()->json(HealthCardService::document($healthCard));
    }

    public function store(Request $request)
    {
        $d = $this->validated($request);
        $address = $this->takeAddress($d);
        $receipt = $this->takeReceipt($d);
        $year = now()->year;

        if (! empty($d['entity_no']) && HealthCardService::findThisYear($d['entity_no'], $year)) {
            abort(422, "{$d['full_name']} already has a health certificate for {$year}.");
        }

        $card = DB::transaction(function () use ($d, $year, $address, $receipt) {
            $establishment = ! empty($d['establishment_id']) ? Establishment::find($d['establishment_id']) : null;

            // A card for a registered establishment also puts the person on that establishment's employee list.
            if ($establishment && ! empty($d['entity_no'])) {
                $establishment->employees()->updateOrCreate(
                    ['entity_no' => $d['entity_no']],
                    ['full_name' => $d['full_name'], 'occupation' => $d['occupation'] ?? null]
                );
            }

            $card = HealthCard::create([
                'hc_no' => DocumentNumber::healthCard($year),
                'issued_at' => now()->toDateString(),
                'expires_at' => now()->endOfYear()->toDateString(),
                // Typed or picked address; left empty it is copied from the establishment.
                'work_address' => $address ?: ($establishment ? array_filter([
                    'street' => $establishment->street, 'barangay' => $establishment->barangay,
                    'city' => $establishment->city, 'province' => $establishment->province,
                ]) ?: null : null),
            ] + $d);
            ReceiptInfo::record($card->healthcard_id, ReceiptInfo::OFFICIAL, $receipt['or_no'], $receipt['or_date'], $receipt['or_amount']);

            return $card;
        });

        return response()->json(HealthCardService::document($card), 201);
    }

    /** Correct the person's details or the signatories of an issued certificate. The number and dates stay. */
    public function update(Request $request, HealthCard $healthCard)
    {
        $d = $this->validated($request);
        unset($d['establishment_id']);
        $receipt = $this->takeReceipt($d);
        $d['work_address'] = $this->takeAddress($d);
        $d['place_work'] = null; // worked out again from the address when there is one
        $healthCard->update($d);
        ReceiptInfo::record($healthCard->healthcard_id, ReceiptInfo::OFFICIAL, $receipt['or_no'], $receipt['or_date'], $receipt['or_amount']);

        return response()->json(HealthCardService::document($healthCard->fresh()));
    }

    public function destroy(HealthCard $healthCard)
    {
        $healthCard->delete();

        return response()->json(['message' => 'Health certificate deleted.']);
    }

    /** The employee's certificate for this year, made from their details if they have none yet (no printing). */
    public function issueForEmployee(Establishment $establishment, Employee $employee)
    {
        abort_unless($employee->establishment_id === $establishment->id, 404);
        $employee->setRelation('establishment', $establishment);

        $card = DB::transaction(fn () => HealthCardService::issueForEmployee($employee));

        return response()->json(HealthCardService::document($card), 201);
    }

    /** Pulls street / barangay / city / province out of the validated data; null when none was filled in. */
    private function takeAddress(array &$d): ?array
    {
        $address = [];
        foreach (HealthCard::ADDRESS_PARTS as $part) {
            $v = isset($d[$part]) ? trim((string) $d[$part]) : '';
            $address[$part] = $v === '' ? null : $v;
            unset($d[$part]);
        }

        return array_filter($address) ? $address : null;
    }

    /** Pulls the optional official receipt (or_no, or_date, or_amount) out of the validated data. */
    private function takeReceipt(array &$d): array
    {
        $receipt = ['or_no' => $d['or_no'] ?? null, 'or_date' => $d['or_date'] ?? null, 'or_amount' => $d['or_amount'] ?? 0];
        unset($d['or_no'], $d['or_date'], $d['or_amount']);

        return $receipt;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'entity_no' => ['nullable', 'string', 'max:15'],
            'full_name' => ['required', 'string', 'max:150'],
            'occupation' => ['nullable', 'string', 'max:50'],
            'age' => ['nullable', 'integer', 'between:0,120'],
            'sex' => ['nullable', Rule::in(HealthCard::SEXES)],
            'nationality' => ['nullable', 'string', 'max:60'],
            // 1x1 ID photo as a data URL (taken with the camera or uploaded). Left out = unchanged, null = removed.
            'photo' => ['nullable', 'string', 'max:600000', function ($attribute, $value, $fail) {
                if ($value === null || $value === '') {
                    return;
                }
                if (! preg_match('#^data:image/(jpeg|png|webp);base64,#', $value, $m)) {
                    return $fail('The photo must be a JPEG, PNG or WebP image.');
                }
                $binary = base64_decode(substr($value, strlen($m[0])), true);
                if ($binary === false || @getimagesizefromstring($binary) === false) {
                    $fail('The photo is not a valid image.');
                }
            }],
            'or_no' => ['nullable', 'string', 'max:11'],
            'or_date' => ['nullable', 'required_with:or_no', 'date'],
            'or_amount' => ['nullable', 'numeric', 'min:0'],
            'street' => ['nullable', 'string', 'max:200'],
            'barangay' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'establishment_id' => ['nullable', 'exists:establishments,id'],
            'inspector_id' => ['required', Rule::exists('personnel', 'id')->where('role', 'inspector')],
            'physician_id' => ['required', Rule::exists('personnel', 'id')->where('role', 'physician')],
        ]);
    }
}
