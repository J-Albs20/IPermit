<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;

    /**
     * admin: everything, incl. deleting records and managing personnel. staff: day-to-day work.
     * inspector: signs in on the mobile app only (never on the office web app); linked to a personnel record.
     */
    public const ROLES = ['staff', 'admin', 'inspector'];

    protected $fillable = ['name', 'email', 'password', 'role', 'personnel_id', 'entity_no'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }

    public function personnel()
    {
        return $this->belongsTo(Personnel::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}
