<?php

namespace App\Models;

use App\Models\Concerns\MapsLegacyNames;
use App\Services\DocumentNumber;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * sanitary_inspection. inspection_id = IS-YYYY-000000, permit_id = the permit it belongs to, sanitary_aides = the
 * aides' entity nos (comma separated). The columns after `submitted_via` in the migration are the app's own.
 */
class Inspection extends Model
{
    use \App\Models\Concerns\HidesWithEstablishment;

    use MapsLegacyNames;

    public const PENDING = 'pending';
    public const COMPLETED = 'completed';
    public const UPDATED_AT = null;

    protected $table = 'sanitary_inspection';

    protected $primaryKey = 'inspection_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'inspection_id', 'permit_id', 'date_inspection', 'inspector_name', 'sanitary_aides', 'demerit', 'assessment', 'measurement',
        'sanitary_violations', 'no_personnel', 'no_healthcard', 'no_sanitarypermit', 'created_by',
        'demerit_total', 'rating', 'standard', 'status', 'scheduled_for', 'latitude', 'longitude', 'received_by',
        'owner_signature_path', 'submitted_at', 'submitted_via',
        // names the screens use
        'inspection_no', 'establishment_id', 'inspector_id', 'inspected_on', 'personnel_count', 'certificate_count', 'permit_count', 'violations',
    ];

    protected $appends = ['id', 'inspection_no', 'inspected_on', 'personnel_count', 'certificate_count', 'permit_count', 'violations', 'establishment_id', 'inspector_id', 'aides', 'owner_signature_url'];

    protected $hidden = ['owner_signature_path'];

    private ?int $pendingEstablishment = null;

    protected static function booted(): void
    {
        // IS-YYYY-000000, the permit it belongs to, the number of permits released and who made it.
        static::creating(function (Inspection $i) {
            $a = $i->getAttributes();
            $year = Carbon::parse($a['date_inspection'] ?? $a['scheduled_for'] ?? now())->year;

            if (empty($a['inspection_id'])) {
                $i->setAttribute('inspection_id', DocumentNumber::inspection($year));
            }
            if ($i->pendingEstablishment) {
                $entity = Establishment::whereKey($i->pendingEstablishment)->value('entity_no');
                $permits = Permit::where('establishment', $entity);
                if (empty($a['permit_id'])) {
                    $i->setAttribute('permit_id', (clone $permits)->whereYear('created_at', $year)->value('permit_id') ?? (clone $permits)->orderByDesc('created_at')->value('permit_id'));
                }
                if (! isset($a['no_sanitarypermit'])) {
                    $i->setAttribute('no_sanitarypermit', (clone $permits)->count());
                }
            }
            if (empty($a['created_by'])) {
                $i->setAttribute('created_by', request()->user()?->entity_no);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime', 'date_inspection' => 'date:Y-m-d', 'scheduled_for' => 'date:Y-m-d',
            'submitted_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float',
        ];
    }

    public function getIdAttribute(): ?string { return $this->attributes['inspection_id'] ?? null; }
    public function getInspectionNoAttribute(): ?string { return $this->attributes['inspection_id'] ?? null; }
    public function setInspectionNoAttribute($v): void { $this->attributes['inspection_id'] = $v; }

    public function getInspectedOnAttribute(): ?string { return $this->date_inspection?->toDateString(); }
    public function setInspectedOnAttribute($v): void { $this->attributes['date_inspection'] = $v ? Carbon::parse($v)->toDateString() : null; }
    public function getPersonnelCountAttribute(): int { return (int) ($this->attributes['no_personnel'] ?? 0); }
    public function setPersonnelCountAttribute($v): void { $this->attributes['no_personnel'] = (int) $v; }
    public function getCertificateCountAttribute(): int { return (int) ($this->attributes['no_healthcard'] ?? 0); }
    public function setCertificateCountAttribute($v): void { $this->attributes['no_healthcard'] = (int) $v; }
    public function getPermitCountAttribute(): int { return (int) ($this->attributes['no_sanitarypermit'] ?? 0); }
    public function setPermitCountAttribute($v): void { $this->attributes['no_sanitarypermit'] = (int) $v; }
    public function getViolationsAttribute(): ?string { return $this->attributes['sanitary_violations'] ?? null; }
    public function setViolationsAttribute($v): void { $this->attributes['sanitary_violations'] = $v; }

    public function getEstablishmentIdAttribute(): ?int
    {
        return $this->permit_id ? Establishment::idOf(Permit::whereKey($this->permit_id)->value('establishment')) : null;
    }

    public function setEstablishmentIdAttribute($id): void
    {
        $this->pendingEstablishment = $id ? (int) $id : null;
    }

    /** The aides named in sanitary_aides, as personnel records. */
    public function getAidesAttribute()
    {
        $nos = array_values(array_filter(explode(',', (string) ($this->attributes['sanitary_aides'] ?? ''))));

        return $nos ? Personnel::whereIn('entity_no', $nos)->get() : collect();
    }

    /** Stores the aides (personnel ids) as their entity nos, comma separated, at most 60 characters. */
    public function setAideIds(array $ids): void
    {
        $nos = Personnel::whereIn('id', $ids)->pluck('entity_no')->all();
        $this->attributes['sanitary_aides'] = $nos ? mb_substr(implode(',', $nos), 0, 60) : null;
    }

    /**
     * The failed checklist items as demerit codes, as in the schema sketch ("Demerit_05"): items 1, 2 and 5 give
     * "Demerit_01,Demerit_02,Demerit_05" (null when none failed).
     */
    public static function demeritCode(iterable $itemNumbers): ?string
    {
        $nos = collect($itemNumbers)->map(fn ($n) => (int) $n)->unique()->sort()->values();

        return $nos->isEmpty() ? null : $nos->map(fn ($n) => 'Demerit_'.str_pad((string) $n, 2, '0', STR_PAD_LEFT))->implode(',');
    }

    public function getOwnerSignatureUrlAttribute(): ?string
    {
        return $this->owner_signature_path ? \App\Support\Files::url($this->owner_signature_path) : null;
    }

    public function scopeCompleted($q)
    {
        return $q->where('status', self::COMPLETED);
    }

    public function scopePending($q)
    {
        return $q->where('status', self::PENDING);
    }

    public function scopeOfEstablishment($q, int $establishmentId)
    {
        return $q->whereIn('permit_id', Permit::query()->select('permit_id')
            ->whereIn('establishment', Establishment::query()->select('entity_no')->whereKey($establishmentId)));
    }

    public function scopeByInspector($q, ?int $personnelId)
    {
        return $q->where('inspector_name', Personnel::entityOf($personnelId) ?? '-');
    }

    public function permit()
    {
        return $this->belongsTo(Permit::class, 'permit_id', 'permit_id');
    }

    public function establishment()
    {
        return $this->hasOneThrough(Establishment::class, Permit::class, 'permit_id', 'entity_no', 'permit_id', 'establishment')->withTrashed();
    }

    public function photos()
    {
        return $this->hasMany(InspectionPhoto::class, 'inspection_id', 'inspection_id');
    }

    public function items()
    {
        return $this->hasMany(InspectionItem::class, 'inspection_id', 'inspection_id')->orderBy('item_no');
    }

    public function sanitaryOrders()
    {
        return $this->hasMany(SanitaryOrder::class, 'inspection_id', 'inspection_id');
    }
}
