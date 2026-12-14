<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Permit;
use App\Services\DocumentNumber;

/** Everything the screens need to build their dropdowns, in one request. */
class MetaController extends Controller
{
    public function __invoke()
    {
        $year = now()->year;

        return response()->json([
            'office' => config('sanitary.office'),
            'city' => config('sanitary.city'),
            'province' => config('sanitary.province'),
            'items' => config('sanitary.items'),
            'demerit_points' => config('sanitary.demerit_points'),
            'standards' => config('sanitary.standards'),
            'below_standard' => config('sanitary.below_standard'),
            'barangays' => Establishment::query()->get(['id', 'address'])->pluck('barangay')->filter()->unique()->sort()->values(),
            'address_options' => $this->addressOptions(),
            'years' => Permit::query()->get(['created_at'])->map(fn ($p) => $p->created_at->year)->push($year)->unique()->sortDesc()->values(),
            'next_permit_no' => DocumentNumber::peek('SP', $year),
            'next_hc_no' => DocumentNumber::peek('HC', $year),
            'today' => now()->toDateString(),
            'year_end' => now()->endOfYear()->toDateString(),
        ]);
    }

    /** Every street, barangay, city and province already on file (establishments and health certificates), for dropdowns. */
    private function addressOptions(): array
    {
        $rows = Establishment::query()->get(['id', 'address'])
            ->map(fn ($e) => ['street' => $e->street, 'barangay' => $e->barangay, 'city' => $e->city, 'province' => $e->province])
            ->concat(HealthCard::query()->whereNotNull('work_address')->get(['healthcard_id', 'work_address'])->map(fn ($c) => $c->work_address ?? []));

        $pick = fn (string $key, ?string $default = null) => $rows->pluck($key)->push($default)->filter()->unique()->sort()->values();

        return [
            'streets' => $pick('street'),
            'barangays' => $pick('barangay'),
            'cities' => $pick('city', config('sanitary.city')),
            'provinces' => $pick('province', config('sanitary.province')),
        ];
    }
}
