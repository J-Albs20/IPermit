<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/** Writes the audit log. Writing it must never break the request it belongs to, so every failure is only reported. */
class Audit
{
    /** record type => [label, how the record is named]. */
    public const TYPES = [
        'permit' => 'Sanitary permit',
        'health_card' => 'Health certificate',
        'inspection' => 'Inspection',
        'sanitary_order' => 'Sanitary order',
        'establishment' => 'Establishment',
        'personnel' => 'Personnel',
        'account' => 'Account',
        'document_format' => 'Document format',
    ];

    /** A named event about a record (a sign-in, a password change). */
    public static function event(string $action, ?Model $subject, string $summary, ?array $changes = null, ?User $actor = null): void
    {
        $actor ??= request()->user();
        static::record([
            'user_id' => $actor?->id,
            'actor' => $actor?->name ?? 'System',
            'actor_entity_no' => $actor?->entity_no,
            'action' => $action,
            'subject_type' => $subject ? static::typeOf($subject) : null,
            'subject_id' => $subject ? (string) $subject->getKey() : null,
            'summary' => $summary,
            'changes' => $changes,
        ]);
    }

    public static function record(array $attributes): void
    {
        try {
            $attributes['summary'] = mb_substr($attributes['summary'], 0, 300);
            $attributes['ip'] ??= app()->runningInConsole() ? null : request()->ip();
            AuditLog::create($attributes);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function typeOf(Model $m): ?string
    {
        return match (get_class($m)) {
            \App\Models\Permit::class => 'permit',
            \App\Models\HealthCard::class => 'health_card',
            \App\Models\Inspection::class => 'inspection',
            \App\Models\SanitaryOrder::class => 'sanitary_order',
            \App\Models\Establishment::class => 'establishment',
            \App\Models\Personnel::class => 'personnel',
            \App\Models\User::class => 'account',
            \App\Models\DocumentFormat::class => 'document_format',
            default => null,
        };
    }

    /** How a record is named in the log: its number and its name. */
    public static function nameOf(Model $m): string
    {
        $raw = $m->getAttributes();
        $key = (string) $m->getKey();

        return match (static::typeOf($m)) {
            'health_card' => trim($key.' '.($raw['full_name'] ?? '')),
            'sanitary_order' => 'No. '.$key.(isset($raw['sequence']) ? ' (order '.$raw['sequence'].')' : ''),
            'establishment' => $raw['business_name'] ?? $key,
            'personnel' => $raw['full_name'] ?? $key,
            'account' => $raw['email'] ?? $key,
            default => $key,
        };
    }
}
