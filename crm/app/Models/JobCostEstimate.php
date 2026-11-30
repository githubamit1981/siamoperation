<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a job's up-front cost estimate. Compared with approved expenses in the variance views. */
class JobCostEstimate extends Model
{
    use RecordsActivity;

    protected $fillable = ['job_id', 'charge_head_id', 'description', 'amount_inr', 'created_by'];

    protected function casts(): array
    {
        return ['amount_inr' => 'decimal:4'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function chargeHead(): BelongsTo
    {
        return $this->belongsTo(ChargeHead::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditDescription(): ?string
    {
        return $this->description;
    }
}
