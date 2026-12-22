<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\HealthCard;
use App\Models\Permit;
use App\Models\Personnel;

class HealthCardService
{
    /** This year's card for a person, found by entity no (the `employee` column). */
    public static function findThisYear(?string $entityNo, ?int $year = null): ?HealthCard
    {
        $year ??= now()->year;

        return $entityNo ? HealthCard::query()->whereYear('created_at', $year)->where('employee', $entityNo)->first() : null;
    }

    /** The employee's certificate for this year: made from the employee's details if there is none yet. */
    public static function issueForEmployee(Employee $employee, ?int $year = null): HealthCard
    {
        $year ??= now()->year;
        if ($existing = self::findThisYear($employee->entity_no, $year)) {
            return $existing;
        }

        $permitId = HealthCard::permitFor($employee->establishment_id, $year);
        $permit = $permitId ? Permit::find($permitId) : null;

        return HealthCard::create([
            'hc_no' => DocumentNumber::healthCard($year),
            'issued_at' => now()->toDateString(),
            'expires_at' => now()->endOfYear()->toDateString(),
            'entity_no' => $employee->entity_no,
            'permit_id' => $permitId,
            'full_name' => $employee->full_name,
            'occupation' => $employee->occupation,
            'work_address' => $employee->establishment ? (array_filter([
                'street' => $employee->establishment->street, 'barangay' => $employee->establishment->barangay,
                'city' => $employee->establishment->city, 'province' => $employee->establishment->province,
            ]) ?: null) : null,
            'inspector_id' => $permit?->inspector_id ?? self::head('inspector'),
            'physician_id' => $permit?->physician_id ?? self::head('physician'),
        ]);
    }

    /** Everything the screen or the printer needs for one certificate. */
    public static function document(HealthCard $card): array
    {
        $card->loadMissing(['inspector', 'physician', 'receipts']);
        $est = $card->establishment_id ? \App\Models\Establishment::find($card->establishment_id) : null;
        $data = $card->toArray(); // dates come out as plain YYYY-MM-DD this way

        // The card's own address wins; without one it shows the establishment's.
        $own = array_filter($card->work_address ?? [], fn ($v) => $v !== null && $v !== '');
        $parts = $own ?: ($est ? array_filter(['street' => $est->street, 'barangay' => $est->barangay, 'city' => $est->city, 'province' => $est->province]) : []);

        return [
            'card' => \Illuminate\Support\Arr::only($data, ['id', 'hc_no', 'year', 'issued_at', 'expires_at', 'status', 'establishment_id']),
            'person' => \Illuminate\Support\Arr::only($data, ['entity_no', 'full_name', 'occupation', 'age', 'sex', 'nationality']) + ['photo' => $card->photo],
            'place_of_work' => $est?->business_name,
            'address' => $card->place_work ?: ($est?->full_address ?: null),
            'permit_id' => $card->permit_id,
            'receipts' => $card->receipts,
            'work_address' => array_merge(array_fill_keys(HealthCard::ADDRESS_PARTS, null), $parts),
            'establishment' => $est?->only(['id', 'business_name']),
            'inspector' => $card->inspector,
            'physician' => $card->physician,
        ];
    }

    public static function head(string $role): ?int
    {
        return Personnel::active()->where('role', $role)->orderByDesc('is_head')->value('id');
    }
}
