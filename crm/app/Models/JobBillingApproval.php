<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request for, or Admin's decision on, billing a job whose cost sheet margin is negative. */
class JobBillingApproval extends Model
{
    use RecordsActivity;

    protected $fillable = [
        'job_id', 'status', 'margin_inr', 'margin_percent', 'requested_by', 'request_note', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected function casts(): array
    {
        return ['margin_inr' => 'decimal:4', 'margin_percent' => 'decimal:4', 'decided_at' => 'datetime'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function auditDescription(): ?string
    {
        return 'Billing at a loss: ' . $this->status;
    }
}
