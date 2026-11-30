<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class HsnSacCode extends Model
{
    use RecordsActivity, HasFactory, SoftDeletes;

    protected $table = 'hsn_sac_codes';

    protected $fillable = [
        'code',
        'type',
        'description',
        'cgst_percent',
        'sgst_percent',
        'igst_percent',
        'rcm_percent',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cgst_percent' => 'decimal:3',
            'sgst_percent' => 'decimal:3',
            'igst_percent' => 'decimal:3',
            'rcm_percent' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }
}
