<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer telling us they have paid: amount, date, UTR / cheque number and the transfer proof, usually against one
 * invoice. It changes nothing in the accounts by itself: Finance confirms it by recording the receipt, or rejects it with
 * a reason the customer sees.
 */
class PaymentAdvice extends Model
{
    use RecordsActivity;

    /** "Advice" is uncountable to Laravel's pluraliser, so the table is named here. */
    protected $table = 'payment_advices';

    public const STATUSES = ['submitted' => 'Sent for checking', 'confirmed' => 'Confirmed', 'rejected' => 'Not matched'];

    public const MODES = ['NEFT', 'RTGS', 'IMPS', 'UPI', 'Cheque', 'Other'];

    public const MIMES = 'pdf,jpg,jpeg,png';

    public const MAX_KB = 5120;

    protected $fillable = [
        'customer_id', 'invoice_id', 'amount', 'paid_on', 'reference_no', 'mode', 'note', 'file_path', 'original_name',
        'status', 'rejection_reason', 'receipt_id', 'submitted_by', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date', 'reviewed_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function auditDescription(): ?string
    {
        return $this->reference_no;
    }
}
