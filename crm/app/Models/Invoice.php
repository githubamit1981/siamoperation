<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Invoice extends Model
{
    use HasFactory, RecordsActivity;

    protected $fillable = [
        'invoice_no', 'billing_entity_id', 'financial_year_id', 'job_id', 'customer_id',
        'type', 'against_invoice_id', 'invoice_date', 'due_date', 'currency_id', 'exchange_rate',
        'tax_regime', 'place_of_supply', 'is_export', 'is_lut', 'lut_no', 'is_zero_rated', 'is_reverse_charge', 'irn', 'irn_ack_no', 'irn_ack_on',
        'basic_total', 'cgst_total', 'sgst_total', 'igst_total', 'tds_total', 'round_off',
        'grand_total', 'grand_total_inr', 'paid_amount', 'status',
        'issued_at', 'issued_by', 'cancellation_reason', 'emailed_at', 'remarks',
        // A customer's dispute, raised on the portal and resolved by Finance.
        'dispute_status', 'dispute_reason', 'disputed_at', 'disputed_by', 'dispute_resolution', 'dispute_resolved_at', 'dispute_resolved_by',
        // The bill type and its GST choices: the GTA option, or the exemption the user confirmed.
        'invoice_category_id', 'gta_option', 'exemption_text', 'exemption_confirmed_by', 'consignee_id', 'signed_qr',
        // The header details printed on the bill.
        'ref_no', 'ref_date', 'buyer_order_no', 'buyer_order_date', 'dispatch_doc_no', 'dispatched_through', 'bl_lr_no',
        'payment_terms', 'other_references', 'destination', 'vehicle_no', 'terms_of_delivery', 'delivery_note', 'delivery_note_date',
    ];

    /** The header details printed on the bill, with their labels, in the order the bill shows them. */
    public const HEADER_FIELDS = [
        'ref_no' => 'Reference No.', 'ref_date' => 'Reference date', 'buyer_order_no' => "Buyer's Order No.", 'buyer_order_date' => "Buyer's Order date",
        'dispatch_doc_no' => 'Dispatch Doc No.', 'dispatched_through' => 'Dispatched through', 'bl_lr_no' => 'Bill of Lading / LR-RR No.',
        'payment_terms' => 'Mode / Terms of Payment', 'other_references' => 'Other References', 'destination' => 'Destination',
        'vehicle_no' => 'Motor Vehicle No.', 'terms_of_delivery' => 'Terms of Delivery', 'delivery_note' => 'Delivery Note', 'delivery_note_date' => 'Delivery Note date',
    ];

    public const DISPUTE_STATUSES = ['open' => 'Disputed', 'accepted' => 'Dispute accepted', 'rejected' => 'Dispute rejected'];

    /** True while a customer's dispute is waiting for Finance; reminders hold off. */
    public function isDisputed(): bool
    {
        return $this->dispute_status === 'open';
    }

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'issued_at' => 'datetime',
            'disputed_at' => 'datetime',
            'dispute_resolved_at' => 'datetime',
            'irn_ack_on' => 'date',
            'ref_date' => 'date',
            'buyer_order_date' => 'date',
            'delivery_note_date' => 'date',
            'emailed_at' => 'datetime',
            'exchange_rate' => 'decimal:6',
            'basic_total' => 'decimal:4',
            'cgst_total' => 'decimal:4',
            'sgst_total' => 'decimal:4',
            'igst_total' => 'decimal:4',
            'tds_total' => 'decimal:4',
            'grand_total' => 'decimal:4',
            'grand_total_inr' => 'decimal:4',
            'paid_amount' => 'decimal:4',
            'is_export' => 'boolean',
            'is_lut' => 'boolean',
            'is_zero_rated' => 'boolean',
            'is_reverse_charge' => 'boolean',
        ];
    }

    public function billingEntity(): BelongsTo
    {
        return $this->belongsTo(BillingEntity::class);
    }

    /** The bill type (Service, Transport ...); null on invoices made before bill types existed. */
    public function category(): BelongsTo
    {
        return $this->belongsTo(InvoiceCategory::class, 'invoice_category_id');
    }

    /** Bills that are supplies under GST: everything but a reimbursement bill (money recovered at cost, outside GST). */
    public function scopeUnderGst($query)
    {
        return $query->where(fn ($q) => $q->whereNull('invoices.invoice_category_id')
            ->orWhereNotIn('invoices.invoice_category_id', InvoiceCategory::where('gst_process', 'none')->select('id')));
    }

    /** Ship to: the consignee printed beside the buyer. */
    public function consignee(): BelongsTo
    {
        return $this->belongsTo(Consignee::class);
    }

    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function againstInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'against_invoice_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('sort_order');
    }

    /** Earlier versions of this invoice, kept each time Admin edited it after issue. */
    public function revisions(): HasMany
    {
        return $this->hasMany(InvoiceRevision::class)->orderByDesc('revision');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ReceiptAllocation::class);
    }

    public function generatedDocuments(): MorphMany
    {
        return $this->morphMany(GeneratedDocument::class, 'documentable');
    }

    /** An issued invoice is immutable; corrections go through a credit or debit note. */
    public function isIssued(): bool
    {
        return in_array($this->status, ['issued', 'part_paid', 'paid'], true);
    }

    public function isCreditNote(): bool
    {
        return $this->type === 'credit_note';
    }

    /** An amount from this document as it counts towards the customer: a credit note takes money off. */
    public function signed(string $field): float
    {
        return ($this->isCreditNote() ? -1 : 1) * (float) $this->{$field};
    }

    /** What the customer still owes on this document; a credit note is a negative balance. */
    public function signedBalance(): float
    {
        return $this->isCreditNote() ? -round((float) $this->grand_total_inr, 4) : $this->balanceDue();
    }

    /** Issued documents that count towards what customers owe: everything except proformas, drafts and cancellations. */
    public function scopeReceivable($query)
    {
        return $query->whereIn('status', ['issued', 'part_paid'])->where('type', '!=', 'proforma');
    }

    /** SQL for the signed balance, for SUM() over the receivable scope. */
    public static function signedBalanceSql(string $table = 'invoices'): string
    {
        return "CASE WHEN {$table}.type = 'credit_note' THEN -{$table}.grand_total_inr ELSE {$table}.grand_total_inr - {$table}.paid_amount END";
    }

    public function balanceDue(): float
    {
        return round((float) $this->grand_total_inr - (float) $this->paid_amount, 4);
    }

    /** Days past the due date; negative means not yet due. */
    public function ageingDays(): ?int
    {
        if (! $this->due_date || $this->status === 'paid') {
            return null;
        }

        return (int) $this->due_date->diffInDays(now(), false);
    }

    public function ageingBucket(): string
    {
        $days = $this->ageingDays();

        return match (true) {
            $days === null, $days <= 0 => 'Not due',
            $days <= 30 => '0-30',
            $days <= 60 => '31-60',
            $days <= 90 => '61-90',
            default => '90+',
        };
    }
}
