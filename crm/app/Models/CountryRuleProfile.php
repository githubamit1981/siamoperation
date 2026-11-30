<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CountryRuleProfile extends Model
{
    use HasFactory;

    protected $table = 'country_rule_profiles';

    protected $fillable = [
        'country_id',
        'requires_certificate_of_origin',
        'requires_fumigation',
        'requires_phyto',
        'requires_preshipment_inspection',
        'requires_import_licence',
        'permitted_incoterms',
        'packaging_rules',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'requires_certificate_of_origin' => 'boolean',
            'requires_fumigation' => 'boolean',
            'requires_phyto' => 'boolean',
            'requires_preshipment_inspection' => 'boolean',
            'requires_import_licence' => 'boolean',
            'permitted_incoterms' => 'array',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
