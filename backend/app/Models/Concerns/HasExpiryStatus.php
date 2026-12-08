<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

/** Active, Expiring (within the window before expiry) or Expired, always worked out from `expires_at`. */
trait HasExpiryStatus
{
    protected function status(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->expires_at) {
                return 'Active';
            }
            if ($this->expires_at->endOfDay()->isPast()) {
                return 'Expired';
            }
            if (now()->startOfDay()->diffInDays($this->expires_at, false) <= config('sanitary.expiring_days')) {
                return 'Expiring';
            }

            return 'Active';
        });
    }
}
