<?php

namespace App\Models;

use App\Services\DocumentNumber;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Inspection extends Model
{
    protected $fillable = [
        'establishment_id', 'permit_id', 'inspector_id', 'inspected_on', 'personnel_count', 'certificate_count', 'permit_count', 'created_by',
        'expires_on', 'violations', 'measurement', 'sanitary_aides', 'demerit_total', 'rating', 'standard',
        'status', 'scheduled_for', 'latitude', 'longitude', 'received_by', 'owner_signature_path', 'submitted_at', 'submitted_via',
    ];

    public const PENDING = 'pending';
    public const COMPLETED = 'completed';

    protected $appends = ['owner_signature_url'];

    protected static function booted(): void
    {
        // IS-YYYY-000000, the permit it belongs to, the number of permits released and who made it.
        static::creating(function (Inspection $i) {
            $a = $i->getAttributes();
            $year = Carbon::parse($a['inspected_on'] ?? $a['scheduled_for'] ?? now())->year;

            if (empty($a['inspection_no'])) {
                $i->setAttribute('inspection_no', DocumentNumber::inspection($year));
            }
            if (! empty($a['establishment_id'])) {
                $permits = Permit::where('establishment_id', $a['establishment_id']);
                if (empty($a['permit_id'])) {
                    $i->setAttribute('permit_id', (clone $permits)->whereYear('issued_at', $year)->value('id') ?? (clone $permits)->orderByDesc('issued_at')->value('id'));
                }
                if (! isset($a['permit_count'])) {
                    $i->setAttribute('permit_count', (clone $permits)->count());
                }
            }
            if (empty($a['created_by'])) {
                $i->setAttribute('created_by', request()->user()?->entity_no);
            }
        });
    }

    public function permit()
    {
        return $this->belongsTo(Permit::class);
    }

    protected $hidden = ['owner_signature_path'];

    public function getOwnerSignatureUrlAttribute(): ?string
    {
        return $this->owner_signature_path ? url('storage/'.ltrim($this->owner_signature_path, '/')) : null;
    }

    protected function casts(): array
    {
        return [
            'inspected_on' => 'date:Y-m-d', 'expires_on' => 'date:Y-m-d', 'scheduled_for' => 'date:Y-m-d',
            'submitted_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float',
        ];
    }

    public function scopeCompleted($q)
    {
        return $q->where('status', self::COMPLETED);
    }

    public function scopePending($q)
    {
        return $q->where('status', self::PENDING);
    }

    public function photos()
    {
        return $this->hasMany(InspectionPhoto::class);
    }

    public function establishment()
    {
        return $this->belongsTo(Establishment::class);
    }

    public function inspector()
    {
        return $this->belongsTo(Personnel::class, 'inspector_id');
    }

    /** Writes the aides' entity numbers into sanitary_aides (comma separated, max 60 characters). */
    public function syncAideNumbers(): void
    {
        $nos = $this->aides()->whereNotNull('personnel.entity_no')->orderBy('personnel.id')->pluck('personnel.entity_no')->all();
        $this->forceFill(['sanitary_aides' => $nos ? mb_substr(implode(',', $nos), 0, 60) : null])->saveQuietly();
    }

    public function aides()
    {
        return $this->belongsToMany(Personnel::class, 'inspection_aides', 'inspection_id', 'personnel_id');
    }

    public function items()
    {
        return $this->hasMany(InspectionItem::class)->orderBy('item_no');
    }

    public function sanitaryOrders()
    {
        return $this->hasMany(SanitaryOrder::class);
    }
}
