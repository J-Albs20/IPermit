<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\User;
use App\Services\InspectionScorer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InspectionController extends Controller
{
    private const WITH = ['establishment.latestPermit', 'inspector', 'items', 'photos'];

    /** Also feeds the printed "Food and Non-Food Establishment Inspection Report" (per_page=all). */
    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'classification' => ['nullable', Rule::in(Establishment::CLASSIFICATIONS)],
            'standard' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', Rule::in([Inspection::PENDING, Inspection::COMPLETED])],
            'per_page' => ['nullable', 'string'],
        ]);

        $query = Inspection::query()
            ->with(self::WITH)
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('date_inspection', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('date_inspection', '<=', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['standard'] ?? null, fn ($q, $v) => $q->where('standard', $v))
            ->when($f['classification'] ?? null, fn ($q, $v) => $q->whereHas('establishment', fn ($e) => $e->where('classification', $v)))
            ->when($f['q'] ?? null, function ($q, $term) {
                $like = '%'.$term.'%';
                $q->whereHas('establishment', fn ($e) => $e->where('business_name', 'like', $like)->orWhere('owner_name', 'like', $like));
            })
            ->orderBy('date_inspection', ($f['from'] ?? null) || ($f['to'] ?? null) ? 'asc' : 'desc')
            ->orderBy('inspection_id');

        if (($f['per_page'] ?? null) === 'all') {
            return response()->json(['data' => $query->limit(2000)->get()]);
        }

        return response()->json($query->paginate(min(max((int) ($f['per_page'] ?? 15), 5), 100)));
    }

    public function show(Inspection $inspection)
    {
        return response()->json($inspection->load(self::WITH)->load('sanitaryOrders'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $inspection = DB::transaction(fn () => $this->save(new Inspection, $data));

        return response()->json($inspection->load(self::WITH), 201);
    }

    public function update(Request $request, Inspection $inspection)
    {
        $data = $this->validated($request);

        DB::transaction(fn () => $this->save($inspection, $data));

        return response()->json($inspection->fresh()->load(self::WITH));
    }

    /** Assign an inspection to an inspector for a date. They will see it on their phone. */
    public function schedule(Request $request)
    {
        $d = $this->scheduleRules($request);

        $inspection = Inspection::create([
            'establishment_id' => $d['establishment_id'],
            'inspector_id' => $d['inspector_id'],
            'status' => Inspection::PENDING,
            'scheduled_for' => $d['scheduled_for'],
            'inspected_on' => $d['scheduled_for'],       // the planned date, until the inspector submits the real one
            // The inspector sees these as the starting values on the phone.
            'personnel_count' => Establishment::withCount('employees')->find($d['establishment_id'])->employees_count,
            'certificate_count' => HealthCard::ofEstablishment((int) $d['establishment_id'])->ofYear(now()->year)->count(),
        ]);

        return response()->json($inspection->load(self::WITH), 201);
    }

    /** Change the inspector or the date of an inspection that has not been done yet. */
    public function reschedule(Request $request, Inspection $inspection)
    {
        abort_unless($inspection->status === Inspection::PENDING, 422, 'Only an inspection that has not been done yet can be rescheduled.');
        $d = $this->scheduleRules($request, ['establishment_id' => false]);

        $inspection->update(['inspector_id' => $d['inspector_id'], 'scheduled_for' => $d['scheduled_for'], 'inspected_on' => $d['scheduled_for']]);

        return response()->json($inspection->fresh()->load(self::WITH));
    }

    /** Take an inspection off the inspector's list (only while it has not been done). */
    public function cancelSchedule(Inspection $inspection)
    {
        abort_unless($inspection->status === Inspection::PENDING, 422, 'This inspection was already done. Ask an administrator to delete it.');
        $inspection->delete();

        return response()->json(['message' => 'Scheduled inspection cancelled.']);
    }

    private function scheduleRules(Request $request, array $require = []): array
    {
        $d = $request->validate([
            'establishment_id' => [($require['establishment_id'] ?? true) ? 'required' : 'nullable', 'exists:establishments,id'],
            'inspector_id' => ['required', Rule::exists('personnel', 'id')->where('role', 'inspector')],
            'scheduled_for' => ['required', 'date', 'after_or_equal:today'],
        ]);

        // The inspector needs a login, otherwise nobody could do it on a phone.
        if (! User::where('role', 'inspector')->where('personnel_id', $d['inspector_id'])->exists()) {
            throw ValidationException::withMessages(['inspector_id' => ['This inspector has no mobile app account yet. Create one with: php artisan inspector:create']]);
        }

        return $d;
    }

    public function destroy(Inspection $inspection)
    {
        $inspection->delete();

        return response()->json(['message' => 'Inspection deleted.']);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'establishment_id' => ['required', 'exists:establishments,id'],
            'inspected_on' => ['required', 'date'],
            'personnel_count' => ['required', 'integer', 'min:0', 'max:100000'],
            'certificate_count' => ['required', 'integer', 'min:0', 'max:100000'],
            'inspector_id' => ['required', Rule::exists('personnel', 'id')->where('role', 'inspector')],
            'aide_ids' => ['nullable', 'array', 'max:4'],
            'aide_ids.*' => ['distinct', Rule::exists('personnel', 'id')->where('role', 'aide')],
            'violations' => ['nullable', 'string', 'max:5000'],
            'measurement' => ['nullable', 'string', 'max:5000'],
            'assessment' => ['nullable', 'string', 'max:5000'],
            'items' => ['nullable', 'array', 'max:20'],
            'items.*.item_no' => ['required', 'integer', 'between:1,20', 'distinct'],
            'items.*.assessment' => ['nullable', 'string', 'max:1000'],
            'items.*.corrective_measure' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    /**
     * Saves the inspection. The checklist (and so the demerits, rating and standard) exists for FOOD establishments
     * only; a non-food inspection records the counts and the violations. Scores are always worked out here, never
     * trusted from the browser.
     */
    private function save(Inspection $inspection, array $d): Inspection
    {
        $food = Establishment::findOrFail($d['establishment_id'])->classification === 'food';
        $items = $food ? array_values($d['items'] ?? []) : [];

        $inspection->fill([
            'status' => Inspection::COMPLETED,
            'establishment_id' => $d['establishment_id'],
            'inspector_id' => $d['inspector_id'],
            'inspected_on' => $d['inspected_on'],
            'personnel_count' => $d['personnel_count'],
            'certificate_count' => $d['certificate_count'],
            'violations' => $d['violations'] ?? null,
            'measurement' => $d['measurement'] ?? null,
            'assessment' => $d['assessment'] ?? null,
            'demerit' => $food ? Inspection::demeritCode(array_column($items, 'item_no')) : null,
        ] + ($food
            ? InspectionScorer::score(count($items))
            : ['demerit_total' => 0, 'rating' => null, 'standard' => null]));
        $inspection->setAideIds($d['aide_ids'] ?? []);
        $inspection->save();

        $inspection->items()->delete();
        foreach ($items as $row) {
            $inspection->items()->create([
                'item_no' => $row['item_no'],
                'assessment' => $row['assessment'] ?? null,
                'corrective_measure' => $row['corrective_measure'] ?? null,
            ]);
        }

        return $inspection;
    }
}
