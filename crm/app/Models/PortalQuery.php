<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A customer's question or claim about a shipment (or one truck/container on it), answered by staff in a thread. */
class PortalQuery extends Model
{
    use RecordsActivity;

    public const TYPES = [
        'query' => 'Question',
        'delay' => 'Delay',
        'shortage' => 'Shortage claim',
        'damage' => 'Damage claim',
        'invoice' => 'Invoice',
        'other' => 'Other',
    ];

    public const STATUSES = ['open' => 'Open', 'answered' => 'Answered', 'closed' => 'Closed'];

    protected $fillable = [
        'customer_id', 'job_id', 'job_vehicle_id', 'invoice_id', 'type', 'subject', 'status', 'raised_by', 'last_message_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(JobVehicle::class, 'job_vehicle_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function raisedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(PortalQueryMessage::class)->orderBy('id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function reference(): string
    {
        return 'Q-' . str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function auditDescription(): ?string
    {
        return $this->reference() . ' ' . $this->subject;
    }
}
