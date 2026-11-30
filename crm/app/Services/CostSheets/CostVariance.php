<?php

namespace App\Services\CostSheets;

use App\Models\Job;

/**
 * Estimated against actual cost for a job (`F-EXP-05`).
 *
 * The estimate is what staff entered up front; the actual is the approved expenses
 * before tax, converted to rupees at the rate booked on each entry. Lines are matched by
 * charge head, so "Freight: estimated 40,000, actual 44,500" is one row. Anything
 * booked against a head nobody estimated shows as unbudgeted. Costs booked but not yet
 * approved are shown beside the actual as "waiting", so the likely final cost is plain
 * before approval: projected = actual + waiting.
 */
class CostVariance
{
    /** Expense states that are booked but not yet approved (rejected ones are left out). */
    public const WAITING = ['draft', 'submitted'];

    /**
     * @return array{lines: array<int, array{label:string, estimated:float, actual:float, waiting:float, projected:float, variance:float}>, estimated: float, actual: float, waiting: float, projected: float, variance: float, percent: ?float, projected_variance: float}
     */
    public function forJob(Job $job): array
    {
        $job->loadMissing(['costEstimates.chargeHead', 'expenses.chargeHead']);

        $lines = [];
        $key = fn ($headId, $text) => $headId ? 'h' . $headId : 'x' . mb_strtolower(trim((string) $text));
        $blank = fn (string $label) => ['label' => $label, 'estimated' => 0.0, 'actual' => 0.0, 'waiting' => 0.0];

        foreach ($job->costEstimates as $estimate) {
            $k = $key($estimate->charge_head_id, $estimate->description);
            $lines[$k] ??= $blank($estimate->chargeHead?->name ?? $estimate->description);
            $lines[$k]['estimated'] += (float) $estimate->amount_inr;
        }

        foreach ($job->expenses as $expense) {
            $field = match (true) {
                $expense->status === 'approved' => 'actual',
                in_array($expense->status, self::WAITING, true) => 'waiting',
                default => null,
            };
            if (! $field) {
                continue;
            }
            $text = $expense->chargeHead?->name ?? $expense->narration_text ?? 'Other expense';
            $k = $key($expense->charge_head_id, $text);
            $lines[$k] ??= $blank($text);
            $lines[$k][$field] += (float) $expense->basic_amount * (float) ($expense->exchange_rate ?: 1);
        }

        $lines = array_map(function (array $line) {
            foreach (['estimated', 'actual', 'waiting'] as $f) {
                $line[$f] = round($line[$f], 2);
            }
            $line['projected'] = round($line['actual'] + $line['waiting'], 2);
            $line['variance'] = round($line['actual'] - $line['estimated'], 2);

            return $line;
        }, array_values($lines));

        usort($lines, fn ($a, $b) => $b['variance'] <=> $a['variance']);

        $estimated = round(array_sum(array_column($lines, 'estimated')), 2);
        $actual = round(array_sum(array_column($lines, 'actual')), 2);
        $waiting = round(array_sum(array_column($lines, 'waiting')), 2);

        return [
            'lines' => $lines,
            'estimated' => $estimated,
            'actual' => $actual,
            'waiting' => $waiting,
            'projected' => round($actual + $waiting, 2),
            'variance' => round($actual - $estimated, 2),
            'projected_variance' => round($actual + $waiting - $estimated, 2),
            'percent' => $estimated > 0 ? round(($actual - $estimated) / $estimated * 100, 1) : null,
        ];
    }
}
