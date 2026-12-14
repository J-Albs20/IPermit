<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Establishment extends Model
{
    public const CLASSIFICATIONS = ['food', 'non_food'];

    private static ?array $map = null;

    protected static function booted(): void
    {
        static::saved(fn () => self::$map = null);
        static::deleted(fn () => self::$map = null);
    }

    /** The id of the establishment with this entity no (documents store the entity no). */
    public static function idOf(?string $entityNo): ?int
    {
        self::$map ??= static::query()->pluck('id', 'entity_no')->all();

        return $entityNo ? (self::$map[$entityNo] ?? null) : null;
    }

    protected $fillable = [
        'entity_no', 'etracs_id', 'business_name', 'owner_name', 'nature_of_business', 'classification',
        'street', 'barangay', 'city', 'province', 'latitude', 'longitude', 'logo_path',
    ];

    /** The four parts live in ONE json column, `address`, and are read and written through the accessors below. */
    public const ADDRESS_PARTS = ['street', 'barangay', 'city', 'province'];

    protected $appends = ['logo_url', 'full_address', 'street', 'barangay', 'city', 'province'];

    protected $hidden = ['logo_path', 'address'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'address' => 'array'];
    }

    private function addressPart(string $part): ?string
    {
        $v = $this->address[$part] ?? null;

        return ($v === null || $v === '') ? null : (string) $v;
    }

    private function setAddressPart(string $part, mixed $value): void
    {
        $address = array_merge(array_fill_keys(self::ADDRESS_PARTS, null), $this->address ?? []);
        $address[$part] = ($value === null || $value === '') ? null : $value;
        $this->address = $address;
    }

    public function getStreetAttribute(): ?string { return $this->addressPart('street'); }
    public function getBarangayAttribute(): ?string { return $this->addressPart('barangay'); }
    public function getCityAttribute(): ?string { return $this->addressPart('city'); }
    public function getProvinceAttribute(): ?string { return $this->addressPart('province'); }

    public function setStreetAttribute($value): void { $this->setAddressPart('street', $value); }
    public function setBarangayAttribute($value): void { $this->setAddressPart('barangay', $value); }
    public function setCityAttribute($value): void { $this->setAddressPart('city', $value); }
    public function setProvinceAttribute($value): void { $this->setAddressPart('province', $value); }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    /** "Street, Barangay, City" as printed on permits. */
    public function getFullAddressAttribute(): string
    {
        return collect([$this->street, $this->barangay, $this->city, $this->province])->filter()->implode(', ');
    }

    public function employees()
    {
        return $this->hasMany(Employee::class)->orderBy('full_name');
    }

    /** FOOD or NON-FOOD, as the permit records it. */
    public function typeLabel(): string
    {
        return $this->classification === 'food' ? 'FOOD' : 'NON-FOOD';
    }

    public function permits()
    {
        return $this->hasMany(Permit::class, 'establishment', 'entity_no')->orderByDesc('created_at')->orderByDesc('permit_id');
    }

    /** The newest permit: this is the one the permit list and the map show. */
    public function latestPermit()
    {
        return $this->hasOne(Permit::class, 'establishment', 'entity_no')->ofMany(['created_at' => 'max', 'permit_id' => 'max']);
    }

    /** Health certificates issued under this establishment's permits. */
    public function healthCards()
    {
        return $this->hasManyThrough(HealthCard::class, Permit::class, 'establishment', 'permit_id', 'entity_no', 'permit_id');
    }

    public function inspections()
    {
        return $this->hasManyThrough(Inspection::class, Permit::class, 'establishment', 'permit_id', 'entity_no', 'permit_id')
            ->orderByDesc('sanitary_inspection.date_inspection')->orderByDesc('sanitary_inspection.inspection_id');
    }

    public function sanitaryOrders()
    {
        return $this->hasMany(SanitaryOrder::class)->orderByDesc('processed_on')->orderByDesc('id');
    }
}
