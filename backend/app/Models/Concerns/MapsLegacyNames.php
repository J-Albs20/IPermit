<?php

namespace App\Models\Concerns;

use App\Models\Personnel;
use Carbon\Carbon;

/**
 * The sanitary tables store entity numbers (inspector_name, physician_name) and use created_at / date_expiration.
 * The screens and the API still talk about inspector_id, physician_id, issued_at and expires_at, so these accessors
 * and mutators translate in both directions. Nothing here adds a column.
 */
trait MapsLegacyNames
{
    public function getInspectorIdAttribute(): ?int
    {
        return Personnel::idOf($this->attributes['inspector_name'] ?? null);
    }

    public function setInspectorIdAttribute($id): void
    {
        $this->attributes['inspector_name'] = Personnel::entityOf($id);
    }

    public function getPhysicianIdAttribute(): ?int
    {
        return Personnel::idOf($this->attributes['physician_name'] ?? null);
    }

    public function setPhysicianIdAttribute($id): void
    {
        $this->attributes['physician_name'] = Personnel::entityOf($id);
    }

    public function getIssuedAtAttribute(): ?string
    {
        return $this->created_at?->toDateString();
    }

    public function setIssuedAtAttribute($value): void
    {
        $this->attributes['created_at'] = $value ? Carbon::parse($value)->startOfDay()->toDateTimeString() : null;
    }

    public function getExpiresAtAttribute(): ?string
    {
        return $this->date_expiration?->toDateString();
    }

    public function setExpiresAtAttribute($value): void
    {
        $this->attributes['date_expiration'] = $value ? Carbon::parse($value)->toDateString() : null;
    }

    public function inspector()
    {
        return $this->belongsTo(Personnel::class, 'inspector_name', 'entity_no');
    }

    public function physician()
    {
        return $this->belongsTo(Personnel::class, 'physician_name', 'entity_no');
    }
}
