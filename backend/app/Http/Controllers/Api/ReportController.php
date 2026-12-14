<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\Personnel;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Summary report of sanitary permits and health cards for one year. `rows` is one line per establishment so the
 * screen can select any of them and batch print their permits and health cards.
 */
class ReportController extends Controller
{
    /**
     * The logbook: every sanitary permit and health certificate recorded on one day or in one month, with who
     * recorded it (created_by). It is read straight from the two document tables, so nothing is entered twice.
     */
    public function logbook(Request $request)
    {
        $f = $request->validate([
            'period' => ['nullable', Rule::in(['day', 'month'])],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
            'barangay' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(['permit', 'health_card'])],
        ]);
        $period = $f['period'] ?? 'day';
        $anchor = $period === 'day'
            ? Carbon::parse($f['date'] ?? now()->toDateString())
            : Carbon::createFromFormat('!Y-m', $f['month'] ?? now()->format('Y-m'));
        $range = $period === 'day'
            ? [$anchor->copy()->startOfDay(), $anchor->copy()->endOfDay()]
            : [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()];
        $type = $f['type'] ?? null;

        $permits = $type === 'health_card' ? collect() : Permit::with(['business', 'inspector', 'physician', 'receipts'])
            ->whereBetween('created_at', $range)->get();
        $cards = $type === 'permit' ? collect() : HealthCard::with(['permit.business', 'inspector', 'physician', 'receipts'])
            ->whereBetween('created_at', $range)->get();

        // created_by holds an entity no: a user account first, else someone on the personnel roster.
        $names = Personnel::pluck('full_name', 'entity_no')->all();
        $names = User::whereNotNull('entity_no')->pluck('name', 'entity_no')->all() + $names;

        $common = fn ($d) => [
            'date' => $d->created_at->toDateString(),
            'expires_at' => $d->expires_at,
            'status' => $d->status,
            'application_type' => $d->getAttributes()['status'] === 'RENEWAL' ? 'RENEWAL' : 'NEW',
            'created_by' => $d->created_by,
            'created_by_name' => $d->created_by ? ($names[$d->created_by] ?? $d->created_by) : null,
            'inspector' => $d->inspector?->full_name,
            'physician' => $d->physician?->full_name,
            'receipts' => $d->receipts->map(fn ($r) => [
                'type' => $r->or_type, 'number' => $r->or_number, 'date' => $r->or_date?->toDateString(), 'amount' => $r->or_amount,
            ])->values(),
        ];

        $rows = $permits->map(fn (Permit $p) => [
            'type' => 'permit',
            'number' => $p->permit_id,
            'name' => $p->business?->business_name,
            'detail' => $p->business?->owner_name,
            'barangay' => $p->business?->barangay,
            'address' => $p->business?->full_address,
            'establishment_id' => $p->business?->id,
            'establishment' => $p->business?->business_name,
            'classification' => $p->business?->classification,
            'application_type' => $p->application_type,
        ] + $common($p))->concat($cards->map(function (HealthCard $c) use ($common) {
            $business = $c->permit?->business;

            return [
                'type' => 'health_card',
                'number' => $c->healthcard_id,
                'name' => $c->full_name,
                'detail' => $c->occupation,
                // The card's own work address wins; without one, the establishment's.
                'barangay' => ($c->work_address['barangay'] ?? null) ?: $business?->barangay,
                'address' => $c->place_work ?: $business?->full_address,
                'establishment_id' => $business?->id,
                'establishment' => $business?->business_name,
                'age' => $c->age,
                'sex' => $c->sex,
                'nationality' => $c->nationality,
            ] + $common($c);
        }))->map(fn ($r) => ['barangay' => $r['barangay'] ?: 'No barangay'] + $r);

        // The dropdown lists every barangay of this period, whichever one is chosen.
        $barangays = $rows->pluck('barangay')->unique()->sort()->values();
        $rows = $rows->when($f['barangay'] ?? null, fn ($all, $b) => $all->where('barangay', $b))
            ->sortBy([['date', 'asc'], ['number', 'asc']])->values();

        return response()->json([
            'period' => $period,
            'from' => $range[0]->toDateString(),
            'to' => $range[1]->toDateString(),
            'barangays' => $barangays,
            'totals' => [
                'entries' => $rows->count(),
                'permits' => $rows->where('type', 'permit')->count(),
                'health_cards' => $rows->where('type', 'health_card')->count(),
            ],
            'rows' => $rows,
        ]);
    }

    public function summary(Request $request)
    {
        $f = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'classification' => ['nullable', Rule::in(Establishment::CLASSIFICATIONS)],
            'barangay' => ['nullable', 'string', 'max:100'],
        ]);
        $year = (int) ($f['year'] ?? now()->year);

        $permits = Permit::query()
            ->whereYear('created_at', $year)
            ->whereHas('business', fn ($e) => $e
                ->when($f['classification'] ?? null, fn ($q, $v) => $q->where('classification', $v))
                ->when($f['barangay'] ?? null, fn ($q, $v) => $q->where('address->barangay', $v)))
            ->with(['business' => fn ($q) => $q
                ->withCount('employees')
                ->withCount(['healthCards as health_cards_count' => fn ($h) => $h->whereYear('sanitary_healthcard.created_at', $year)])])
            ->orderBy('created_at')->orderBy('permit_id')
            ->get();

        $latestInspection = Inspection::query()->completed()
            ->whereYear('date_inspection', $year)
            ->whereIn('permit_id', Permit::query()->select('permit_id')->whereIn('establishment', $permits->pluck('establishment')))
            ->with('permit')->orderBy('date_inspection')->orderBy('inspection_id')->get()
            ->keyBy(fn ($i) => $i->permit?->establishment); // last one wins (keyed by the business's entity no)

        $rows = $permits->map(function ($p) use ($latestInspection) {
            $e = $p->business;
            $i = $latestInspection->get($p->establishment);

            return [
                'establishment_id' => $e->id,
                'business_name' => $e->business_name,
                'owner_name' => $e->owner_name,
                'entity_no' => $e->entity_no,
                'classification' => $e->classification,
                'barangay' => $e->barangay,
                'address' => $e->full_address,
                'permit_id' => $p->permit_id,
                'permit_no' => $p->permit_no,
                'application_type' => $p->application_type,
                'issued_at' => $p->issued_at,
                'expires_at' => $p->expires_at,
                'status' => $p->status,
                'employees' => $e->employees_count,
                'health_cards' => $e->health_cards_count,
                'rating' => $i?->rating,
                'standard' => $i?->standard,
            ];
        })->values();

        $byBarangay = $rows->groupBy(fn ($r) => $r['barangay'] ?: 'No barangay')->map(fn ($g, $name) => [
            'barangay' => $name,
            'permits' => $g->count(),
            'food' => $g->where('classification', 'food')->count(),
            'non_food' => $g->where('classification', 'non_food')->count(),
            'active' => $g->where('status', 'Active')->count(),
            'expiring' => $g->where('status', 'Expiring')->count(),
            'expired' => $g->where('status', 'Expired')->count(),
            'employees' => $g->sum('employees'),
            'health_cards' => $g->sum('health_cards'),
        ])->sortBy('barangay')->values();

        return response()->json([
            'year' => $year,
            'totals' => [
                'permits' => $rows->count(),
                'food' => $rows->where('classification', 'food')->count(),
                'non_food' => $rows->where('classification', 'non_food')->count(),
                'active' => $rows->where('status', 'Active')->count(),
                'expiring' => $rows->where('status', 'Expiring')->count(),
                'expired' => $rows->where('status', 'Expired')->count(),
                'employees' => $rows->sum('employees'),
                'health_cards' => $rows->sum('health_cards'),
            ],
            'by_barangay' => $byBarangay,
            'rows' => $rows,
        ]);
    }
}
