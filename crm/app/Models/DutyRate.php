<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** The customs duty rates for one HS code, valid for a period. */
class DutyRate extends Model
{
    use RecordsActivity, SoftDeletes;

    protected $fillable = ['hsn_sac_code_id', 'bcd_percent', 'sws_percent', 'cess_percent', 'igst_percent', 'effective_from', 'effective_to', 'notes', 'is_active'];

    protected function casts(): array
    {
        return [
            'bcd_percent' => 'decimal:3', 'sws_percent' => 'decimal:3', 'cess_percent' => 'decimal:3', 'igst_percent' => 'decimal:3',
            'effective_from' => 'date', 'effective_to' => 'date', 'is_active' => 'boolean',
        ];
    }

    public function hsnSacCode(): BelongsTo
    {
        return $this->belongsTo(HsnSacCode::class);
    }
}
