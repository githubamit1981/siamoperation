<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Quotation extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    public const STATUSES = [
        'draft' => 'Draft',
        'sent' => 'Sent',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'expired' => 'Expired',
        'converted' => 'Converted to Job',
    ];

    protected $fillable = [
        'quotation_no', 'version', 'parent_quotation_id', 'billing_entity_id', 'financial_year_id',
        'quotation_date', 'valid_until', 'direction', 'customer_id', 'vendor_id', 'trade_lane_id',
        'operation_type', 'shipment_type', 'cargo_id', 'vehicle_type_id',
        'loading_point', 'delivery_point', 'currency_id', 'exchange_rate',
        'subtotal', 'tax_total', 'grand_total', 'status', 'terms', 'remarks',
        'sent_at', 'viewed_at', 'decided_at', 'rejection_reason', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quotation_date' => 'date',
            'valid_until' => 'date',
            'sent_at' => 'datetime',
            'viewed_at' => 'datetime',
            'decided_at' => 'datetime',
            'subtotal' => 'decimal:4',
            'tax_total' => 'decimal:4',
            'grand_total' => 'decimal:4',
            'exchange_rate' => 'decimal:6',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tradeLane(): BelongsTo
    {
        return $this->belongsTo(TradeLane::class);
    }

    /** The one kind of truck when every priced line agrees; the lines themselves carry each kind (see vehicleSummary). */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    /**
     * The trucks this quotation prices, e.g. "32 ft MXL × 3, 20 ft × 2": each kind named on a line, counted from its
     * per-vehicle lines (a kind priced only by the tonne or lump sum is named without a count).
     */
    public function vehicleSummary(): ?string
    {
        $this->loadMissing('lines.vehicleType');

        $summary = $this->lines->filter(fn ($line) => $line->vehicleType)->groupBy('vehicle_type_id')
            ->map(function ($lines) {
                // Several per-vehicle lines for one kind (freight, loading...) price the same trucks: the largest count is the number of trucks.
                $count = (float) $lines->where('basis', 'per_vehicle')->max('quantity');

                return $lines->first()->vehicleType->name . ($count > 0 ? ' × ' . rtrim(rtrim(number_format($count, 2), '0'), '.') : '');
            })
            ->implode(', ');

        return $summary !== '' ? $summary : $this->vehicleType?->name;
    }

    /** Trucks quoted per vehicle: the starting number of vehicles when the quotation becomes a job. */
    public function quotedVehicleCount(): int
    {
        $this->loadMissing('lines');

        $perVehicle = $this->lines->where('basis', 'per_vehicle');
        $typed = $perVehicle->whereNotNull('vehicle_type_id');

        // With kinds named, each kind's trucks are counted once (other per-vehicle lines, e.g. clearance, cover the same
        // trucks); with none named, the largest per-vehicle count is the number of trucks.
        return $typed->isNotEmpty()
            ? (int) $typed->groupBy('vehicle_type_id')->sum(fn ($lines) => (float) $lines->max('quantity'))
            : (int) $perVehicle->max('quantity');
    }

    public function cargo(): BelongsTo
    {
        return $this->belongsTo(Cargo::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function billingEntity(): BelongsTo
    {
        return $this->belongsTo(BillingEntity::class);
    }

    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'parent_quotation_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class)->orderBy('sort_order');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(QuotationStatusHistory::class)->latest();
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null
            && $this->valid_until->isPast()
            && ! in_array($this->status, ['approved', 'converted'], true);
    }

    public function canConvertToJob(): bool
    {
        return $this->status === 'approved' && $this->direction === 'sale';
    }

    /** The job fields this quotation settles. A job booked against it takes these as they are; they are not edited on the job form. */
    public function jobFields(): array
    {
        return array_filter([
            'billing_entity_id' => $this->billing_entity_id,
            'customer_id' => $this->customer_id,
            'shipment_type' => $this->shipment_type,
            'operation_type' => $this->operation_type,
            'trade_lane_id' => $this->trade_lane_id,
            'cargo_id' => $this->cargo_id,
            'currency_id' => $this->currency_id,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
