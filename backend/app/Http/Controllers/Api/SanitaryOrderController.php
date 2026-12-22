<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use App\Models\SanitaryOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SanitaryOrderController extends Controller
{
    private const WITH = ['establishment', 'headInspector', 'physician', 'personnel'];

    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $page = SanitaryOrder::query()
            ->with(self::WITH)
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('processed_on', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('processed_on', '<=', $v))
            ->when($f['q'] ?? null, function ($q, $term) {
                $like = '%'.$term.'%';
                $q->whereHas('establishment', fn ($e) => $e->where('business_name', 'like', $like)->orWhere('owner_name', 'like', $like));
            })
            ->orderByDesc('processed_on')->orderByDesc('id')
            ->paginate(15);

        return response()->json($page);
    }

    public function show(SanitaryOrder $sanitaryOrder)
    {
        return response()->json($sanitaryOrder->load(self::WITH));
    }

    public function store(Request $request)
    {
        $d = $this->validated($request);

        $order = DB::transaction(function () use ($d) {
            $order = SanitaryOrder::create($this->fields($d) + [
                // 1st, 2nd, 3rd ... sanitary order of this business
                'sequence' => SanitaryOrder::where('establishment_id', $d['establishment_id'])->count() + 1,
                'created_by' => request()->user()?->entity_no,   // who made it, for the account activity
            ]);
            $order->personnel()->sync($d['personnel_ids'] ?? []);

            return $order;
        });

        return response()->json($order->load(self::WITH), 201);
    }

    public function update(Request $request, SanitaryOrder $sanitaryOrder)
    {
        $d = $this->validated($request);

        DB::transaction(function () use ($sanitaryOrder, $d) {
            $sanitaryOrder->update($this->fields($d));
            $sanitaryOrder->personnel()->sync($d['personnel_ids'] ?? []);
        });

        return response()->json($sanitaryOrder->fresh()->load(self::WITH));
    }

    public function destroy(SanitaryOrder $sanitaryOrder)
    {
        $sanitaryOrder->delete();

        return response()->json(['message' => 'Sanitary order deleted.']);
    }

    private function fields(array $d): array
    {
        return collect($d)->only([
            'establishment_id', 'inspection_id', 'inspected_on', 'reinspected_on', 'processed_on',
            'violations_noted', 'order_text', 'head_inspector_id', 'physician_id',
        ])->all();
    }

    private function validated(Request $request): array
    {
        $d = $request->validate([
            'establishment_id' => ['required', 'exists:establishments,id'],
            'inspection_id' => ['nullable', 'exists:sanitary_inspection,inspection_id'],
            'inspected_on' => ['required', 'date'],
            'reinspected_on' => ['nullable', 'date', 'after_or_equal:inspected_on'],
            'processed_on' => ['required', 'date'],
            'violations_noted' => ['required', 'string', 'max:8000'],
            'order_text' => ['required', 'string', 'max:8000'],
            'head_inspector_id' => ['nullable', Rule::exists('personnel', 'id')->where('role', 'inspector')],
            'physician_id' => ['nullable', Rule::exists('personnel', 'id')->where('role', 'physician')],
            'personnel_ids' => ['nullable', 'array', 'max:5'],
            'personnel_ids.*' => ['distinct', Rule::exists('personnel', 'id')->whereIn('role', ['inspector', 'aide'])],
        ]);

        // An order that cites an inspection must cite one of the same business.
        if (! empty($d['inspection_id'])) {
            abort_unless(
                Inspection::whereKey($d['inspection_id'])->ofEstablishment((int) $d['establishment_id'])->exists(),
                422,
                'That inspection belongs to a different establishment.'
            );
        }

        return $d;
    }
}
