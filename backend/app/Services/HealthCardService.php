<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\HealthCard;
use App\Models\Permit;
use App\Models\Personnel;

class HealthCardService
{
    /** This year's card for a person (found by employee, or by entity number if they hold one from elsewhere). */
    public static function findThisYear(?int $employeeId, ?string $entityNo, ?int $year = null): ?HealthCard
    {
        $year ??= now()->year;

        return HealthCard::query()->where('year', $year)
            ->where(function ($q) use ($employeeId, $entityNo) {
                $any = false;
                if ($employeeId) {
                    $q->where('employee_id', $employeeId);
                    $any = true;
                }
                if ($entityNo) {
                    $any ? $q->orWhere('entity_no', $entityNo) : $q->where('entity_no', $entityNo);
                    $any = true;
                }
                if (! $any) {
                    $q->whereRaw('1 = 0');
                }
            })->first();
    }

    /** The employee's certificate for this year: made from the employee's details if there is none yet. */
    public static function issueForEmployee(Employee $employee, ?int $year = null): HealthCard
    {
        $year ??= now()->year;
        if ($existing = self::findThisYear($employee->id, $employee->entity_no, $year)) {
            return $existing;
        }

        $permit = Permit::query()->where('establishment_id', $employee->establishment_id)->whereYear('issued_at', $year)->first();

        return HealthCard::create([
            'hc_no' => DocumentNumber::healthCard($year),
            'establishment_id' => $employee->establishment_id,
            'employee_id' => $employee->id,
            'year' => $year,
            'issued_at' => now()->toDateString(),
            'expires_at' => now()->endOfYear()->toDateString(),
            'entity_no' => $employee->entity_no,
            'full_name' => $employee->full_name,
            'occupation' => $employee->occupation,
            'work_address' => $employee->establishment ? (array_filter([
                'street' => $employee->establishment->street, 'barangay' => $employee->establishment->barangay,
                'city' => $employee->establishment->city, 'province' => $employee->establishment->province,
            ]) ?: null) : null,
            'permit_id' => $permit?->id,
            'inspector_id' => $permit?->inspector_id ?? self::head('inspector'),
            'physician_id' => $permit?->physician_id ?? self::head('physician'),
        ]);
    }

    /** Everything the screen or the printer needs for one certificate. */
    public static function document(HealthCard $card): array
    {
        $card->loadMissing(['establishment', 'inspector', 'physician', 'receipts']);
        $data = $card->toArray(); // dates come out as plain YYYY-MM-DD this way

        // The card's own address wins; without one it shows the establishment's.
        $own = array_filter($card->work_address ?? [], fn ($v) => $v !== null && $v !== '');
        $est = $card->establishment;
        $parts = $own ?: ($est ? array_filter(['street' => $est->street, 'barangay' => $est->barangay, 'city' => $est->city, 'province' => $est->province]) : []);

        return [
            'card' => \Illuminate\Support\Arr::only($data, ['id', 'hc_no', 'year', 'issued_at', 'expires_at', 'status', 'establishment_id', 'employee_id']),
            'person' => \Illuminate\Support\Arr::only($data, ['entity_no', 'full_name', 'occupation', 'age', 'sex', 'nationality']),
            'place_of_work' => $est?->business_name,
            'address' => $card->place_work ?: ($est?->full_address ?: null),
            'permit_id' => $card->permit_id,
            'receipts' => $card->receipts,
            'work_address' => array_merge(array_fill_keys(HealthCard::ADDRESS_PARTS, null), $parts),
            'establishment' => $card->establishment?->only(['id', 'business_name']),
            'inspector' => $card->inspector,
            'physician' => $card->physician,
        ];
    }

    public static function head(string $role): ?int
    {
        return Personnel::active()->where('role', $role)->orderByDesc('is_head')->value('id');
    }
}
