<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class EstablishmentPhotoController extends Controller
{
    /** POST /api/inspector/inspections/{id}/establishment-photo  (photo) */
    public function store(Request $request, string $id)
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);

        // Only inspections assigned to this inspector.
        $inspection = Inspection::query()->byInspector($request->user()->personnel_id)->findOrFail($id);
        $est = $inspection->establishment;
        abort_if(! $est, 422, 'This inspection has no establishment.');

        $path = $request->file('photo')->store('logos', 'public');
        abort_if(! $path, 500, 'The photo could not be saved.');

        $old = $est->logo_path;
        $est->update(['logo_path' => $path]);
        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return response()->json(['message' => 'Photo saved.', 'logo_url' => $est->logo_url]);
    }
}
