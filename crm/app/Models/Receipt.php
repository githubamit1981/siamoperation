<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Receipt extends Model
{
    use RecordsActivity, HasFactory;

    protected $table = 'receipts';

    protected $fillable = [
        'receipt_no',
        'customer_id',
        'job_id',
        'billing_entity_id',
        'receipt_date',
        'amount',
        'currency_id',
        'exchange_rate',
        'mode',
        'reference_no',
        'remarks',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'receipt_date' => 'date',
            'amount' => 'decimal:4',
            'exchange_rate' => 'decimal:6',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** The job an advance was taken for; applied to that job's invoice when it is issued. */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function billingEntity(): BelongsTo
    {
        return $this->belongsTo(BillingEntity::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
    public function allocations(): HasMany
    {
        return $this->hasMany(ReceiptAllocation::class);
    }

    /** Money received but not yet applied to an invoice. */
    public function unallocatedAmount(): float
    {
        return round((float) $this->amount - (float) $this->allocations()->sum('amount'), 4);
    }
}
