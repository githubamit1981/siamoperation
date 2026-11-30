<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A carrier's rate for a lane and period: what the company pays (buy) and what it charges the customer (sell) per unit of the basis. */
class FreightRate extends Model
{
    use RecordsActivity, SoftDeletes;

    public const BASES = [
        'per_20ft' => 'Per 20 ft container', 'per_40ft' => 'Per 40 ft container', 'per_container' => 'Per container',
        'per_kg' => 'Per kg', 'per_cbm' => 'Per cbm', 'per_wagon' => 'Per wagon', 'per_shipment' => 'Per shipment',
    ];

    public const MODES = ['sea' => 'By sea', 'air' => 'By air', 'rail' => 'By rail'];

    protected $fillable = [
        'operation_type', 'vendor_id', 'trade_lane_id', 'origin_port_id', 'destination_port_id', 'basis', 'currency_id', 'buy_rate', 'sell_rate',
        'surcharge_buy', 'surcharge_sell', 'surcharge_note', 'min_charge', 'transit_days', 'valid_from', 'valid_to', 'is_active', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'buy_rate' => 'decimal:4', 'sell_rate' => 'decimal:4', 'surcharge_buy' => 'decimal:4', 'surcharge_sell' => 'decimal:4', 'min_charge' => 'decimal:4',
            'valid_from' => 'date', 'valid_to' => 'date', 'is_active' => 'boolean', 'transit_days' => 'integer',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function tradeLane(): BelongsTo
    {
        return $this->belongsTo(TradeLane::class);
    }

    public function originPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'origin_port_id');
    }

    public function destinationPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'destination_port_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function auditDescription(): ?string
    {
        return $this->vendor?->name . ' ' . $this->operation_type . ' ' . $this->buy_rate . '/' . $this->sell_rate;
    }

    /** Cards that are switched on and whose dates include the given day. */
    public function scopeValidOn($query, ?string $date = null)
    {
        $date ??= now()->toDateString();

        return $query->where('is_active', true)->whereDate('valid_from', '<=', $date)->where(fn ($q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $date));
    }

    /** What the customer pays per unit, surcharges included. */
    public function sellPerUnit(): float
    {
        return (float) $this->sell_rate + (float) $this->surcharge_sell;
    }

    public function buyPerUnit(): float
    {
        return (float) $this->buy_rate + (float) $this->surcharge_buy;
    }

    /** Sell less buy per unit, in the card's currency. */
    public function marginPerUnit(): float
    {
        return round($this->sellPerUnit() - $this->buyPerUnit(), 4);
    }

    public function marginPercent(): ?float
    {
        return $this->sellPerUnit() > 0 ? round($this->marginPerUnit() / $this->sellPerUnit() * 100, 1) : null;
    }

    /** For the Master data list: "USD 220 (18.3%)". */
    public function getMarginLabelAttribute(): string
    {
        $percent = $this->marginPercent();

        return ($this->currency?->code ?? '') . ' ' . number_format($this->marginPerUnit(), 2) . ($percent !== null ? " ({$percent}%)" : '');
    }

    public function getBasisLabelAttribute(): string
    {
        return self::BASES[$this->basis] ?? $this->basis;
    }
}
