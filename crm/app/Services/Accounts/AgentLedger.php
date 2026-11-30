<?php

namespace App\Services\Accounts;

use App\Models\Agent;
use App\Models\AgentLedgerEntry;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\Job;
use App\Models\User;
use Illuminate\Support\Collection;
use RuntimeException;

/** Entries in an overseas agent's account, their balances by currency and in rupees, and profit share from a job's margin. */
class AgentLedger
{
    /** @param array{entry_date: string, category: string, direction?: ?string, currency_id: int, amount: float|int|string, exchange_rate?: float|int|string|null, job_id?: ?int, reference?: ?string, narration?: ?string} $data */
    public function record(Agent $agent, array $data, ?User $by = null): AgentLedgerEntry
    {
        $category = AgentLedgerEntry::CATEGORIES[$data['category']] ?? throw new RuntimeException('Unknown entry type.');
        $direction = $category[1] ?? ($data['direction'] ?? null);

        if (! in_array($direction, ['debit', 'credit'], true)) {
            throw new RuntimeException('Choose whether this entry is a debit or a credit.');
        }

        $amount = round((float) $data['amount'], 4);

        if ($amount <= 0) {
            throw new RuntimeException('The amount must be more than zero.');
        }

        $currency = Currency::findOrFail($data['currency_id']);
        $rate = filled($data['exchange_rate'] ?? null) ? (float) $data['exchange_rate'] : $this->rateFor($currency, $data['entry_date']);

        return AgentLedgerEntry::create([
            'agent_id' => $agent->id, 'job_id' => $data['job_id'] ?? null, 'entry_date' => $data['entry_date'], 'direction' => $direction, 'category' => $data['category'],
            'currency_id' => $currency->id, 'amount' => $amount, 'exchange_rate' => $rate, 'amount_inr' => round($amount * $rate, 4),
            'reference' => $data['reference'] ?? null, 'narration' => isset($data['narration']) ? strip_tags((string) $data['narration']) : null, 'created_by' => $by?->id,
        ]);
    }

    /** Rupees per unit of the currency on a date: 1 for rupees, else the latest rate on record. */
    public function rateFor(Currency $currency, string $on): float
    {
        if ($currency->code === 'INR') {
            return 1.0;
        }

        $rate = ExchangeRate::query()->where('from_currency_id', $currency->id)->where('to_currency_id', Currency::where('code', 'INR')->value('id'))
            ->whereDate('effective_date', '<=', $on)->orderByDesc('effective_date')->orderByDesc('id')->value('rate');

        return $rate ? (float) $rate : throw new RuntimeException("Enter the {$currency->code} to INR exchange rate for this entry: none is on record.");
    }

    /** A new entry that cancels an earlier one, so the ledger only ever grows. */
    public function reverse(AgentLedgerEntry $entry, ?User $by = null): AgentLedgerEntry
    {
        if ($entry->reversal_of_id) {
            throw new RuntimeException('That entry is itself a reversal.');
        }

        if (AgentLedgerEntry::where('reversal_of_id', $entry->id)->exists()) {
            throw new RuntimeException('That entry has been reversed already.');
        }

        return AgentLedgerEntry::create([
            'agent_id' => $entry->agent_id, 'job_id' => $entry->job_id, 'entry_date' => now()->toDateString(), 'direction' => $entry->direction === 'debit' ? 'credit' : 'debit',
            'category' => $entry->category, 'currency_id' => $entry->currency_id, 'amount' => $entry->amount, 'exchange_rate' => $entry->exchange_rate, 'amount_inr' => $entry->amount_inr,
            'reference' => $entry->reference, 'narration' => 'Reversal of entry #' . $entry->id, 'reversal_of_id' => $entry->id, 'created_by' => $by?->id,
        ]);
    }

    /**
     * Profit share owed to the agent on a job: a percentage of the job's margin from its cost sheet. Credited in rupees.
     */
    public function profitShare(Agent $agent, Job $job, float $percent, ?User $by = null): AgentLedgerEntry
    {
        if ($percent <= 0 || $percent > 100) {
            throw new RuntimeException('The share must be between 0 and 100 per cent.');
        }

        $margin = (float) $job->costSheet?->grand_total_inr;

        if (! $job->costSheet || $margin <= 0) {
            throw new RuntimeException('This job has no cost sheet showing a profit, so there is nothing to share.');
        }

        return $this->record($agent, [
            'entry_date' => now()->toDateString(), 'category' => 'profit_share', 'currency_id' => Currency::where('code', 'INR')->value('id'),
            'amount' => round($margin * $percent / 100, 2), 'exchange_rate' => 1, 'job_id' => $job->id, 'reference' => $job->job_no,
            'narration' => "{$percent}% of the margin of " . number_format($margin, 2) . " on job {$job->job_no}",
        ], $by);
    }

    /**
     * The balance by currency and in rupees. Positive means the agent owes the company; negative means the company owes the agent.
     *
     * @return array{by_currency: Collection<int, array{code: string, balance: float}>, inr: float}
     */
    public function balance(Agent $agent): array
    {
        $entries = AgentLedgerEntry::where('agent_id', $agent->id)->with('currency')->get();

        return [
            'by_currency' => $entries->groupBy('currency_id')->map(fn ($g) => ['code' => $g->first()->currency->code, 'balance' => round($g->sum(fn ($e) => $e->signed('amount')), 2)])->values(),
            'inr' => round($entries->sum(fn ($e) => $e->signed('amount_inr')), 2),
        ];
    }
}
