<?php

namespace App\Models;

use App\Models\Concerns\HasExpiryStatus;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Permit extends Model
{
    use HasExpiryStatus;

    public const APPLICATION_TYPES = ['NEW', 'RENEWAL'];

    protected $fillable = [
        'permit_no', 'establishment_id', 'application_type', 'type_establishment', 'issued_at', 'expires_at',
        'inspector_id', 'physician_id', 'status', 'created_by',
    ];

    /**
     * `status` is the stored status of the application (NEW, RENEWAL, EXPIRED); the `status` the API shows is still
     * worked out from the dates (Active, Expiring, Expired), see HasExpiryStatus. The receipts live in receipt_info.
     */
    protected $with = ['receipts'];

    protected $appends = ['status', 'year', 'or_no', 'or_amount', 'or_date'];

    protected static function booted(): void
    {
        static::deleting(fn (Permit $p) => ReceiptInfo::where('reference_no', $p->permit_no)->delete());
    }

    public function setApplicationTypeAttribute($value): void
    {
        $this->attributes['application_type'] = strtoupper(trim((string) $value));
    }

    protected function casts(): array
    {
        return [
            'issued_at' => 'date:Y-m-d',
            'expires_at' => 'date:Y-m-d',
        ];
    }

    protected function year(): Attribute
    {
        return Attribute::get(fn () => $this->issued_at?->year);
    }

    public function receipts()
    {
        return $this->hasMany(ReceiptInfo::class, 'reference_no', 'permit_no');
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

    public function establishment()
    {
        return $this->belongsTo(Establishment::class);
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
