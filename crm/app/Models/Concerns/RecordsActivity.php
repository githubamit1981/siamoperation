<?php

namespace App\Models\Concerns;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes an immutable before/after trail for every create, update and delete
 * on the model (scope F-AUTH-05).
 *
 * Models opt in by using the trait. A model may narrow what is recorded with
 * `$auditExclude` (noisy or sensitive columns) and give each row a readable
 * label through `auditDescription()`.
 */
trait RecordsActivity
{
    public static function bootRecordsActivity(): void
    {
        static::created(fn (Model $model) => $model->recordActivity('created'));
        static::updated(fn (Model $model) => $model->recordActivity('updated'));
        static::deleted(fn (Model $model) => $model->recordActivity(
            method_exists($model, 'isForceDeleting') && $model->isForceDeleting() ? 'force_deleted' : 'deleted'
        ));

        if (method_exists(static::class, 'restored')) {
            static::restored(fn (Model $model) => $model->recordActivity('restored'));
        }
    }

    public function recordActivity(string $event): void
    {
        $excluded = array_merge(
            ['password', 'remember_token', 'updated_at', 'created_at'],
            property_exists($this, 'auditExclude') ? $this->auditExclude : []
        );

        $new = match ($event) {
            'created' => $this->getAttributes(),
            'updated' => $this->getChanges(),
            default => [],
        };

        $new = array_diff_key($new, array_flip($excluded));

        // An update that touched nothing but timestamps is not worth a row.
        if ($event === 'updated' && $new === []) {
            return;
        }

        $old = [];

        if (in_array($event, ['updated', 'deleted', 'force_deleted'], true)) {
            $original = $this->getOriginal();
            $keys = $event === 'updated' ? array_keys($new) : array_keys(array_diff_key($original, array_flip($excluded)));
            $old = array_intersect_key($original, array_flip($keys));
        }

        ActivityLog::create([
            'user_id' => Auth::id(),
            'event' => $event,
            'auditable_type' => static::class,
            'auditable_id' => $this->getKey(),
            'description' => $this->auditDescription(),
            'old_values' => $this->castForLog($old),
            'new_values' => $this->castForLog($new),
            'ip_address' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 500) ?: null,
        ]);
    }

    /** A human label for the row, shown in the audit list. */
    public function auditDescription(): ?string
    {
        foreach (['job_no', 'invoice_no', 'quotation_no', 'receipt_no', 'vehicle_no', 'name', 'code'] as $field) {
            if (! empty($this->{$field})) {
                return (string) $this->{$field};
            }
        }

        return null;
    }

    /** Dates and objects are flattened so the JSON column stays readable. */
    protected function castForLog(array $values): array
    {
        return array_map(function ($value) {
            if ($value instanceof \DateTimeInterface) {
                return $value->format('Y-m-d H:i:s');
            }

            return is_scalar($value) || $value === null ? $value : json_encode($value);
        }, $values);
    }
}
