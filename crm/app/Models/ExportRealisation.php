<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The sale proceeds of one export job that must come home by a due date, and what has come so far. */
class ExportRealisation extends Model
{
    use RecordsActivity;

    protected $fillable = [
        'job_id', 'currency_id', 'invoice_value', 'due_on', 'bank_name', 'ad_code', 'brc_no', 'brc_date',
        'drawback_amount', 'drawback_received_on', 'rodtep_amount', 'rodtep_received_on', 'remarks', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'due_on' => 'date', 'brc_date' => 'date', 'drawback_received_on' => 'date', 'rodtep_received_on' => 'date',
            'invoice_value' => 'decimal:4', 'drawback_amount' => 'decimal:4', 'rodtep_amount' => 'decimal:4',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(ExportRealisationReceipt::class)->orderBy('received_on')->orderBy('id');
    }

    public function received(): float
    {
        return round((float) $this->receipts->sum('amount'), 4);
    }

    public function outstanding(): float
    {
        return max(0.0, round((float) $this->invoice_value - $this->received(), 4));
    }

    public function isRealised(): bool
    {
        return $this->outstanding() <= 0.0;
    }

    /** realised | part | overdue | due_soon | pending */
    public function status(int $soonDays = 30): string
    {
        if ($this->isRealised()) {
            return 'realised';
        }

        if ($this->due_on->lt(today())) {
            return 'overdue';
        }

        if ($this->due_on->lte(today()->addDays($soonDays))) {
            return 'due_soon';
        }

        return $this->received() > 0 ? 'part' : 'pending';
    }

    /** Days left to the due date (negative once late). */
    public function daysLeft(): int
    {
        return (int) today()->diffInDays($this->due_on, false);
    }

    public function auditDescription(): ?string
    {
        return 'Realisation of ' . $this->job?->job_no;
    }
}
