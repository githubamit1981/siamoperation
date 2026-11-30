<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    use HasFactory, RecordsActivity;

    protected $table = 'settings';

    protected $fillable = [
        'key',
        'value',
        'group',
    ];

    /** The audit row is labelled with the setting's key, e.g. security.idle_timeout_minutes. */
    public function auditDescription(): ?string
    {
        return $this->key;
    }

    /** Reads a setting. Booleans and numbers stored as text come back with the type of `$default`. */
    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::rememberForever('settings.all', fn () => static::query()->pluck('value', 'key')->all());

        if (! array_key_exists($key, $all) || $all[$key] === null) {
            return $default;
        }

        $value = $all[$key];

        return match (true) {
            is_bool($default) => in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true),
            is_int($default) => (int) $value,
            is_float($default) => (float) $value,
            default => $value,
        };
    }

    public static function put(string $key, mixed $value, ?string $group = null): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value] + ($group ? ['group' => $group] : [])
        );

        Cache::forget('settings.all');
    }

    protected static function booted(): void
    {
        // Any change made through the model, including from the database seeders, refreshes the cache.
        static::saved(fn () => Cache::forget('settings.all'));
        static::deleted(fn () => Cache::forget('settings.all'));
    }
}
