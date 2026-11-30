<?php

namespace App\Services\Jobs;

use App\Models\Job;
use App\Models\User;
use App\Support\MilestoneFacts;
use Illuminate\Support\Carbon;

/** The stages of a sea, air or rail export, from forwarding note to shipped on board, and the cut-off alert. */
class ExportStages
{
    public function applies(Job $job): bool
    {
        return $job->shipment_type === 'export' && $job->operation_type !== 'road';
    }

    /** The milestone codes that record the same fact as each job field, by mode. */
    private const MILESTONES = [
        'gate_in' => ['cfs_gate_in'], 'stuffing' => ['stuffing'], 'leo' => ['customs_clearance'],
        'shipped' => ['sea' => ['sob', 'sailed'], 'air' => ['departed'], 'rail' => ['rake_departed']],
    ];

    /** A stage's date: the one on the job, or failing that the container's completed milestone. */
    public function dateOf(Job $job, string $stage): ?Carbon
    {
        $field = ['gate_in' => 'gate_in_on', 'stuffing' => 'stuffing_on', 'leo' => 'leo_date', 'shipped' => 'shipped_on_board_on'][$stage];
        $codes = $stage === 'shipped' ? (self::MILESTONES['shipped'][$job->operation_type] ?? []) : self::MILESTONES[$stage];

        return $job->{$field} ?? ($codes ? MilestoneFacts::date($job, $codes) : null);
    }

    /** @return array<int, array{key: string, label: string, done: bool, on: ?Carbon, ref: ?string}> */
    public function stages(Job $job): array
    {
        $stage = fn (string $key, string $label, bool $done, ?Carbon $on, ?string $ref = null) => compact('key', 'label', 'done', 'on', 'ref');
        // The shipping bill and the let-export order are the main job's customs filing, so a leg does not repeat them.
        $customs = ! $job->isLeg();
        $sb = $stage('sb', 'Shipping bill filed', (bool) ($job->sb_no || $job->sb_date), $job->sb_date, $job->sb_no);
        $leoOn = $this->dateOf($job, 'leo');
        $leo = $stage('leo', 'Let export order', (bool) $leoOn, $leoOn);

        $only = fn (array $rows) => array_values(array_filter($rows, fn ($r) => $customs || ! in_array($r['key'], ['sb', 'leo'], true)));

        return $only(match ($job->operation_type) {
            'sea' => [
                $stage('fn', 'Forwarding note', (bool) $job->forwarding_note_on, $job->forwarding_note_on),
                $sb,
                $stage('gate_in', 'Gate-in at port / CFS', (bool) $this->dateOf($job, 'gate_in'), $this->dateOf($job, 'gate_in'), $job->cfs_name),
                $stage('stuffing', 'Stuffing', (bool) $this->dateOf($job, 'stuffing'), $this->dateOf($job, 'stuffing')),
                $stage('si', 'Shipping instruction sent', (bool) $job->si_sent_on, $job->si_sent_on),
                $stage('vgm', 'VGM submitted', (bool) ($job->vgm_on || $job->vgm_no), $job->vgm_on, $job->vgm_no ? $job->vgm_no . ($job->vgm_weight ? ' / ' . rtrim(rtrim(number_format((float) $job->vgm_weight, 3), '0'), '.') : '') : null),
                $leo,
                $stage('shipped', 'Shipped on board', (bool) $this->dateOf($job, 'shipped'), $this->dateOf($job, 'shipped')),
            ],
            'air' => [$sb, $leo, $stage('shipped', 'Flown', (bool) $this->dateOf($job, 'shipped'), $this->dateOf($job, 'shipped'))],
            default => [$sb, $leo, $stage('shipped', 'Dispatched', (bool) $this->dateOf($job, 'shipped'), $this->dateOf($job, 'shipped'))],
        });
    }

    /** Days to the cut-off (negative once passed) while the cargo has neither been gated in nor shipped; null when no alert applies. */
    public function cutOffDays(Job $job): ?int
    {
        if (! $this->applies($job) || ! $job->cut_off_on || $job->isClosed() || $this->dateOf($job, 'gate_in') || $this->dateOf($job, 'shipped')) {
            return null;
        }

        return (int) today()->diffInDays($job->cut_off_on, false);
    }

    /** @return array{near: int, missed: int} exports whose cut-off is within 2 days, or has passed, with the cargo not gated in or shipped */
    public function alerts(?User $user): array
    {
        $near = $missed = 0;

        // Every status but closed and cancelled, listed (not NOT IN) and the date compared as it is, so indexes can be used.
        Job::query()->visibleTo($user)->where('shipment_type', 'export')->where('operation_type', '!=', 'road')
            ->whereIn('status', array_values(array_diff(array_keys(Job::STATUSES), ['closed', 'cancelled'])))
            ->whereNotNull('cut_off_on')->where('cut_off_on', '<=', today()->addDays(2)->toDateString())->limit(500)->get()
            ->each(function (Job $job) use (&$near, &$missed) {
                $days = $this->cutOffDays($job);

                if ($days === null) {
                    return;
                }

                $days < 0 ? $missed++ : $near++;
            });

        return ['near' => $near, 'missed' => $missed];
    }
}
