<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Resources\MobileInspectionResource;
use App\Models\Establishment;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\Personnel;
use App\Services\InspectionScorer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** The inspections the office assigned to the signed-in inspector, and sending the finished one back. */
class MobileInspectionController extends Controller
{
    private const WITH = ['establishment.latestPermit', 'items', 'photos'];

    /** GET /api/inspector/inspections?status=pending|completed */
    public function index(Request $request)
    {
        $rows = Inspection::with(self::WITH)
            ->byInspector($request->user()->personnel_id)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderBy('date_inspection', $request->query('status') === 'completed' ? 'desc' : 'asc')
            ->orderBy('inspection_id')
            ->get();

        return MobileInspectionResource::collection($rows);
    }

    /**
     * POST /api/inspector/inspections  { establishment_id, scheduled_for? }
     * The inspector chooses the establishment; the office does not have to assign it. The inspection is created for
     * the signed-in inspector (today unless a later date is given). Choosing an establishment you already picked
     * returns that same inspection; one picked by another inspector is refused so nobody inspects it twice.
     */
    public function claim(Request $request)
    {
        $d = $request->validate([
            'establishment_id' => ['required', 'integer', 'exists:establishments,id'],
            'scheduled_for' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        $personnelId = $request->user()->personnel_id;
        $mine = Personnel::entityOf($personnelId);
        $est = Establishment::findOrFail($d['establishment_id']);

        $open = Inspection::pending()
            ->whereIn('permit_id', Permit::where('establishment', $est->entity_no)->select('permit_id'))
            ->first();

        if ($open) {
            if ($open->inspector_name === $mine) {
                return (new MobileInspectionResource($open->load(self::WITH)))->response()->setStatusCode(200);
            }
            $who = Personnel::where('entity_no', $open->inspector_name)->value('full_name') ?? 'another inspector';

            return response()->json(['message' => "This establishment is already being inspected by {$who}."], 409);
        }

        $date = $d['scheduled_for'] ?? now()->toDateString();
        $inspection = Inspection::create([
            'establishment_id' => $est->id,
            'inspector_id' => $personnelId,
            'status' => Inspection::PENDING,
            'scheduled_for' => $date,
            'inspected_on' => $date,
            'created_by' => $mine,
            'personnel_count' => $est->employees()->count(),
            'certificate_count' => $est->certifiedEmployeeCount(),
        ]);

        return (new MobileInspectionResource($inspection->load(self::WITH)))->response()->setStatusCode(201);
    }

    /**
     * POST /api/inspector/inspections/{id}/pin  { latitude, longitude }
     * Pins the establishment on the map from where the inspector stands. The map, the directions and the office
     * map all read these coordinates.
     */
    public function pin(Request $request, string $id)
    {
        $d = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $inspection = $this->owned($request, $id);

        if ($inspection->status === Inspection::COMPLETED) {
            return response()->json(['message' => 'This inspection was already submitted.'], 409);
        }

        $est = $inspection->establishment;
        if (! $est) {
            return response()->json(['message' => 'This inspection has no establishment to pin.'], 422);
        }

        $est->update(['latitude' => round((float) $d['latitude'], 7), 'longitude' => round((float) $d['longitude'], 7)]);
        Log::info('establishment pinned', ['inspection' => $inspection->inspection_id, 'establishment' => $est->id, 'by' => $request->user()->id]);

        return new MobileInspectionResource($inspection->fresh(self::WITH));
    }

    /**
     * POST /api/inspector/inspections/{id}/establishment-photo  (multipart/form-data, field `photo`)
     * The photo of the establishment, taken when the inspection starts. It replaces the earlier photo and is
     * shown on the office map (in the pin) and on the establishment page.
     */
    public function establishmentPhoto(Request $request, string $id)
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        $inspection = $this->owned($request, $id);

        if ($inspection->status === Inspection::COMPLETED) {
            return response()->json(['message' => 'This inspection was already submitted.'], 409);
        }

        $est = $inspection->establishment;
        if (! $est) {
            return response()->json(['message' => 'This inspection has no establishment.'], 422);
        }

        $old = $est->photo_path;
        $est->update(['photo_path' => $request->file('photo')->store("establishments/{$est->id}", 'public')]);
        if ($old) {
            Storage::disk('public')->delete($old);
        }
        Log::info('establishment photo taken', ['inspection' => $inspection->inspection_id, 'establishment' => $est->id, 'by' => $request->user()->id]);

        return new MobileInspectionResource($inspection->fresh(self::WITH));
    }

    /** GET /api/inspector/inspections/{id} */
    public function show(Request $request, string $id)
    {
        return new MobileInspectionResource($this->owned($request, $id));
    }

    /** POST /api/inspector/inspections/{id}/submit  (multipart/form-data) */
    public function submit(Request $request, string $id)
    {
        Log::info('mobile submit received', ['inspection' => $id, 'user' => $request->user()?->id, 'fields' => array_keys($request->all())]);

        $inspection = $this->owned($request, $id);

        if ($inspection->status === Inspection::COMPLETED) {
            return response()->json(['message' => 'This inspection was already submitted.'], 409);
        }

        // Multipart bodies carry the checklist as a JSON string.
        if (is_string($request->input('checklist'))) {
            $request->merge(['checklist' => json_decode($request->input('checklist'), true) ?? []]);
        }

        $d = $request->validate([
            'inspected_on' => ['required', 'date', 'before_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'received_by' => ['nullable', 'string', 'max:150'],
            'personnel_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'health_certificates' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'team' => ['nullable', 'array', 'max:4'],
            'team.*' => ['distinct', 'integer', \Illuminate\Validation\Rule::exists('personnel', 'id')->where('role', 'aide')],
            'checklist' => ['nullable', 'array', 'max:20'],
            'checklist.*.item' => ['required', 'string', 'max:255'],
            'checklist.*.passed' => ['required', 'boolean'],
            'checklist.*.assessment' => ['nullable', 'string', 'max:1000'],
            'checklist.*.measure' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['image', 'max:5120'],
            'owner_signature' => ['nullable', 'image', 'max:2048'],
        ]);

        $food = $inspection->establishment->classification === 'food';
        $failed = $food ? $this->failedItems($d['checklist'] ?? []) : [];

        DB::transaction(function () use ($request, $inspection, $d, $food, $failed) {
            $date = \Illuminate\Support\Carbon::parse($d['inspected_on']);

            $inspection->fill([
                'status' => Inspection::COMPLETED,
                'inspected_on' => $date,
                'personnel_count' => $d['personnel_count'] ?? $inspection->personnel_count,
                'certificate_count' => $d['health_certificates'] ?? $inspection->certificate_count,
                'violations' => $d['remarks'] ?? null,
                // The office form keeps an overall assessment and measurement too; build them from the failed items.
                'assessment' => $food ? $this->summary($failed, 'assessment') : null,
                'measurement' => $food ? $this->summary($failed, 'measure') : null,
                'demerit' => $food ? Inspection::demeritCode(array_keys($failed)) : null,
                'received_by' => $d['received_by'] ?? null,
                'latitude' => $d['latitude'] ?? null,
                'longitude' => $d['longitude'] ?? null,
                'submitted_at' => now(),
                'submitted_via' => 'mobile',
                // The schema logs who made the record (an entity no). Keep the office's value if there is one.
                'created_by' => $inspection->created_by ?: $inspection->inspector_name,
            ] + ($food
                ? InspectionScorer::score(count($failed))     // scores are worked out here, never trusted from the phone
                : ['demerit_total' => 0, 'rating' => null, 'standard' => null]));
            $inspection->setAideIds($d['team'] ?? []);
            $inspection->save();
            Log::info('mobile submit saved', ['inspection' => $inspection->inspection_id, 'demerit' => $inspection->demerit, 'aides' => $inspection->sanitary_aides, 'submitted_at' => (string) $inspection->submitted_at]);

            $inspection->items()->delete();
            foreach ($failed as $no => $row) {
                $inspection->items()->create([
                    'item_no' => $no,
                    'assessment' => $row['assessment'] ?? null,
                    'corrective_measure' => $row['measure'] ?? null,
                ]);
            }

            foreach ($request->file('photos', []) as $photo) {
                $inspection->photos()->create(['path' => $photo->store("inspections/{$inspection->id}", 'public')]);
            }
            if ($request->hasFile('owner_signature')) {
                $inspection->update(['owner_signature_path' => $request->file('owner_signature')->store("signatures/{$inspection->id}", 'public')]);
            }
        });

        return new MobileInspectionResource($inspection->fresh(self::WITH));
    }

    /** One line per failed item ("Kitchen: ...") for the overall assessment / measurement columns; null when empty. */
    private function summary(array $failed, string $key): ?string
    {
        $items = config('sanitary.items');
        $lines = [];

        foreach ($failed as $no => $row) {
            $text = trim((string) ($row[$key] ?? ''));
            if ($text !== '') {
                $lines[] = ($items[$no] ?? "Item $no").': '.$text;
            }
        }

        return $lines ? mb_substr(implode("\n", $lines), 0, 5000) : null;
    }

    /**
     * The checklist items marked "not complying", keyed by their number on the official form. A name the form does
     * not have is rejected, so a typo can never silently drop a demerit.
     *
     * @return array<int, array{item:string, passed:bool, assessment?:?string, measure?:?string}>
     */
    private function failedItems(array $checklist): array
    {
        $byName = collect(config('sanitary.items'))->mapWithKeys(fn ($label, $no) => [mb_strtolower(trim($label)) => $no]);
        $failed = [];

        foreach ($checklist as $i => $row) {
            $no = $byName->get(mb_strtolower(trim($row['item'] ?? '')));
            if ($no === null) {
                throw ValidationException::withMessages(["checklist.$i.item" => ['Not an item of the sanitary inspection form.']]);
            }
            if (! ($row['passed'] ?? true)) {
                $failed[$no] = $row;
            }
        }

        ksort($failed);

        return $failed;
    }

    /** Only inspections assigned to this inspector; anything else is a 404. */
    private function owned(Request $request, string $id): Inspection
    {
        return Inspection::with(self::WITH)->byInspector($request->user()->personnel_id)->findOrFail($id);
    }
}
