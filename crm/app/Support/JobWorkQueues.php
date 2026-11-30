<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * "My work today" on the jobs list: each queue is a filter staff can open in one click, with how many jobs are in it.
 * Operations: units waiting to load, on the road, overdue steps, delivered without proof. Finance: documents pending,
 * ready to bill, costs waiting approval, money to collect. A queue shows only to someone who can act on it.
 */
class JobWorkQueues
{
    /** @return array<string, array{label: string, icon: string, tone: string, can: string, filter: callable(Builder): void}> */
    public static function all(): array
    {
        $open = ['confirmed', 'in_transit', 'under_clearance', 'delivered', 'docs_pending', 'billing_pending'];
        $units = fn (array $statuses) => fn (Builder $q) => $q->whereIn('status', $open)
            ->whereHas('vehicles', fn ($v) => $v->whereIn('status', $statuses));

        return [
            'waiting' => ['label' => 'Waiting to load', 'icon' => 'hourglass', 'tone' => 'amber', 'can' => 'milestones.edit',
                'filter' => $units(['planned', 'placed'])],
            'road' => ['label' => 'On the road', 'icon' => 'truck', 'tone' => 'blue', 'can' => 'milestones.edit',
                'filter' => $units(['loaded', 'in_transit', 'at_border'])],
            'overdue' => ['label' => 'Overdue steps', 'icon' => 'exclamation-circle', 'tone' => 'red', 'can' => 'milestones.edit',
                'filter' => fn (Builder $q) => $q->whereIn('status', $open)->whereHas('vehicles', fn ($v) => $v->whereNotIn('status', ['delivered', 'cancelled'])
                    ->whereHas('milestones', fn ($m) => $m->where('is_completed', false)->whereDate('planned_date', '<', today())))],
            'pod' => ['label' => 'Delivered, no POD', 'icon' => 'patch-check', 'tone' => 'amber', 'can' => 'vehicles.edit',
                'filter' => fn (Builder $q) => $q->whereHas('vehicles', fn ($v) => $v->where('status', 'delivered')->whereNull('pod_received_at'))->whereNotIn('status', ['closed', 'cancelled'])],
            'docs' => ['label' => 'Documents pending', 'icon' => 'file-earmark-text', 'tone' => 'amber', 'can' => 'documents.view',
                'filter' => fn (Builder $q) => $q->where('status', 'docs_pending')],
            'bill' => ['label' => 'Ready to bill', 'icon' => 'file-earmark-plus', 'tone' => 'green', 'can' => 'invoices.create',
                'filter' => fn (Builder $q) => $q->whereIn('status', ['delivered', 'billing_pending'])],
            'costs' => ['label' => 'Costs to approve', 'icon' => 'hourglass-split', 'tone' => 'amber', 'can' => 'expenses.approve',
                'filter' => fn (Builder $q) => $q->whereHas('expenses', fn ($e) => $e->where('status', 'submitted'))],
            'collect' => ['label' => 'To collect', 'icon' => 'cash-coin', 'tone' => 'blue', 'can' => 'invoices.view',
                'filter' => fn (Builder $q) => $q->whereHas('invoices', fn ($i) => $i->whereIn('type', ['tax', 'debit_note'])->whereIn('status', ['issued', 'part_paid']))],
        ];
    }

    /** @return array<string, array{label: string, icon: string, tone: string, count: int}> the queues this person may work, with counts */
    public static function for(User $user): array
    {
        $out = [];
        foreach (self::all() as $key => $queue) {
            if (! $user->can($queue['can'])) {
                continue;
            }
            $query = \App\Models\Job::query()->visibleTo($user);
            ($queue['filter'])($query);
            $out[$key] = ['label' => $queue['label'], 'icon' => $queue['icon'], 'tone' => $queue['tone'], 'count' => $query->count()];
        }

        return $out;
    }

    public static function apply(Builder $query, ?string $key, User $user): void
    {
        $queue = self::all()[$key] ?? null;
        if ($queue && $user->can($queue['can'])) {
            ($queue['filter'])($query);
        }
    }
}
