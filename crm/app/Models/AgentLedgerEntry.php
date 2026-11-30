<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line in an overseas agent's account with the company. Lines are never edited or deleted: a mistake is reversed with a new line. */
class AgentLedgerEntry extends Model
{
    use RecordsActivity;

    /** category => [label, the direction it always takes, or null when the user chooses] */
    public const CATEGORIES = [
        'freight_billed' => ['Freight billed to the agent', 'debit'],
        'charges_billed' => ['Charges billed to the agent', 'debit'],
        'payment_made' => ['Payment made to the agent', 'debit'],
        'agent_charges' => ['Charges billed to us by the agent', 'credit'],
        'profit_share' => ['Profit share owed to the agent', 'credit'],
        'payment_received' => ['Payment received from the agent', 'credit'],
        'other' => ['Other (choose debit or credit)', null],
    ];

    protected $fillable = ['agent_id', 'job_id', 'entry_date', 'direction', 'category', 'currency_id', 'amount', 'exchange_rate', 'amount_inr', 'reference', 'narration', 'reversal_of_id', 'created_by'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'amount' => 'decimal:4', 'exchange_rate' => 'decimal:6', 'amount_inr' => 'decimal:4'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function auditDescription(): ?string
    {
        return $this->agent?->name . ' ' . $this->direction . ' ' . $this->amount;
    }

    /** Debits count positive, credits negative, so a sum is the balance. */
    public function signed(string $field = 'amount_inr'): float
    {
        return ($this->direction === 'debit' ? 1 : -1) * (float) $this->{$field};
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category][0] ?? ucfirst(str_replace('_', ' ', $this->category));
    }
}
