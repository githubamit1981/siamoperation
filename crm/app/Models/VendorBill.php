<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class VendorBill extends Model
{
    use RecordsActivity, HasFactory, SoftDeletes;

    protected $table = 'vendor_bills';

    protected $fillable = [
        'vendor_id',
        'job_id',
        'bill_no',
        'bill_date',
        'due_date',
        'basic_amount',
        'cgst_amount',
        'sgst_amount',
        'igst_amount',
        'round_off',
        'from_cost_plan',
        'tds_amount',
        'tds_percent',
        'debit_note_amount',
        'total_amount',
        'payable_amount',
        'paid_amount',
        'currency_id',
        'exchange_rate',
        'attachment_path',
        'status',
        'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'bill_date' => 'date',
            'due_date' => 'date',
            'basic_amount' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'payable_amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
            'round_off' => 'decimal:4',
            'tds_amount' => 'decimal:4',
            'tds_percent' => 'decimal:3',
            'from_cost_plan' => 'boolean',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
    public function allocations(): HasMany
    {
        return $this->hasMany(VendorPaymentAllocation::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ExpenseEntry::class);
    }

    public function balanceDue(): float
    {
        return round((float) $this->payable_amount - (float) $this->paid_amount, 4);
    }

    public function isOverdue(): bool
    {
        return $this->due_date !== null
            && $this->due_date->isPast()
            && $this->balanceDue() > 0;
    }
}
