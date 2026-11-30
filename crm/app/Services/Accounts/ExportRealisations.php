<?php

namespace App\Services\Accounts;

use App\Models\Currency;
use App\Models\ExportRealisation;
use App\Models\ExportRealisationReceipt;
use App\Models\Job;
use App\Models\Setting;
use App\Models\User;
use RuntimeException;

/** Starting a realisation record for an export job, recording remittances against it, and counting what is late. */
class ExportRealisations
{
    public function __construct(private readonly AgentLedger $rates)
    {
    }

    public function days(): int
    {
        return max(1, (int) Setting::get('export.realisation_days', 270));
    }

    /** The date the proceeds are due: the time limit counted from the shipping bill (or, failing that, the let-export or shipment date). */
    public function dueDateFor(Job $job): ?\Illuminate\Support\Carbon
    {
        $from = $job->sb_date ?? $job->leo_date ?? $job->export_date;

        return $from?->copy()->addDays($this->days());
    }

    public function open(Job $job, ?User $by = null): ExportRealisation
    {
        if ($job->shipment_type !== 'export' || $job->isLeg()) {
            throw new RuntimeException('Sale proceeds are tracked on the main export job, not on a leg.');
        }

        if ($job->realisation()->exists()) {
            throw new RuntimeException('This job is already being tracked.');
        }

        $due = $this->dueDateFor($job) ?? throw new RuntimeException('Enter the shipping bill date (or let-export date) on the job first: the time limit runs from it.');
        $value = (float) ($job->invoice_value ?: $job->fob_value);

        if ($value <= 0) {
            throw new RuntimeException('Enter the invoice value on the job first: it is the amount to be realised.');
        }

        return ExportRealisation::create([
            'job_id' => $job->id, 'currency_id' => $job->currency_id ?? Currency::where('code', 'USD')->value('id'),
            'invoice_value' => $value, 'due_on' => $due, 'created_by' => $by?->id,
        ]);
    }

    /** @param array{received_on: string, amount: float|int|string, exchange_rate?: float|int|string|null, reference?: ?string} $data */
    public function receive(ExportRealisation $realisation, array $data, ?User $by = null): ExportRealisationReceipt
    {
        $amount = round((float) $data['amount'], 4);

        if ($amount <= 0) {
            throw new RuntimeException('The amount must be more than zero.');
        }

        if ($amount > $realisation->outstanding() + 0.0001) {
            throw new RuntimeException('That is more than the ' . number_format($realisation->outstanding(), 2) . ' still to come.');
        }

        $rate = filled($data['exchange_rate'] ?? null) ? (float) $data['exchange_rate'] : $this->rates->rateFor($realisation->currency, $data['received_on']);

        return ExportRealisationReceipt::create([
            'export_realisation_id' => $realisation->id, 'received_on' => $data['received_on'], 'amount' => $amount, 'exchange_rate' => $rate,
            'amount_inr' => round($amount * $rate, 4), 'reference' => isset($data['reference']) ? strip_tags((string) $data['reference']) : null, 'created_by' => $by?->id,
        ]);
    }

    /** @return array{overdue: int, soon: int} */
    public function alerts(?User $user = null, int $soonDays = 30): array
    {
        $open = ExportRealisation::query()->with(['receipts'])
            ->when($user, fn ($q) => $q->whereHas('job', fn ($j) => $j->visibleTo($user)))
            ->whereDate('due_on', '<=', today()->addDays($soonDays)->toDateString())->get()
            ->reject(fn (ExportRealisation $r) => $r->isRealised());

        return [
            'overdue' => $open->filter(fn ($r) => $r->due_on->lt(today()))->count(),
            'soon' => $open->filter(fn ($r) => $r->due_on->gte(today()))->count(),
        ];
    }
}
