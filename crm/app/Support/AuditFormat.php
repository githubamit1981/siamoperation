<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Support\Str;

/** Turns an audit row's raw before/after arrays into lines a person can read. */
class AuditFormat
{
    /** Columns that say nothing a reader needs. */
    private const HIDDEN = ['id', 'updated_at', 'created_at', 'deleted_at', 'remember_token'];

    /**
     * @return array<int, array{label: string, old: ?string, new: ?string}>
     */
    public static function changes(ActivityLog $entry): array
    {
        $new = (array) ($entry->new_values ?? []);
        $old = (array) ($entry->old_values ?? []);
        $lines = [];

        foreach ($new as $field => $value) {
            if (in_array($field, self::HIDDEN, true)) {
                continue;
            }

            // A brand-new record has no "before"; a filled field is shown as its value alone.
            if ($entry->event === 'created' && ($value === null || $value === '')) {
                continue;
            }

            $lines[] = [
                'label' => self::label($field),
                'old' => array_key_exists($field, $old) ? self::value($old[$field]) : null,
                'new' => self::value($value),
            ];
        }

        return $lines;
    }

    public static function label(string $field): string
    {
        $field = preg_replace('/_id$/', '', $field);
        $field = preg_replace('/_(at|on)$/', ' date', $field);

        return Str::of($field)->replace('_', ' ')->trim()->ucfirst()->toString();
    }

    public static function value(mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '—',
            is_bool($value) => $value ? 'Yes' : 'No',
            is_array($value) => Str::limit(json_encode($value), 60),
            default => Str::limit((string) $value, 60),
        };
    }
}
