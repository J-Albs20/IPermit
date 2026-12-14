<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The people named on documents. Documents store their ENTITY NO (char 15); this table turns it into a name. */
class Personnel extends Model
{
    protected $table = 'personnel';

    public const ROLES = ['inspector', 'aide', 'physician'];

    protected $fillable = ['entity_no', 'full_name', 'position', 'role', 'is_head', 'active'];

    private static ?array $map = null;

    protected function casts(): array
    {
        return ['is_head' => 'boolean', 'active' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Someone without an entity number from SCIMS gets a local one, so documents can always point at them.
        static::creating(function (Personnel $p) {
            if (empty($p->entity_no)) {
                $p->entity_no = 'PER'.str_pad((string) ((int) static::max('id') + 1), 7, '0', STR_PAD_LEFT);
            }
        });
        static::saved(fn () => self::$map = null);
        static::deleted(fn () => self::$map = null);
    }

    /** [entity_no => id] */
    public static function entityMap(): array
    {
        return self::$map ??= static::query()->pluck('id', 'entity_no')->all();
    }

    public static function idOf(?string $entityNo): ?int
    {
        return $entityNo ? (self::entityMap()[$entityNo] ?? null) : null;
    }

    public static function entityOf($id): ?string
    {
        return $id ? (array_search((int) $id, self::entityMap(), true) ?: null) : null;
    }

    /** The login account this person uses on the mobile app (inspectors only). */
    public function account()
    {
        return $this->hasOne(User::class);
    }

    public function scopeActive($q)
    {
        return $q->where('active', true);
    }
}
