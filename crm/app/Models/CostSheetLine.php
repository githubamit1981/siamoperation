<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CostSheetLine extends Model
{
    use RecordsActivity, HasFactory;

    protected $table = 'cost_sheet_lines';

    protected $fillable = [
        'cost_sheet_id',
        'charge_head_id',
        'description',
        'basis',
        'quantity',
        'currency_id',
        'exchange_rate',
        'payment_terms',
        'sale_rate',
        'sale_amount',
        'sale_amount_inr',
        'cost_rate',
        'cost_amount',
        'cost_amount_inr',
        'is_manual',
        'sort_order',
        'line_key',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'sale_rate' => 'decimal:4',
            'sale_amount' => 'decimal:4',
            'sale_amount_inr' => 'decimal:4',
            'cost_rate' => 'decimal:4',
            'cost_amount' => 'decimal:4',
            'cost_amount_inr' => 'decimal:4',
            'exchange_rate' => 'decimal:6',
            'is_manual' => 'boolean',
        ];
    }

    public function costSheet(): BelongsTo
    {
        return $this->belongsTo(CostSheet::class);
    }

    public function chargeHead(): BelongsTo
    {
        return $this->belongsTo(ChargeHead::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
