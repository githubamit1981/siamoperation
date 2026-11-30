<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A marine cargo insurance policy covering a job. */
class CargoInsurance extends Model
{
    use RecordsActivity;

    protected $fillable = ['job_id', 'insurer', 'policy_no', 'clauses', 'sum_insured', 'currency_id', 'premium', 'covered_from', 'covered_to', 'remarks', 'created_by'];

    protected function casts(): array
    {
        return ['sum_insured' => 'decimal:2', 'premium' => 'decimal:2', 'covered_from' => 'date', 'covered_to' => 'date'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /** Whether the cover ends before the cargo is due to arrive. */
    public function endsBeforeArrival(): bool
    {
        $eta = $this->job?->eta;

        return $this->covered_to !== null && $eta !== null && $this->covered_to->lt($eta);
    }

    public function auditDescription(): ?string
    {
        return $this->policy_no . ' (' . $this->job?->job_no . ')';
    }
}
