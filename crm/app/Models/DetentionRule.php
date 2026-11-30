<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DetentionRule extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    public const SIDE_PAYABLE = 'payable';    // what the company owes the transporter
    public const SIDE_BILLABLE = 'billable';  // what the company recovers from the customer

    protected $fillable = [
        'name', 'side', 'customer_id', 'vendor_id', 'vehicle_type_id', 'trade_lane_id',
        'free_days', 'slab1_days', 'slab1_rate_per_day', 'slab2_rate_per_day',
        'currency_id', 'effective_from', 'effective_to', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'free_days' => 'integer',
            'slab1_days' => 'integer',
            'slab1_rate_per_day' => 'decimal:4',
            'slab2_rate_per_day' => 'decimal:4',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    public function tradeLane(): BelongsTo
    {
        return $this->belongsTo(TradeLane::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function sideLabel(): string
    {
        return $this->side === self::SIDE_PAYABLE ? 'Payable to transporter' : 'Billable to customer';
    }
}
