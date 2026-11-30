<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VendorPayment extends Model
{
    use RecordsActivity, HasFactory;

    protected $table = 'vendor_payments';

    protected $fillable = [
        'payment_no',
        'vendor_id',
        'lr_register_id',
        'lr_part',
        'payment_date',
        'amount',
        'currency_id',
        'mode',
        'reference_no',
        'is_advance',
        'remarks',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'decimal:4',
            'is_advance' => 'boolean',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** The LR whose transporter advance or trip balance this pays (lr_part: advance or balance), when paid from the payments list. */
    public function lrRegister(): BelongsTo
    {
        return $this->belongsTo(LrRegister::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
    public function allocations(): HasMany
    {
        return $this->hasMany(VendorPaymentAllocation::class);
    }

    /** Paid but not yet applied to a bill - an advance sitting with the vendor. */
    public function unallocatedAmount(): float
    {
        return round((float) $this->amount - (float) $this->allocations()->sum('amount'), 4);
    }
}
