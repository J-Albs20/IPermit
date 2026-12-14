<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Permit;
use App\Services\HealthCardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Everything the browser needs to print one or many documents at once (batch printing).
 * Permits: the newest permit of each chosen establishment (or an exact permit id).
 * Health cards: one card per employee per year. Printing makes the card if the employee has none this year.
 */
class PrintController extends Controller
{
    public function permits(Request $request)
    {
        $data = $request->validate([
            'establishment_ids' => ['nullable', 'array', 'max:500'],
            'establishment_ids.*' => ['integer'],
            'permit_ids' => ['nullable', 'array', 'max:500'],
            'permit_ids.*' => ['string', 'max:15'],
            'year' => ['nullable', 'integer'],
        ]);

        $permits = collect();
        if (! empty($data['permit_ids'])) {
            $permits = Permit::with(['business', 'inspector', 'physician'])->whereIn('permit_id', $data['permit_ids'])->get();
        } elseif (! empty($data['establishment_ids'])) {
            $permits = Permit::with(['business', 'inspector', 'physician'])
                ->whereIn('establishment', Establishment::whereIn('id', $data['establishment_ids'])->select('entity_no'))
                ->when($data['year'] ?? null, fn ($q, $y) => $q->whereYear('created_at', $y))
                ->orderByDesc('created_at')->orderByDesc('permit_id')
                ->get()->unique('establishment')->values();
        }

        return response()->json(['data' => $permits->values()]);
    }

    public function healthCards(Request $request)
    {
        $data = $request->validate([
            'establishment_ids' => ['nullable', 'array', 'max:500'],
            'establishment_ids.*' => ['integer'],
            'employee_ids' => ['nullable', 'array', 'max:2000'],
            'employee_ids.*' => ['integer'],
            'card_ids' => ['nullable', 'array', 'max:2000'],
            'card_ids.*' => ['string', 'max:15'],
        ]);

        $cards = collect();

        // Existing certificates, printed as they are.
        if (! empty($data['card_ids'])) {
            $cards = HealthCard::query()->whereIn('healthcard_id', $data['card_ids'])->orderBy('full_name')->get();
        }

        // Employees: their certificate for this year is made first if they have none.
        if (! empty($data['employee_ids']) || ! empty($data['establishment_ids'])) {
            $employees = Employee::query()
                ->when(! empty($data['employee_ids']), fn ($q) => $q->whereIn('id', $data['employee_ids']),
                    fn ($q) => $q->whereIn('establishment_id', $data['establishment_ids']))
                ->with('establishment')->orderBy('establishment_id')->orderBy('full_name')->get();

            $cards = DB::transaction(fn () => $employees->map(fn (Employee $e) => HealthCardService::issueForEmployee($e)))
                ->merge($cards)->unique('id')->values();
        }

        return response()->json(['data' => $cards->map(fn (HealthCard $c) => HealthCardService::document($c))->values()]);
    }
}
