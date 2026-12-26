<?php

namespace App\Observers;

use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;

/** Logs every record that is created, changed or deleted, with who did it. Registered for the models in AppServiceProvider. */
class AuditObserver
{
    /** Never written to the log: secrets, big files, and timestamps. */
    private const SKIP = ['password', 'remember_token', 'photo', 'created_at', 'updated_at'];

    public function created(Model $model): void
    {
        $this->log('created', $model, $this->values($model->getAttributes()));
    }

    public function updated(Model $model): void
    {
        $changes = [];
        foreach ($model->getChanges() as $field => $to) {
            if (in_array($field, self::SKIP, true)) {
                continue;
            }
            $changes[$field] = ['from' => $model->getOriginal($field), 'to' => $to];
        }
        if (array_key_exists('password', $model->getChanges())) {
            $changes['password'] = ['from' => null, 'to' => '(changed)'];
        }
        if (! $changes) {
            return;
        }
        // the nightly status refresh changes only the stored status and has no person behind it: not worth a line each
        if (! request()->user() && array_keys($changes) === ['status']) {
            return;
        }

        $this->log('updated', $model, $changes);
    }

    public function deleted(Model $model): void
    {
        $this->log('deleted', $model, $this->values($model->getAttributes()));
    }

    private function log(string $action, Model $model, array $changes): void
    {
        $type = Audit::typeOf($model);
        $verb = ['created' => 'Created', 'updated' => 'Changed', 'deleted' => 'Deleted'][$action];
        Audit::event($action, $model, "{$verb} ".strtolower(Audit::TYPES[$type] ?? 'record').' '.Audit::nameOf($model), $changes);
    }

    /** The record's own values without the skipped fields; very long values are cut. */
    private function values(array $attributes): array
    {
        $out = [];
        foreach ($attributes as $field => $value) {
            if (! in_array($field, self::SKIP, true)) {
                $out[$field] = is_string($value) && mb_strlen($value) > 500 ? mb_substr($value, 0, 500).'…' : $value;
            }
        }

        return $out;
    }
}
