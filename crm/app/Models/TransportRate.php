<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TransportRate extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'transport_rates';

    protected $fillable = [
        'vendor_id',
        'vehicle_type_id',
        'loading_point',
        'delivery_point',
        'trade_lane_id',
        'transport_cost',
        'detention_free_days',
        'detention_slab1_rate',
        'detention_slab2_rate',
        'currency_id',
        'effective_from',
        'effective_to',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'transport_cost' => 'decimal:4',
            'detention_slab1_rate' => 'decimal:4',
            'detention_slab2_rate' => 'decimal:4',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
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
}
