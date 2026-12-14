<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

/** Active, Expiring (within the window before expiry) or Expired, always worked out from `date_expiration`. */
trait HasExpiryStatus
{
    protected function status(): Attribute
    {
        return Attribute::get(function () {
            $expires = $this->date_expiration;
            if (! $expires) {
                return 'Active';
            }
            if ($expires->copy()->endOfDay()->isPast()) {
                return 'Expired';
            }
            if (now()->startOfDay()->diffInDays($expires, false) <= config('sanitary.expiring_days')) {
                return 'Expiring';
            }

            return 'Active';
        });
    }
}
