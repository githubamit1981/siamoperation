<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's request from the portal: a booking (staff turn it into a job) or a quotation (staff answer it with a
 * quotation), or either declined with a reason. The customer may attach documents to it.
 */
class BookingRequest extends Model
{
    use RecordsActivity;

    public const STATUSES = ['new' => 'Waiting', 'converted' => 'Booked', 'quoted' => 'Quoted', 'declined' => 'Declined'];

    public const KINDS = ['booking' => 'Booking', 'quote' => 'Quotation request'];

    protected $fillable = [
        'customer_id', 'requested_by', 'kind', 'operation_type', 'shipment_type', 'loading_point', 'delivery_point', 'cargo_description',
        'weight', 'weight_type', 'vehicles_needed', 'expected_volume', 'ready_on', 'contact_name', 'contact_phone', 'notes',
        'status', 'response_note', 'job_id', 'quotation_id', 'handled_by', 'handled_at',
    ];

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function files(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BookingRequestFile::class);
    }

    public function isQuote(): bool
    {
        return $this->kind === 'quote';
    }

    protected function casts(): array
    {
        return ['ready_on' => 'date', 'handled_at' => 'datetime', 'weight' => 'decimal:3'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function auditDescription(): ?string
    {
        return $this->customer?->name . ': ' . $this->loading_point . ' to ' . $this->delivery_point;
    }

    /** Requests a scoped operation user may see: only the modes they work in. */
    public function scopeVisibleTo($query, ?User $user)
    {
        return $user && $user->isOperationScoped() ? $query->whereIn('operation_type', $user->allowedOperationTypes()) : $query;
    }

    public function modeLabel(): string
    {
        return Job::OPERATION_TYPES[$this->operation_type] ?? ucfirst($this->operation_type);
    }
}
