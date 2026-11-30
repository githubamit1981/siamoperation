<?php

namespace App\Models;

use App\Models\Concerns\TracksSanctionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Country extends Model
{
    use HasFactory, SoftDeletes, TracksSanctionStatus;

    protected $fillable = [
        'iso2', 'iso3', 'name', 'official_name', 'region', 'subregion', 'dial_code',
        'default_currency_id', 'sanction_status', 'sanction_note',
        'sanction_effective_from', 'sanction_set_by', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sanction_effective_from' => 'date',
        ];
    }

    public function defaultCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'default_currency_id');
    }

    public function states(): HasMany
    {
        return $this->hasMany(CountryState::class);
    }

    public function ports(): HasMany
    {
        return $this->hasMany(Port::class);
    }

    public function ruleProfile(): HasOne
    {
        return $this->hasOne(CountryRuleProfile::class);
    }
}
