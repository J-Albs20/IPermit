<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class Files
{
    /**
     * Public link of a stored upload. On R2 it is the bucket's public address; on the local disk it is built from the
     * request's own host, so a phone reaching the server by IP or adb reverse still gets a working link.
     */
    public static function url(string $path): string
    {
        if (config('filesystems.disks.public.driver') === 's3') {
            return Storage::disk('public')->url($path);
        }

        return url('storage/'.ltrim($path, '/'));
    }
}
