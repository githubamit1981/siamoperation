<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A document a customer sends on one of their shipments. It is not a job document until staff accept it; then it is
 * filed as one (visible to the customer) and linked here. A rejected upload keeps its reason so the customer sees why.
 */
class CustomerUpload extends Model
{
    use RecordsActivity;

    public const STATUSES = ['submitted' => 'Sent for review', 'accepted' => 'Accepted', 'rejected' => 'Rejected'];

    /** What a customer may send, and how big. */
    public const MIMES = 'pdf,jpg,jpeg,png,xlsx,xls,doc,docx';

    public const MAX_KB = 10240;

    protected $fillable = [
        'customer_id', 'job_id', 'document_type_id', 'title', 'note', 'file_path', 'original_name', 'mime_type', 'size_bytes', 'expires_on',
        'status', 'rejection_reason', 'customer_document_request_id', 'uploaded_by', 'reviewed_by', 'reviewed_at', 'document_id',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'size_bytes' => 'integer', 'expires_on' => 'date'];
    }

    /** A company (KYC) document, sent from the profile: it belongs to no shipment and is filed on the customer once accepted. */
    public function isCompanyDocument(): bool
    {
        return $this->job_id === null;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function auditDescription(): ?string
    {
        return $this->title . ' (' . $this->original_name . ')';
    }
}
