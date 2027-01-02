<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InspectionPhoto extends Model
{
    use \App\Models\Concerns\FillsEstablishmentPicture;

    protected $fillable = ['inspection_id', 'path'];

    protected $casts = ['inspection_id' => 'string'];

    protected $appends = ['url'];

    /** Built from the request's own host, so a phone reaching the server by IP or adb reverse gets a working link. */
    public function getUrlAttribute(): string
    {
        return \App\Support\Files::url($this->path);
    }
}
