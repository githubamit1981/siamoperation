<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Cargo extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'cargoes';

    protected $fillable = [
        'name',
        'hsn_sac_code_id',
        'default_packing_type',
        'is_hazardous',
        'imdg_class',
        'iata_dgr_class',
        'is_dual_use',
        'policy',
        'policy_note',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_hazardous' => 'boolean',
            'is_dual_use' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function hsnSacCode(): BelongsTo
    {
        return $this->belongsTo(HsnSacCode::class);
    }
}
