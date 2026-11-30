<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A sell rate Admin changed on a job's cost sheet row, or an extra sell charge Admin added, with the reason. */
class JobSellChange extends Model
{
    use RecordsActivity;

    protected $fillable = [
        'job_id', 'kind', 'line_key', 'charge_head_id', 'description', 'quantity', 'old_rate', 'new_rate', 'reason', 'cost_sheet_line_id', 'created_by',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'old_rate' => 'decimal:4', 'new_rate' => 'decimal:4'];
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
        return ($this->kind === 'extra' ? 'Extra sell charge: ' : 'Sell rate changed: ') . $this->description;
    }
}
