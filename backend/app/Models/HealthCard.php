<?php

namespace App\Models;

use App\Models\Concerns\HasExpiryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A health certificate (EHS Form No. 102-A). It keeps its own copy of the person's details, so it can stand alone:
 * a card does not need an establishment. When there is one, `establishment_id` / `employee_id` link it to the
 * establishment's employee list.
 */
class HealthCard extends Model
{
    use HasExpiryStatus;

    public const SEXES = ['Male', 'Female'];

    /** The parts of the place-of-work address, kept together in the json column `work_address`. */
    public const ADDRESS_PARTS = ['street', 'barangay', 'city', 'province'];

    protected $fillable = [
        'hc_no', 'establishment_id', 'employee_id', 'permit_id', 'year', 'issued_at', 'expires_at',
        'entity_no', 'full_name', 'occupation', 'age', 'sex', 'nationality', 'place_work', 'work_address', 'inspector_id', 'physician_id',
        'status', 'created_by',
    ];

    // `status` is stored as NEW, RENEWAL or EXPIRED; the `status` the API shows is Active, Expiring or Expired (HasExpiryStatus).

    protected $appends = ['status'];

    protected function casts(): array
    {
        return ['issued_at' => 'date:Y-m-d', 'expires_at' => 'date:Y-m-d', 'age' => 'integer', 'work_address' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (HealthCard $card) {
            $a = $card->getAttributes();
            if (empty($a['permit_id']) && ! empty($a['establishment_id'])) {
                $card->setAttribute('permit_id', Permit::where('establishment_id', $a['establishment_id'])->whereYear('issued_at', $a['year'] ?? now()->year)->value('id'));
            }
            if (empty($a['status'])) {
                $card->setAttribute('status', $card->hasEarlierCard() ? 'RENEWAL' : 'NEW');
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

        static::deleting(fn (HealthCard $card) => ReceiptInfo::where('reference_no', $card->hc_no)->delete());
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

    private function hasEarlierCard(): bool
    {
        $a = $this->getAttributes();

        return ! empty($a['entity_no']) && static::where('entity_no', $a['entity_no'])->where('year', '<', $a['year'] ?? now()->year)->exists();
    }

    public function setOccupationAttribute($value): void
    {
        $this->attributes['occupation'] = ($value === null || trim((string) $value) === '') ? null : mb_strtoupper(trim($value));
    }

    public function setPlaceWorkAttribute($value): void
    {
        $this->attributes['place_work'] = ($value === null || trim((string) $value) === '') ? null : mb_strtoupper(Str::limit(trim($value), 150, ''));
    }

    public function receipts()
    {
        return $this->hasMany(ReceiptInfo::class, 'reference_no', 'hc_no');
    }

    public function permit()
    {
        return $this->belongsTo(Permit::class);
    }

    public function establishment()
    {
        return $this->belongsTo(Establishment::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function inspector()
    {
        return $this->belongsTo(Personnel::class, 'inspector_id');
    }

    public function physician()
    {
        return $this->belongsTo(Personnel::class, 'physician_id');
    }
}
