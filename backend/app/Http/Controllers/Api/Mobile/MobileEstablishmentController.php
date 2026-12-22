<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\Personnel;
use Illuminate\Http\Request;

/**
 * The establishments every inspector can choose from. Nothing is assigned to one inspector beforehand: each
 * inspector sees the same list and picks the establishment to inspect (see MobileInspectionController::claim).
 */
class MobileEstablishmentController extends Controller
{
    /** GET /api/inspector/establishments?q= */
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $mine = Personnel::entityOf($request->user()->personnel_id);

        $rows = Establishment::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('business_name', 'like', "%{$q}%")
                ->orWhere('owner_name', 'like', "%{$q}%")
                ->orWhere('nature_of_business', 'like', "%{$q}%")))
            ->orderBy('business_name')
            ->limit(60)
            ->get();

        // permit_id => the establishment's entity no, then every inspection of those permits
        $permits = Permit::whereIn('establishment', $rows->pluck('entity_no')->filter()->all())->pluck('establishment', 'permit_id');
        $inspections = Inspection::whereIn('permit_id', $permits->keys()->all())
            ->get(['inspection_id', 'permit_id', 'status', 'inspector_name', 'date_inspection'])
            ->groupBy(fn ($i) => $permits[$i->permit_id] ?? '');

        $names = Personnel::whereIn('entity_no', $inspections->flatten()->pluck('inspector_name')->filter()->unique()->all())->pluck('full_name', 'entity_no');

        return response()->json(['data' => $rows->map(function (Establishment $e) use ($inspections, $names, $mine) {
            $all = $inspections->get($e->entity_no, collect());
            $open = $all->firstWhere('status', Inspection::PENDING);
            $last = $all->where('status', Inspection::COMPLETED)->sortByDesc('date_inspection')->first();
            $takenByOther = $open && $open->inspector_name !== $mine;

            return [
                'id' => $e->id,
                'name' => $e->business_name,
                'address' => $e->full_address,
                'owner_name' => $e->owner_name,
                'type' => $e->classification,           // food | non_food
                'nature_of_business' => $e->nature_of_business,
                'latitude' => $e->latitude,
                'longitude' => $e->longitude,
                'last_inspected_on' => $last?->date_inspection?->toDateString(),
                'open_inspection_id' => ($open && ! $takenByOther) ? $open->inspection_id : null,
                'taken_by' => $takenByOther ? ($names[$open->inspector_name] ?? 'another inspector') : null,
            ];
        })->values()]);
    }
}
