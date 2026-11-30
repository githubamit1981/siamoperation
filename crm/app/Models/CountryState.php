<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CountryState extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'country_states';

    protected $fillable = [
        'country_id',
        'code',
        'name',
        'gst_state_code',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /**
     * Resolves a typed state name (from a "geo-state" form field, or an imported sheet) to a state id for
     * that country - matched case-insensitively against an existing one, or a new state is added so the
     * name is never rejected just for being new. Returns null for a blank name or a missing country, so
     * this never blocks saving the record it belongs to.
     *
     * `$geoCode` is GeoNames' own admin-1 code for that state (sent by the browser once the state was
     * picked from its own suggestion list). It is cached onto `code` - unused elsewhere in the app - so the
     * next person to open this state does not need a live GeoNames match just to scope its city list.
     */
    public static function resolveByName(?string $name, mixed $countryId, ?string $geoCode = null): ?int
    {
        $name = trim((string) $name);

        if ($name === '' || ! $countryId) {
            return null;
        }

        $state = static::where('country_id', $countryId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($state) {
            if (filled($geoCode) && blank($state->code)) {
                $state->update(['code' => $geoCode]);
            }

            return $state->id;
        }

        return static::create([
            'country_id' => $countryId, 'name' => $name, 'code' => $geoCode, 'is_active' => true,
        ])->id;
    }
}
