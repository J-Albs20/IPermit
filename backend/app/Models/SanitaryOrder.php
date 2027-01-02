<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SanitaryOrder extends Model
{
    use \App\Models\Concerns\HidesWithEstablishment;

    protected $fillable = [
        'establishment_id', 'inspection_id', 'sequence', 'inspected_on', 'reinspected_on', 'processed_on',
        'violations_noted', 'order_text', 'head_inspector_id', 'physician_id', 'created_by',
    ];

    protected function casts(): array
    {
        return ['inspected_on' => 'date:Y-m-d', 'reinspected_on' => 'date:Y-m-d', 'processed_on' => 'date:Y-m-d'];
    }

    public function establishment()
    {
        return $this->belongsTo(Establishment::class);
    }

    public function inspection()
    {
        return $this->belongsTo(Inspection::class, 'inspection_id', 'inspection_id');
    }

    public function headInspector()
    {
        return $this->belongsTo(Personnel::class, 'head_inspector_id');
    }

    public function physician()
    {
        return $this->belongsTo(Personnel::class, 'physician_id');
    }

    /** Inspectors and aides named on the order. */
    public function personnel()
    {
        return $this->belongsToMany(Personnel::class, 'sanitary_order_personnel', 'sanitary_order_id', 'personnel_id');
    }
}
