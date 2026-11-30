<?php

namespace App\Services\Jobs;

use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\JobVehicle;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What the top of the job page says at a glance, for the staff working the job: where it is in its life (a stepper),
 * four summary boxes, what's next (from every tab, and the closure checklist once billed), and a count or warning on
 * each tab. Each item is only
 * offered to someone who may act on it.
 */
class JobOverview
{
    /** The job's life, in order. "Under clearance" only appears while a job is in it. */
    public const STAGES = [
        'confirmed' => 'Confirmed', 'in_transit' => 'In transit', 'under_clearance' => 'Clearance', 'delivered' => 'Delivered',
        'docs_pending' => 'Documents', 'billing_pending' => 'Billing', 'billed' => 'Billed', 'closed' => 'Closed',
    ];

    /** Unit statuses grouped as staff speak of them. */
    public const GROUPS = [
        'plant' => ['planned', 'placed'],
        'road' => ['loaded', 'in_transit', 'at_border'],
        'delivered' => ['delivered'],
    ];

    /**
     * @return array{stages: list<array{key: string, label: string, state: string}>, boxes: array<string, mixed>, todo: list<array{level: string, icon: string, text: string, url: string, area: string}>, tabs: array<string, mixed>}
     */
    public function for(Job $job, User $user): array
    {
        $vehicles = $job->vehicles->where('status', '!=', 'cancelled')->values();
        $statement = JobStatement::snapshot([$job->id])[$job->id] ?? ['invoiced' => 0, 'invoices' => 0, 'to_collect' => 0, 'cost_waiting' => 0];
        $gate = app(\App\Services\Billing\BillingGate::class)->check($job);
        $sheet = $job->costSheet;

        return [
            'stages' => $this->stages($job),
            'boxes' => $this->boxes($job, $user, $vehicles, $statement, $sheet),
            'todo' => $todo = $this->todo($job, $user, $vehicles, $statement, $gate, $sheet),
            'tabs' => [
                'units' => $vehicles->count() ? $vehicles->whereIn('status', self::GROUPS['delivered'])->count() . '/' . $vehicles->count() : '0',
                'units_alert' => collect($todo)->where('area', 'units')->count(),
                'documents' => count($gate['received']) . '/' . (count($gate['received']) + count($gate['missing'])),
                'documents_alert' => in_array($job->status, ['delivered', 'docs_pending', 'billing_pending'], true) ? count($gate['missing']) : 0,
                'money_alert' => collect($todo)->where('area', 'money')->count(),
                'costs_alert' => collect($todo)->where('area', 'costs')->count(),
                'notes' => $job->notes->count(),
            ],
            'gate' => $gate,
        ];
    }

    /** The next step of a unit that is not recorded yet, and whether it was due before today. */
    public static function nextOf(JobVehicle $vehicle): ?array
    {
        $next = $vehicle->nextMilestone();
        if (! $next) {
            return null;
        }

        return ['milestone' => $next, 'overdue' => $next->planned_date !== null && $next->planned_date->lt(today())];
    }

    /** The last step recorded on a unit. */
    public static function lastOf(JobVehicle $vehicle): ?JobMilestone
    {
        return $vehicle->milestones->where('is_completed', true)->sortBy('sequence')->last();
    }

    /** @return list<array{key: string, label: string, state: string}> done, current, todo */
    private function stages(Job $job): array
    {
        $keys = array_keys(self::STAGES);
        $at = array_search($job->status, $keys, true);

        return collect(self::STAGES)
            ->reject(fn ($label, $key) => $key === 'under_clearance' && $job->status !== 'under_clearance')
            ->map(function ($label, $key) use ($keys, $at, $job) {
                $i = array_search($key, $keys, true);
                $state = $at === false ? 'todo' : ($i < $at ? 'done' : ($i === $at ? ($job->status === 'closed' ? 'done' : 'current') : 'todo'));

                return ['key' => $key, 'label' => $label, 'state' => $state];
            })->values()->all();
    }

    private function boxes(Job $job, User $user, Collection $vehicles, array $statement, $sheet): array
    {
        $count = fn (string $group) => $vehicles->whereIn('status', self::GROUPS[$group])->count();
        $nexts = $vehicles->map(fn ($v) => ($n = self::nextOf($v)) ? $n + ['vehicle' => $v] : null)->filter();
        $soonest = $nexts->sortBy(fn ($n) => $n['milestone']->planned_date?->timestamp ?? PHP_INT_MAX)->first();

        $boxes = [
            'units' => ['count' => $vehicles->count(), 'road' => $count('road'), 'plant' => $count('plant'), 'delivered' => $count('delivered')],
            'progress' => ['percent' => $job->progressPercent(), 'next' => $soonest ? $soonest['milestone']->name : null,
                'due' => $soonest['milestone']->planned_date ?? null, 'overdue' => $soonest['overdue'] ?? false, 'vehicle' => $soonest ? $soonest['vehicle']->displayVehicleNo() : null],
        ];
        if ($user->can('cost_sheets.view')) {
            $sell = $sheet ? (float) $sheet->revenue_total_inr : null;
            $boxes['money'] = ['sell' => $sell, 'margin' => $sheet ? (float) $sheet->grand_total_inr : null, 'percent' => $sheet ? round((float) $sheet->margin_percent, 1) : null];
        }
        if ($user->can('invoices.view')) {
            $boxes['billing'] = ['invoiced' => $statement['invoiced'], 'to_collect' => $statement['to_collect'], 'waiting' => $statement['cost_waiting']];
        }

        return $boxes;
    }

    /** @return list<array{level: string, icon: string, text: string, url: string, area: string}> most pressing first */
    private function todo(Job $job, User $user, Collection $vehicles, array $statement, array $gate, $sheet): array
    {
        $items = [];
        $jobUrl = route('jobs.show', $job);
        $delivered = in_array($job->status, ['delivered', 'docs_pending', 'billing_pending', 'billed'], true);

        if ($user->can('milestones.edit') && ! $job->isClosed()) {
            foreach ($vehicles as $vehicle) {
                $next = self::nextOf($vehicle);
                if ($next && $next['overdue']) {
                    $items[] = ['level' => 'danger', 'icon' => 'clock-history', 'area' => 'units', 'url' => route('milestones.vehicle', $vehicle),
                        'text' => $vehicle->displayVehicleNo() . ': ' . $next['milestone']->name . ' was due ' . \App\Support\Format::date($next['milestone']->planned_date)];
                }
            }
        }
        if ($user->can('vehicles.edit')) {
            foreach ($vehicles->where('status', 'delivered')->whereNull('pod_received_at') as $vehicle) {
                $items[] = ['level' => 'warning', 'icon' => 'patch-check', 'area' => 'units', 'url' => $jobUrl . '#unit-' . $vehicle->id,
                    'text' => $vehicle->displayVehicleNo() . ' is delivered: record the proof of delivery'];
            }
        }
        if ($job->operation_type === 'road' && $user->can('lr.edit')) {
            $noFreight = \App\Models\LrRegister::where('job_id', $job->id)->where('status', 'used')->whereNull('trip_freight')->pluck('vehicle_no');
            if ($noFreight->isNotEmpty()) {
                $items[] = ['level' => 'warning', 'icon' => 'truck', 'area' => 'money', 'url' => $jobUrl . '#tab-money',
                    'text' => 'Enter the freight for ' . $noFreight->implode(', ') . ' (truck Cost & sell)'];
            }
        }
        if ($sheet && $user->can('cost_sheets.view') && ($unbooked = app(JobStatement::class)->unbookedCost($sheet))['total'] > 0) {
            $items[] = ['level' => 'warning', 'icon' => 'journal-x', 'area' => 'costs', 'url' => $jobUrl . '#tab-costs',
                'text' => 'Book ₹ ' . \App\Support\Format::money($unbooked['total']) . ' of cost that is only on the cost sheet (' . implode(', ', $unbooked['heads']) . ')'];
        }
        if ($statement['cost_waiting'] > 0 && $user->can('expenses.approve')) {
            $items[] = ['level' => 'warning', 'icon' => 'hourglass-split', 'area' => 'costs', 'url' => $jobUrl . '#tab-costs',
                'text' => 'Approve ₹ ' . \App\Support\Format::money($statement['cost_waiting']) . ' of costs waiting'];
        }
        if ($delivered && $gate['missing'] && $user->can('documents.view')) {
            $items[] = ['level' => 'warning', 'icon' => 'file-earmark-text', 'area' => 'documents', 'url' => $jobUrl . '#tab-documents',
                'text' => 'Collect the originals for billing: ' . collect($gate['missing'])->pluck('name')->implode(', ')];
        }
        if ($delivered && $user->can('invoices.create') && $sheet && (float) $sheet->revenue_total_inr - $statement['invoiced'] > 1) {
            $items[] = ['level' => 'info', 'icon' => 'file-earmark-plus', 'area' => 'money', 'url' => route('invoices.create', $job),
                'text' => 'Raise the invoice: ₹ ' . \App\Support\Format::money((float) $sheet->revenue_total_inr - $statement['invoiced']) . ' not invoiced yet'];
        }
        if ($statement['to_collect'] > 0 && $user->can('receipts.create')) {
            $items[] = ['level' => 'info', 'icon' => 'cash-coin', 'area' => 'money', 'url' => $jobUrl . '#tab-money',
                'text' => '₹ ' . \App\Support\Format::money($statement['to_collect']) . ' to collect from the customer'];
        }
        // Once billed, what is left is the closure checklist: its open items, less those already said above.
        if ($job->status === 'billed') {
            $said = collect($items)->pluck('icon');
            $covered = ['documents' => 'file-earmark-text', 'expenses' => 'hourglass-split'];
            $closure = app(JobClosure::class)->check($job);

            foreach ($closure['checks'] as $check) {
                if (! $check['ok'] && ! $said->contains($covered[$check['key']] ?? null)) {
                    $items[] = ['level' => 'warning', 'icon' => 'clipboard-check', 'area' => 'notes', 'url' => $jobUrl . '#closure-checklist',
                        'text' => 'Before closing: ' . $check['label'] . ' · ' . $check['detail']];
                }
            }
            if ($closure['ok'] && $statement['to_collect'] <= 0 && $user->can('jobs.close')) {
                $items[] = ['level' => 'info', 'icon' => 'check2-circle', 'area' => 'notes', 'url' => $jobUrl . '#close-job', 'text' => 'Billed and collected: close the job'];
            }
        }

        $rank = ['danger' => 0, 'warning' => 1, 'info' => 2];

        return collect($items)->sortBy(fn ($i) => $rank[$i['level']])->values()->all();
    }
}
