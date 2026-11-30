<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A document staff need from the customer on one shipment. It stays on the customer's dashboard and shipment page until
 * they send it; a sent document that staff then reject opens the request again.
 */
class CustomerDocumentRequest extends Model
{
    use RecordsActivity;

    public const STATUSES = ['open' => 'Waiting for the customer', 'received' => 'Received', 'cancelled' => 'Cancelled'];

    protected $fillable = [
        'customer_id', 'job_id', 'document_type_id', 'title', 'note', 'due_on', 'status', 'customer_upload_id', 'requested_by', 'received_at',
    ];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'received_at' => 'datetime'];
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

    public function upload(): BelongsTo
    {
        return $this->belongsTo(CustomerUpload::class, 'customer_upload_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isOverdue(): bool
    {
        return $this->status === 'open' && $this->due_on !== null && $this->due_on->lt(today());
    }

    public function auditDescription(): ?string
    {
        return $this->title;
    }
}
