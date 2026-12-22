<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Permit;
use App\Services\ScimsClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * The Sanitary Permit list is a list of establishments, each shown with its newest permit (or the permit of the
 * chosen year). Establishments are created together with their first permit (PermitController@store).
 */
class EstablishmentController extends Controller
{
    private const LATEST = 'sanitary_permit.created_at = (select max(p2.created_at) from sanitary_permit p2 where p2.establishment = sanitary_permit.establishment)';

    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'classification' => ['nullable', Rule::in(Establishment::CLASSIFICATIONS)],
            'barangay' => ['nullable', 'string', 'max:100'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'status' => ['nullable', Rule::in(['Active', 'Expiring', 'Expired'])],
            'has_location' => ['nullable', 'boolean'],
            'night_shift' => ['nullable', Rule::in(['yes', 'no'])],
            'per_page' => ['nullable', 'string'],
        ]);
        $year = isset($f['year']) ? (int) $f['year'] : null;

        $permits = $this->permitScope($year, $f['status'] ?? null);

        $query = Establishment::query()
            ->whereIn('entity_no', $permits->select('establishment'))
            ->when($f['classification'] ?? null, fn ($q, $v) => $q->where('classification', $v))
            ->when($f['barangay'] ?? null, fn ($q, $v) => $q->where('address->barangay', $v))
            ->when($f['night_shift'] ?? null, fn ($q, $v) => $q->where('night_shift', $v === 'yes'))
            ->when($request->boolean('has_location'), fn ($q) => $q->whereNotNull('latitude')->whereNotNull('longitude'))
            ->when($f['q'] ?? null, function ($q, $term) {
                $like = '%'.$term.'%';
                $q->where(fn ($w) => $w->where('business_name', 'like', $like)
                    ->orWhere('owner_name', 'like', $like)
                    ->orWhere('entity_no', 'like', $like)
                    ->orWhereHas('permits', fn ($p) => $p->where('permit_id', 'like', $like)));
            })
            ->withCount('employees')
            ->orderByDesc(Permit::select('created_at')->whereColumn('establishment', 'establishments.entity_no')->orderByDesc('created_at')->limit(1))
            ->orderBy('business_name');

        $cardYear = $year ?? now()->year;
        $query->withCount(['healthCards as health_cards_count' => fn ($q) => $q->whereYear('sanitary_healthcard.created_at', $cardYear)]);

        if (($f['per_page'] ?? null) === 'all') {
            $rows = $query->limit(2000)->get();
            $this->attachPermits($rows, $year);

            return response()->json(['data' => $rows]);
        }

        $page = $query->paginate(min(max((int) ($f['per_page'] ?? 15), 5), 100));
        $this->attachPermits(collect($page->items()), $year);

        return response()->json($page);
    }

    public function show(Establishment $establishment)
    {
        $establishment->load([
            'employees',
            'permits.inspector', 'permits.physician',
            'inspections' => fn ($q) => $q->withCount('items')->with('inspector'),
            'sanitaryOrders',
        ]);
        $establishment->loadCount(['healthCards as health_cards_count' => fn ($q) => $q->whereYear('sanitary_healthcard.created_at', now()->year)]);

        // Which employees already hold this year's health certificate (their own, or one issued by entity number).
        $cards = HealthCard::query()->ofYear(now()->year)
            ->whereIn('employee', $establishment->employees->pluck('entity_no'))
            ->get();
        $establishment->employees->each(fn ($e) => $e->setAttribute('health_card', $cards->firstWhere('entity_no', $e->entity_no)));
        $establishment->setAttribute('permit', $establishment->permits->first());

        return response()->json($establishment);
    }

    /** Address, classification, nature of business and the map pin can be corrected after the permit is issued. */
    public function update(Request $request, Establishment $establishment)
    {
        $data = $request->validate([
            'business_name' => ['sometimes', 'string', 'max:200'],
            'owner_name' => ['nullable', 'string', 'max:200'],
            'etracs_id' => ['nullable', 'string', 'max:100'],
            'nature_of_business' => ['nullable', 'string', 'max:200'],
            'classification' => ['sometimes', Rule::in(Establishment::CLASSIFICATIONS)],
            'street' => ['nullable', 'string', 'max:200'],
            'barangay' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'night_shift' => ['sometimes', 'boolean'],
        ]);
        $establishment->update($data);

        return response()->json($establishment->fresh());
    }

    public function logo(Request $request, Establishment $establishment)
    {
        $request->validate(['logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);

        if ($establishment->logo_path) {
            Storage::disk('public')->delete($establishment->logo_path);
        }
        $establishment->update(['logo_path' => $request->file('logo')->store('logos', 'public')]);

        return response()->json($establishment->fresh());
    }

    /** Pull the employee list from SCIMS (the juridical's employees). Existing employees are updated, none are deleted. */
    public function syncEmployees(Establishment $establishment, ScimsClient $scims)
    {
        if (! $scims->enabled()) {
            return response()->json(['message' => 'SCIMS is not switched on. Add employees by hand.'], 409);
        }

        try {
            $juridical = $scims->juridicalByEntity($establishment->entity_no);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'SCIMS could not be reached right now.'], 502);
        }
        if (! $juridical) {
            return response()->json(['message' => 'SCIMS has no business with this entity number.'], 404);
        }

        foreach ($juridical['employees'] as $emp) {
            $establishment->employees()->updateOrCreate(['entity_no' => $emp['entity_no']], $emp);
        }

        return response()->json(['count' => count($juridical['employees']), 'employees' => $establishment->employees()->get()]);
    }

    public function storeEmployee(Request $request, Establishment $establishment)
    {
        $data = $this->employeeRules($request);
        abort_if($establishment->employees()->where('entity_no', $data['entity_no'])->exists(), 422, 'This entity number is already on the list.');

        return response()->json($establishment->employees()->create($data), 201);
    }

    public function updateEmployee(Request $request, Establishment $establishment, Employee $employee)
    {
        abort_unless($employee->establishment_id === $establishment->id, 404);
        $employee->update($this->employeeRules($request));

        return response()->json($employee);
    }

    public function destroyEmployee(Establishment $establishment, Employee $employee)
    {
        abort_unless($employee->establishment_id === $establishment->id, 404);
        $employee->delete();

        return response()->json(['message' => 'Removed.']);
    }

    private function employeeRules(Request $request): array
    {
        return $request->validate([
            'entity_no' => ['required', 'string', 'max:15'],
            'full_name' => ['required', 'string', 'max:150'],
            'occupation' => ['nullable', 'string', 'max:100'],
            'employment_status' => ['nullable', 'string', 'max:50'],
            'employment_type' => ['nullable', 'string', 'max:50'],
        ]);
    }

    /** The permits the list talks about: the chosen year's, or each business's latest; optionally by status. */
    private function permitScope(?int $year, ?string $status)
    {
        $today = now()->toDateString();
        $window = now()->addDays(config('sanitary.expiring_days'))->toDateString();

        return Permit::query()
            ->when($year, fn ($q) => $q->whereYear('created_at', $year), fn ($q) => $q->whereRaw(self::LATEST))
            ->when($status === 'Expired', fn ($q) => $q->where('date_expiration', '<', $today))
            ->when($status === 'Expiring', fn ($q) => $q->whereBetween('date_expiration', [$today, $window]))
            ->when($status === 'Active', fn ($q) => $q->where('date_expiration', '>', $window));
    }

    /** Puts one permit on each establishment as `permit`. */
    private function attachPermits($establishments, ?int $year): void
    {
        $permits = Permit::query()
            ->whereIn('establishment', $establishments->pluck('entity_no'))
            ->when($year, fn ($q) => $q->whereYear('created_at', $year))
            ->with(['inspector', 'physician'])
            ->orderByDesc('created_at')->orderByDesc('permit_id')
            ->get()
            ->unique('establishment')
            ->keyBy('establishment');

        $establishments->each(fn ($e) => $e->setAttribute('permit', $permits->get($e->entity_no)));
    }
}
