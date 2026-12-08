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
            'permit_ids.*' => ['integer'],
            'year' => ['nullable', 'integer'],
        ]);

        $permits = collect();
        if (! empty($data['permit_ids'])) {
            $permits = Permit::with(['establishment', 'inspector', 'physician'])->whereIn('id', $data['permit_ids'])->get();
        } elseif (! empty($data['establishment_ids'])) {
            $permits = Permit::with(['establishment', 'inspector', 'physician'])
                ->whereIn('establishment_id', $data['establishment_ids'])
                ->when($data['year'] ?? null, fn ($q, $y) => $q->whereYear('issued_at', $y))
                ->orderByDesc('issued_at')->orderByDesc('id')
                ->get()->unique('establishment_id')->values();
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
            'card_ids.*' => ['integer'],
        ]);

        $cards = collect();

        // Existing certificates, printed as they are.
        if (! empty($data['card_ids'])) {
            $cards = HealthCard::query()->whereIn('id', $data['card_ids'])->orderBy('full_name')->get();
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
