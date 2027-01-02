<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\SanitaryOrder;
use Illuminate\Support\Facades\DB;

class EstablishmentTrashController extends Controller
{
    public function index()
    {
        return response()->json(Establishment::onlyTrashed()->orderByDesc('deleted_at')->get());
    }

    public function destroy(Establishment $establishment)
    {
        DB::transaction(function () use ($establishment) {
            $establishment->delete();
            // Related records get the same time stamp, so Restore knows what went with it.
            $stamp = $establishment->fresh()->getRawOriginal('deleted_at');
            foreach ($this->related($establishment) as $query) {
                $query->whereNull('deleted_at')->toBase()->update(['deleted_at' => $stamp]);
            }
        });

        return response()->json(['message' => 'Moved to Deleted items.']);
    }

    public function restore(int $id)
    {
        $establishment = Establishment::onlyTrashed()->findOrFail($id);

        DB::transaction(function () use ($establishment) {
            $stamp = $establishment->getRawOriginal('deleted_at');
            foreach ($this->related($establishment) as $query) {
                $query->where('deleted_at', $stamp)->toBase()->update(['deleted_at' => null]);
            }
            $establishment->restore();
        });

        return response()->json(['message' => 'Restored.']);
    }

    /** Every record that belongs to this establishment, hidden or not. */
    private function related(Establishment $e): array
    {
        $permits = Permit::withoutGlobalScope('not_deleted')->where('establishment', $e->entity_no);
        $permitIds = (clone $permits)->pluck('permit_id');

        return [
            $permits,
            Inspection::withoutGlobalScope('not_deleted')->whereIn('permit_id', $permitIds),
            HealthCard::withoutGlobalScope('not_deleted')->whereIn('permit_id', $permitIds),
            SanitaryOrder::withoutGlobalScope('not_deleted')->where('establishment_id', $e->id),
        ];
    }
}
