<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Personnel extends Model
{
    protected $table = 'personnel';

    public const ROLES = ['inspector', 'aide', 'physician'];

    protected $fillable = ['entity_no', 'full_name', 'position', 'role', 'is_head', 'active'];

    protected function casts(): array
    {
        return ['is_head' => 'boolean', 'active' => 'boolean'];
    }

    /** The login account this person uses on the mobile app (inspectors only). */
    public function account()
    {
        return $this->hasOne(User::class);
    }

    public function scopeActive($q)
    {
        return $q->where('active', true);
    }
}
