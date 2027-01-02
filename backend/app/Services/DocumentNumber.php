<?php

namespace App\Services;

use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;

/** SP-YYYY-00000 for sanitary permits, HC-YYYY-000000 for health cards, IS-YYYY-000000 for inspections. Numbering restarts every year. */
class DocumentNumber
{
    public static function permit(int $year): string
    {
        return self::next('SP', $year, Permit::class, 'permit_id');
    }

    public static function healthCard(int $year): string
    {
        return self::next('HC', $year, HealthCard::class, 'healthcard_id', 6);
    }

    public static function inspection(int $year): string
    {
        return self::next('IS', $year, Inspection::class, 'inspection_id', 6);
    }

    /** What the next number will be, shown on the form before saving. */
    public static function peek(string $prefix, int $year): string
    {
        return $prefix === 'HC' ? self::healthCard($year) : self::permit($year);
    }

    private static function next(string $prefix, int $year, string $model, string $column, int $pad = 5): string
    {
        $stem = "{$prefix}-{$year}-";
        $last = $model::withoutGlobalScope('not_deleted')->where($column, 'like', $stem.'%')->orderByDesc($column)->value($column);
        $n = $last ? (int) substr($last, strlen($stem)) : 0;

        return $stem.str_pad((string) ($n + 1), $pad, '0', STR_PAD_LEFT);
    }
}
