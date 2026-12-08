<?php

namespace App\Services;

/**
 * Turns the failed checklist items of a food inspection into the demerit total, the rating (%) and the standard,
 * the same way the paper form does: every failed item is 5 demerits, rating = 100 - demerits.
 */
class InspectionScorer
{
    /** @return array{demerit_total:int, rating:int, standard:string} */
    public static function score(int $failedItems): array
    {
        $demerits = $failedItems * (int) config('sanitary.demerit_points');
        $rating = max(0, 100 - $demerits);

        return ['demerit_total' => $demerits, 'rating' => $rating, 'standard' => self::standard($rating)];
    }

    public static function standard(int $rating): string
    {
        foreach (config('sanitary.standards') as $s) {
            if ($rating >= $s['min']) {
                return $s['label'];
            }
        }

        return config('sanitary.below_standard');
    }
}
