<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\SanitaryOrder;
use Illuminate\Http\Request;

/** The dashboard analytics for one year (default: this year). */
class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:2100']])['year'] ?? now()->year);

        $permits = Permit::with('establishment')->whereYear('issued_at', $year)->get();
        $inspections = Inspection::with('establishment')->completed()->whereYear('inspected_on', $year)->get();

        $classOf = fn ($p) => $p->establishment?->classification;

        $byMonth = function ($rows, string $dateField, callable $series) {
            return collect(range(1, 12))->map(function ($m) use ($rows, $dateField, $series) {
                $inMonth = $rows->filter(fn ($r) => $r->{$dateField}->month === $m);

                return ['month' => $m] + $series($inMonth);
            })->all();
        };

        $standards = collect(config('sanitary.standards'))->pluck('label')->push(config('sanitary.below_standard'));
        $food = $inspections->whereNotNull('rating');

        // Established before this year but not issued a permit for it yet.
        $renewPending = Establishment::query()
            ->whereHas('permits', fn ($q) => $q->whereYear('issued_at', '<', $year))
            ->whereDoesntHave('permits', fn ($q) => $q->whereYear('issued_at', $year))
            ->with('latestPermit')->orderBy('business_name')->get();

        return response()->json([
            'year' => $year,
            'totals' => [
                'permits' => $permits->count(),
                'food' => $permits->filter(fn ($p) => $classOf($p) === 'food')->count(),
                'non_food' => $permits->filter(fn ($p) => $classOf($p) === 'non_food')->count(),
                'active' => $permits->where('status', 'Active')->count(),
                'expiring' => $permits->where('status', 'Expiring')->count(),
                'expired' => $permits->where('status', 'Expired')->count(),
                'health_cards' => HealthCard::where('year', $year)->count(),
                'employees' => Employee::count(),
                'inspections' => $inspections->count(),
                'sanitary_orders' => SanitaryOrder::whereYear('processed_on', $year)->count(),
                'not_renewed' => $renewPending->count(),
            ],
            'permits_by_month' => $byMonth($permits, 'issued_at', fn ($r) => [
                'new' => $r->where('application_type', 'NEW')->count(),
                'renewal' => $r->where('application_type', 'RENEWAL')->count(),
            ]),
            'inspections_by_month' => $byMonth($inspections, 'inspected_on', fn ($r) => [
                'food' => $r->filter(fn ($i) => $i->establishment?->classification === 'food')->count(),
                'non_food' => $r->filter(fn ($i) => $i->establishment?->classification === 'non_food')->count(),
            ]),
            'ratings' => $standards->map(fn ($s) => ['label' => $s, 'count' => $food->where('standard', $s)->count()])->values(),
            'average_rating' => $food->count() ? round($food->avg('rating')) : null,
            'by_barangay' => $permits->groupBy(fn ($p) => $p->establishment?->barangay ?: 'No barangay')
                ->map(fn ($g, $name) => [
                    'barangay' => $name,
                    'total' => $g->count(),
                    'food' => $g->filter(fn ($p) => $classOf($p) === 'food')->count(),
                    'non_food' => $g->filter(fn ($p) => $classOf($p) === 'non_food')->count(),
                ])->sortByDesc('total')->values()->take(10)->all(),
            'expiring_soon' => $permits->whereIn('status', ['Expiring', 'Expired'])->sortBy('expires_at')->take(8)->values()
                ->map(fn ($p) => [
                    'establishment_id' => $p->establishment_id,
                    'business_name' => $p->establishment?->business_name,
                    'permit_no' => $p->permit_no,
                    'expires_at' => $p->expires_at->toDateString(),
                    'status' => $p->status,
                ]),
            'not_renewed' => $renewPending->take(8)->map(fn ($e) => [
                'establishment_id' => $e->id,
                'business_name' => $e->business_name,
                'last_year' => $e->latestPermit?->issued_at?->year,
            ])->values(),
            'low_rated' => $food->whereIn('standard', [config('sanitary.standards')[2]['label'], config('sanitary.below_standard')])
                ->sortBy('rating')->take(6)->values()
                ->map(fn ($i) => [
                    'inspection_id' => $i->id,
                    'establishment_id' => $i->establishment_id,
                    'business_name' => $i->establishment?->business_name,
                    'inspected_on' => $i->inspected_on->toDateString(),
                    'rating' => $i->rating,
                    'standard' => $i->standard,
                ]),
        ]);
    }
}
