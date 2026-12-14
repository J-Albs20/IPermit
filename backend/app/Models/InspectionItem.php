<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InspectionItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['inspection_id', 'item_no', 'assessment', 'corrective_measure'];

    protected $appends = ['item_label'];

    protected $casts = ['inspection_id' => 'string'];

    public function getItemLabelAttribute(): ?string
    {
        return config('sanitary.items')[$this->item_no] ?? null;
    }
}
