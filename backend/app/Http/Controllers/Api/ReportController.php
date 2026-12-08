<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\Inspection;
use App\Models\Permit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Summary report of sanitary permits and health cards for one year. `rows` is one line per establishment so the
 * screen can select any of them and batch print their permits and health cards.
 */
class ReportController extends Controller
{
    public function summary(Request $request)
    {
        $f = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'classification' => ['nullable', Rule::in(Establishment::CLASSIFICATIONS)],
            'barangay' => ['nullable', 'string', 'max:100'],
        ]);
        $year = (int) ($f['year'] ?? now()->year);

        $permits = Permit::query()
            ->whereYear('issued_at', $year)
            ->whereHas('establishment', fn ($e) => $e
                ->when($f['classification'] ?? null, fn ($q, $v) => $q->where('classification', $v))
                ->when($f['barangay'] ?? null, fn ($q, $v) => $q->where('address->barangay', $v)))
            ->with(['establishment' => fn ($q) => $q
                ->withCount('employees')
                ->withCount(['healthCards as health_cards_count' => fn ($h) => $h->where('year', $year)])])
            ->orderBy('issued_at')->orderBy('id')
            ->get();

        $latestInspection = Inspection::query()->completed()
            ->whereYear('inspected_on', $year)->whereIn('establishment_id', $permits->pluck('establishment_id'))
            ->orderBy('inspected_on')->orderBy('id')->get()->keyBy('establishment_id'); // last one wins

        $rows = $permits->map(function ($p) use ($latestInspection) {
            $e = $p->establishment;
            $i = $latestInspection->get($p->establishment_id);

            return [
                'establishment_id' => $e->id,
                'business_name' => $e->business_name,
                'owner_name' => $e->owner_name,
                'entity_no' => $e->entity_no,
                'classification' => $e->classification,
                'barangay' => $e->barangay,
                'address' => $e->full_address,
                'permit_id' => $p->id,
                'permit_no' => $p->permit_no,
                'application_type' => $p->application_type,
                'issued_at' => $p->issued_at->toDateString(),
                'expires_at' => $p->expires_at->toDateString(),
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
