<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One receipt of a sanitary permit or a health certificate (table receipt_info).
 * reference_no is the SP-YYYY-00000 or HC-YYYY-000000 number; or_type is Cedula (default) or Official Receipt.
 */
class ReceiptInfo extends Model
{
    public const CEDULA = 'Cedula';
    public const OFFICIAL = 'Official Receipt';
    public const MODULE = 'PCF-Sanitation';

    protected $table = 'receipt_info';

    protected $primaryKey = 'receipt_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['receipt_id', 'reference_no', 'or_type', 'or_number', 'or_date', 'or_amount', 'module'];

    protected function casts(): array
    {
        return ['or_date' => 'date:Y-m-d', 'or_amount' => 'float'];
    }

    protected static function booted(): void
    {
        static::creating(function (ReceiptInfo $r) {
            if (! $r->receipt_id) {
                $r->receipt_id = (string) Str::uuid();
            }
        });
    }

    /** Saves (or replaces) one receipt of a document. An empty number removes that receipt. */
    public static function record(string $reference, string $type, ?string $number, $date = null, $amount = null): void
    {
        $number = trim((string) $number);
        if ($number === '') {
            static::where('reference_no', $reference)->where('or_type', $type)->delete();

            return;
        }

        static::updateOrCreate(
            ['reference_no' => $reference, 'or_type' => $type],
            ['or_number' => $number, 'or_date' => $date ?: now()->toDateString(), 'or_amount' => $amount ?? 0, 'module' => self::MODULE]
        );
    }
}
