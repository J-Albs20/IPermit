<?php

namespace App\Http\Resources;

use App\Models\Inspection;
use App\Services\HealthCardService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An inspection as the inspector app reads it. The keys are the ones the Flutter app already speaks:
 * status "pending" | "completed", result "passed" | "failed", a checklist of {item, passed, assessment, measure}.
 *
 * @mixin Inspection
 */
class MobileInspectionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Inspection $i */
        $i = $this->resource;
        $est = $i->establishment;
        $food = $est?->classification === 'food';
        $done = $i->status === Inspection::COMPLETED;
        $permit = $est?->latestPermit;

        return [
            'id' => $i->id,
            'status' => $i->status,
            'result' => $this->result($i, $food, $done),
            'remarks' => $i->violations,
            'checklist' => $done && $food ? $this->checklist($i) : [],
            'scheduled_date' => ($i->scheduled_for ?? ($done ? null : $i->date_inspection))?->toDateString(),
            'inspected_at' => $i->submitted_at?->toIso8601String(),
            'inspected_on' => $done ? $i->inspected_on : null,
            'sanitary_permit_no' => $permit?->permit_no,
            'application_type' => $permit ? strtolower($permit->application_type) : null,
            'inspection_type' => null,
            // Until it is submitted the counts follow the establishment as it is today; afterwards they are what was recorded.
            'personnel_count' => ($done || ! $est) ? $i->personnel_count : $est->employees()->count(),
            'health_certificates' => ($done || ! $est) ? $i->certificate_count : $est->certifiedEmployeeCount(),
            'demerit_points' => $done && $food ? $i->demerit_total : null,
            'rating' => $done && $food ? $i->rating : null,
            'standard' => $done && $food ? $i->standard : null,
            'team' => $i->aides->map(fn ($a) => ['id' => $a->id, 'name' => $a->full_name, 'position' => $a->position])->values(),
            'received_by' => $i->received_by,
            'owner_signature' => $i->owner_signature_url,
            'establishment' => $est ? [
                'id' => $est->id,
                'name' => $est->business_name,
                'address' => $est->full_address,
                'latitude' => $est->latitude,
                'longitude' => $est->longitude,
                'owner_name' => $est->owner_name,
                'type' => $est->classification,           // food | non_food
                'nature_of_business' => $est->nature_of_business,
                'personnel_count' => $est->employees_count ?? $est->employees()->count(),
                'photo_url' => $est->photo_url,
            ] : null,
            'photos' => $i->relationLoaded('photos') ? $i->photos->pluck('url')->values() : [],
        ];
    }

    /** Food: rated under 50 is a fail. Non-food has no rating: violations noted is a fail. */
    private function result(Inspection $i, bool $food, bool $done): ?string
    {
        if (! $done) {
            return null;
        }
        if ($food && $i->rating !== null) {
            return $i->rating >= 50 ? 'passed' : 'failed';
        }

        return trim((string) $i->violations) !== '' ? 'failed' : 'passed';
    }

    /** All 20 items of the form; the ones recorded as a demerit are the ones not complied with. */
    private function checklist(Inspection $i): array
    {
        $failed = $i->items->keyBy('item_no');

        return collect(config('sanitary.items'))->map(function ($label, $no) use ($failed) {
            $row = $failed->get($no);

            return [
                'item' => $label,
                'passed' => $row === null,
                'assessment' => $row?->assessment,
                'measure' => $row?->corrective_measure,
            ];
        })->values()->all();
    }
}
