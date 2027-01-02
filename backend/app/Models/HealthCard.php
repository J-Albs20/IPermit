<?php

namespace App\Models;

use App\Models\Concerns\HasExpiryStatus;
use App\Models\Concerns\MapsLegacyNames;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * sanitary_healthcard (EHS Form No. 102-A). healthcard_id = HC-YYYY-000000. It links to a sanitary_permit through
 * permit_id, but a card can stand alone (permit_id empty): it keeps its own copy of the person's details.
 * `employee` is the person's entity no.
 */
class HealthCard extends Model
{
    use \App\Models\Concerns\HidesWithEstablishment;

    use HasExpiryStatus, MapsLegacyNames;

    public const SEXES = ['Male', 'Female'];
    public const UPDATED_AT = null;

    /** The parts of the place-of-work address, kept together in the json column `work_address`. */
    public const ADDRESS_PARTS = ['street', 'barangay', 'city', 'province'];

    protected $table = 'sanitary_healthcard';

    protected $primaryKey = 'healthcard_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'healthcard_id', 'permit_id', 'employee', 'occupation', 'date_expiration', 'created_by', 'status',
        'inspector_name', 'physician_name', 'place_work',
        'full_name', 'age', 'sex', 'nationality', 'work_address', 'photo',
        // names the screens use
        'hc_no', 'entity_no', 'issued_at', 'expires_at', 'inspector_id', 'physician_id', 'establishment_id',
    ];

    // `status` is stored as NEW, RENEWAL or EXPIRED; the `status` the API shows is Active, Expiring or Expired (HasExpiryStatus).

    /** The ID photo is big: it is left out of lists and only sent with a single certificate document. */
    protected $hidden = ['photo'];

    protected $appends = ['status', 'id', 'hc_no', 'entity_no', 'year', 'issued_at', 'expires_at', 'establishment_id', 'inspector_id', 'physician_id'];

    /** Set with establishment_id when a card is made; turned into permit_id when it is saved. */
    private ?int $pendingEstablishment = null;

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'date_expiration' => 'date', 'age' => 'integer', 'work_address' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (HealthCard $card) {
            $a = $card->getAttributes();
            $year = ($card->created_at ?? now())->year;

            if (empty($a['permit_id']) && $card->pendingEstablishment) {
                $card->setAttribute('permit_id', self::permitFor($card->pendingEstablishment, $year));
            }
            if (empty($a['status'])) {
                $card->setAttribute('status', $card->hasEarlierCard($year) ? 'RENEWAL' : 'NEW');
            }
            if (empty($a['created_by'])) {
                $card->setAttribute('created_by', request()->user()?->entity_no);
            }
        });

        // The place of work is the address: STREET, BARANGAY, CITY, PROVINCE (upper case).
        static::saving(function (HealthCard $card) {
            if ($parts = $card->addressParts()) {
                $card->place_work = implode(', ', $parts);
            }
        });

        static::deleting(fn (HealthCard $card) => ReceiptInfo::where('reference_no', $card->healthcard_id)->delete());
    }

    /** This year's permit of an establishment, else its newest one. */
    public static function permitFor(int $establishmentId, int $year): ?string
    {
        $permits = Permit::where('establishment', Establishment::whereKey($establishmentId)->value('entity_no'));

        return (clone $permits)->whereYear('created_at', $year)->value('permit_id')
            ?? (clone $permits)->orderByDesc('created_at')->value('permit_id');
    }

    /** The filled-in parts of work_address, in the order street, barangay, city, province. */
    public function addressParts(): array
    {
        $out = [];
        foreach (self::ADDRESS_PARTS as $part) {
            $v = $this->work_address[$part] ?? null;
            if ($v !== null && $v !== '') {
                $out[] = $v;
            }
        }

        return $out;
    }

    private function hasEarlierCard(int $year): bool
    {
        $no = $this->attributes['employee'] ?? null;

        return ! empty($no) && static::where('employee', $no)->whereYear('created_at', '<', $year)->exists();
    }

    public function getIdAttribute(): ?string { return $this->attributes['healthcard_id'] ?? null; }
    public function getHcNoAttribute(): ?string { return $this->attributes['healthcard_id'] ?? null; }
    public function setHcNoAttribute($v): void { $this->attributes['healthcard_id'] = $v; }
    public function getEntityNoAttribute(): ?string { return $this->attributes['employee'] ?? null; }
    public function setEntityNoAttribute($v): void { $this->attributes['employee'] = ($v === null || $v === '') ? null : $v; }
    public function getYearAttribute(): ?int { return $this->created_at?->year; }

    public function getEstablishmentIdAttribute(): ?int
    {
        return $this->permit_id ? Establishment::idOf(Permit::whereKey($this->permit_id)->value('establishment')) : null;
    }

    public function setEstablishmentIdAttribute($id): void
    {
        $this->pendingEstablishment = $id ? (int) $id : null;
    }

    public function setOccupationAttribute($value): void
    {
        $this->attributes['occupation'] = ($value === null || trim((string) $value) === '') ? null : mb_strtoupper(Str::limit(trim($value), 50, ''));
    }

    public function setPlaceWorkAttribute($value): void
    {
        $this->attributes['place_work'] = ($value === null || trim((string) $value) === '') ? null : mb_strtoupper(Str::limit(trim($value), 150, ''));
    }

    public function receipts()
    {
        return $this->hasMany(ReceiptInfo::class, 'reference_no', 'healthcard_id');
    }

    public function permit()
    {
        return $this->belongsTo(Permit::class, 'permit_id', 'permit_id');
    }

    /** The registered establishment this card belongs to (through its permit), if any. */
    public function establishment()
    {
        return $this->hasOneThrough(Establishment::class, Permit::class, 'permit_id', 'entity_no', 'permit_id', 'establishment')->withTrashed();
    }

    public function scopeOfEstablishment($q, int $establishmentId)
    {
        return $q->whereIn('permit_id', Permit::query()->select('permit_id')
            ->whereIn('establishment', Establishment::query()->select('entity_no')->whereKey($establishmentId)));
    }

    public function scopeOfYear($q, int $year)
    {
        return $q->whereYear('created_at', $year);
    }
}
