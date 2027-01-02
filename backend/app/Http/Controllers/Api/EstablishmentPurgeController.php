<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\SanitaryOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EstablishmentPurgeController extends Controller
{
    public function destroy(int $id)
    {
        // Only something already in Deleted items can be removed for good.
        $est = Establishment::onlyTrashed()->findOrFail($id);
        $files = [$est->logo_path];

        DB::transaction(function () use ($est, &$files) {
            $permits = Permit::withoutGlobalScope('not_deleted')->where('establishment', $est->entity_no)->get();
            $ids = $permits->pluck('permit_id');

            SanitaryOrder::withoutGlobalScope('not_deleted')->where('establishment_id', $est->id)->get()->each->delete();

            foreach (Inspection::withoutGlobalScope('not_deleted')->whereIn('permit_id', $ids)->get() as $inspection) {
                $files = array_merge($files, $inspection->photos()->pluck('path')->all(), [$inspection->owner_signature_path]);
                $inspection->delete();
            }

            // Employees and their health certificates are kept.
            HealthCard::withoutGlobalScope('not_deleted')->whereIn('permit_id', $ids)->toBase()->update(['deleted_at' => null]);
            DB::table('employees')->where('establishment_id', $est->id)->update(['establishment_id' => null]);
            $permits->each->delete();
            $est->forceDelete();
        });

        try {
            Storage::disk('public')->delete(array_values(array_filter($files)));
        } catch (\Throwable $e) {
            report($e); // the records are already gone; leftover files are only logged
        }

        return response()->json(['message' => 'Deleted permanently.']);
    }
}
