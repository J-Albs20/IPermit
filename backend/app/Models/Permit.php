<?php

namespace App\Models;

use App\Models\Concerns\HasExpiryStatus;
use App\Models\Concerns\MapsLegacyNames;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/** sanitary_permit. permit_id = SP-YYYY-00000, `establishment` = the business's entity no. */
class Permit extends Model
{
    use \App\Models\Concerns\HidesWithEstablishment;

    use HasExpiryStatus, MapsLegacyNames;

    public const APPLICATION_TYPES = ['NEW', 'RENEWAL'];
    public const UPDATED_AT = null;

    protected $table = 'sanitary_permit';

    protected $primaryKey = 'permit_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'permit_id', 'establishment', 'type_establishment', 'type_application', 'inspector_name', 'physician_name',
        'date_expiration', 'created_by', 'status',
        // names the screens use
        'permit_no', 'application_type', 'issued_at', 'expires_at', 'establishment_id', 'inspector_id', 'physician_id',
    ];

    /**
     * `status` is the stored status of the application (NEW, RENEWAL, EXPIRED); the `status` the API shows is still
     * worked out from the dates (Active, Expiring, Expired), see HasExpiryStatus. The receipts live in receipt_info.
     */
    protected $with = ['receipts'];

    protected $appends = ['status', 'id', 'permit_no', 'application_type', 'issued_at', 'expires_at', 'establishment_id', 'inspector_id', 'physician_id', 'year', 'or_no', 'or_amount', 'or_date'];

    protected static function booted(): void
    {
        // What the sketch asks of every permit: FOOD / NON-FOOD from the business, a status, and who made it.
        static::creating(function (Permit $p) {
            if (empty($p->type_establishment)) {
                $est = Establishment::where('entity_no', $p->establishment)->first();
                $p->type_establishment = $est?->typeLabel() ?? 'FOOD';
            }
            if (empty($p->getAttributes()['status'] ?? null)) {
                $p->setAttribute('status', $p->type_application ?: 'NEW');
            }
            if (empty($p->created_by)) {
                $p->created_by = request()->user()?->entity_no;
            }
        });
        static::deleting(fn (Permit $p) => ReceiptInfo::where('reference_no', $p->permit_id)->delete());
    }

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'date_expiration' => 'date'];
    }

    public function setTypeApplicationAttribute($value): void
    {
        $this->attributes['type_application'] = strtoupper(trim((string) $value));
    }

    public function getIdAttribute(): ?string { return $this->attributes['permit_id'] ?? null; }
    public function getPermitNoAttribute(): ?string { return $this->attributes['permit_id'] ?? null; }
    public function setPermitNoAttribute($v): void { $this->attributes['permit_id'] = $v; }
    public function getApplicationTypeAttribute(): ?string { return $this->attributes['type_application'] ?? null; }
    public function setApplicationTypeAttribute($v): void { $this->setTypeApplicationAttribute($v); }

    public function getEstablishmentIdAttribute(): ?int
    {
        return Establishment::idOf($this->attributes['establishment'] ?? null);
    }

    public function setEstablishmentIdAttribute($id): void
    {
        $this->attributes['establishment'] = Establishment::whereKey($id)->value('entity_no');
    }

    protected function year(): Attribute
    {
        return Attribute::get(fn () => $this->created_at?->year);
    }

    public function receipts()
    {
        return $this->hasMany(ReceiptInfo::class, 'reference_no', 'permit_id');
    }

    public function officialReceipt(): ?ReceiptInfo
    {
        return $this->receipts->firstWhere('or_type', ReceiptInfo::OFFICIAL);
    }

    protected function orNo(): Attribute
    {
        return Attribute::get(fn () => $this->officialReceipt()?->or_number);
    }

    protected function orAmount(): Attribute
    {
        return Attribute::get(fn () => $this->officialReceipt()?->or_amount);
    }

    protected function orDate(): Attribute
    {
        return Attribute::get(fn () => $this->officialReceipt()?->or_date?->toDateString());
    }

    /** The business (the column `establishment` holds its entity no, so the relation has another name). */
    public function business()
    {
        return $this->belongsTo(Establishment::class, 'establishment', 'entity_no')->withTrashed();
    }

    public function healthCards()
    {
        return $this->hasMany(HealthCard::class, 'permit_id', 'permit_id');
    }

    public function inspections()
    {
        return $this->hasMany(Inspection::class, 'permit_id', 'permit_id');
    }

    /** The API calls the business `establishment`, as before. */
    public function toArray()
    {
        $a = parent::toArray();
        if ($this->relationLoaded('business')) {
            $a['establishment'] = $this->business?->toArray();
            unset($a['business']);
        }

        return $a;
    }

    public function scopeOfYear($q, int $year)
    {
        return $q->whereYear('created_at', $year);
    }
}
