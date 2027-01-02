<?php

namespace App\Models\Concerns;

/**
 * Hides records whose deleted_at is set (when their establishment is deleted).
 * Not Laravel's SoftDeletes on purpose: deleting one record by itself works as before.
 */
trait HidesWithEstablishment
{
    public static function bootHidesWithEstablishment(): void
    {
        static::addGlobalScope('not_deleted', fn ($q) => $q->whereNull($q->getModel()->getTable().'.deleted_at'));
    }
}
