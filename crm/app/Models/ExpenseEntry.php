<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpenseEntry extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = [
        'job_id', 'job_vehicle_id', 'lr_register_id', 'lr_charge', 'charge_head_id', 'vendor_id', 'vendor_bill_id',
        'narration_id', 'narration_text', 'basis', 'quantity', 'rate', 'currency_id',
        'exchange_rate', 'basic_amount', 'cgst_percent', 'cgst_amount', 'sgst_percent',
        'sgst_amount', 'igst_percent', 'igst_amount', 'round_off', 'is_rcm', 'rcm_percent',
        'total_amount', 'total_amount_inr', 'is_provisional', 'status',
        'created_by', 'approved_by', 'approved_at', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'rate' => 'decimal:4',
            'basic_amount' => 'decimal:4',
            'cgst_amount' => 'decimal:4',
            'sgst_amount' => 'decimal:4',
            'igst_amount' => 'decimal:4',
            'round_off' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'total_amount_inr' => 'decimal:4',
            'exchange_rate' => 'decimal:6',
            'is_rcm' => 'boolean',
            'is_provisional' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    /** The LR whose trip freight this expense carries (road jobs; set from the job's Cost and Sell tab). */
    public function lrRegister(): BelongsTo
    {
        return $this->belongsTo(LrRegister::class);
    }

    public function jobVehicle(): BelongsTo
    {
        return $this->belongsTo(JobVehicle::class);
    }

    public function chargeHead(): BelongsTo
    {
        return $this->belongsTo(ChargeHead::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function vendorBill(): BelongsTo
    {
        return $this->belongsTo(VendorBill::class);
    }

    public function narration(): BelongsTo
    {
        return $this->belongsTo(Narration::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Scans of the bill or receipt behind this expense. */
    public function attachments(): HasMany
    {
        return $this->hasMany(ExpenseAttachment::class);
    }

    public function auditDescription(): ?string
    {
        return $this->narration_text ?? $this->chargeHead?->name;
    }

    /**
     * Recomputes basic, tax and totals from quantity, rate and tax percentages. A rupee total is rounded to the rupee (.50 up),
     * the difference kept as round-off, so basic + tax + round-off is the total. A foreign-currency total is not rounded.
     */
    public function recalculate(): void
    {
        $basic = round((float) $this->quantity * (float) $this->rate, 4);
        $cgst = round($basic * (float) $this->cgst_percent / 100, 4);
        $sgst = round($basic * (float) $this->sgst_percent / 100, 4);
        $igst = round($basic * (float) $this->igst_percent / 100, 4);
        $exact = round($basic + $cgst + $sgst + $igst, 4);
        $total = $this->inRupees() ? round($exact, 0, PHP_ROUND_HALF_UP) : $exact;

        $this->basic_amount = $basic;
        $this->cgst_amount = $cgst;
        $this->sgst_amount = $sgst;
        $this->igst_amount = $igst;
        $this->round_off = round($total - $exact, 4);
        $this->total_amount = $total;
        $this->total_amount_inr = round((float) $this->total_amount * (float) $this->exchange_rate, 4);
    }

    /** Whether the amounts are in rupees: no currency, or INR. */
    public function inRupees(): bool
    {
        if (! $this->currency_id) {
            return true;
        }

        return ($this->relationLoaded('currency') && $this->currency?->id === $this->currency_id ? $this->currency : Currency::find($this->currency_id))?->code === 'INR';
    }
}
