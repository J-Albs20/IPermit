<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'actor', 'actor_entity_no', 'action', 'subject_type', 'subject_id', 'summary', 'changes', 'ip'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }
}
