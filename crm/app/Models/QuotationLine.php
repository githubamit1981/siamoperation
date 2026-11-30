<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationLine extends Model
{
    use RecordsActivity, HasFactory;

    protected $table = 'quotation_lines';

    protected $fillable = [
        'quotation_id',
        'charge_head_id',
        'vehicle_type_id',
        'description',
        'basis',
        'quantity',
        'rate',
        'currency_id',
        'exchange_rate',
        'amount',
        'amount_inr',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'rate' => 'decimal:4',
            'amount' => 'decimal:4',
            'amount_inr' => 'decimal:4',
            'exchange_rate' => 'decimal:6',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function chargeHead(): BelongsTo
    {
        return $this->belongsTo(ChargeHead::class);
    }

    /** The kind of truck this line prices (a quotation may quote several kinds, each at its own rate). */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
