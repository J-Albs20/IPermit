<?php

namespace App\Models\Concerns;

use App\Models\Inspection;
use Illuminate\Support\Facades\Storage;

trait FillsEstablishmentPicture
{
    public static function bootFillsEstablishmentPicture(): void
    {
        static::created(function ($photo) {
            try {
                $est = Inspection::find($photo->inspection_id)?->establishment;
                if (! $est || $est->logo_path) {
                    return; // never replaces a picture that is already there
                }
                // A copy, so replacing the picture later cannot delete the inspection's own photo.
                $copy = 'logos/'.basename($photo->path);
                if (Storage::disk('public')->copy($photo->path, $copy)) {
                    $est->update(['logo_path' => $copy]);
                }
            } catch (\Throwable $e) {
                report($e); // the inspection must still be saved
            }
        });
    }
}
