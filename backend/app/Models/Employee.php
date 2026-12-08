<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    protected $fillable = ['establishment_id', 'entity_no', 'full_name', 'occupation', 'employment_status', 'employment_type'];

    public function establishment()
    {
        return $this->belongsTo(Establishment::class);
    }

    public function healthCards()
    {
        return $this->hasMany(HealthCard::class);
    }
}
