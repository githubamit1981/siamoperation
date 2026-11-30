<?php

namespace App\Services\Jobs;

use App\Models\Job;
use App\Models\NumberSequence;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The carrier booking of a sea job: its three cut-offs (SI, VGM and gate / CY) with
 * their alerts, and the house B/L number, issued from a series of the job's own
 * company and financial year, e.g. `SLHBL2627/0001`.
 */
class SeaBooking
{
    public const HBL_FORMAT = '{PREFIX}HBL{FYC}/{SEQ}';

    /** The cut-offs and what clears each one: the shipping instruction sent, the VGM filed, the cargo gated in. */
    public const CUT_OFFS = [
        'si' => ['field' => 'si_cut_off_on', 'label' => 'SI cut-off', 'waiting' => 'shipping instruction not sent'],
        'vgm' => ['field' => 'vgm_cut_off_on', 'label' => 'VGM cut-off', 'waiting' => 'VGM not filed'],
        'gate' => ['field' => 'cut_off_on', 'label' => 'Gate / CY cut-off', 'waiting' => 'cargo not gated in'],
    ];

    public function __construct(private readonly ExportStages $stages)
    {
    }

    public function applies(Job $job): bool
    {
        return $job->operation_type === 'sea';
    }

    /** Whether the step a cut-off waits for has been done; once shipped, every cut-off is cleared. */
    public function cleared(Job $job, string $kind): bool
    {
        if ($this->stages->dateOf($job, 'shipped')) {
            return true;
        }

        return match ($kind) {
            'si' => (bool) $job->si_sent_on,
            'vgm' => (bool) ($job->vgm_on || $job->vgm_no),
            default => (bool) $this->stages->dateOf($job, 'gate_in'),
        };
    }

    /**
     * Each cut-off on an open sea export, with the days left (negative once passed)
     * and whether it is cleared.
     *
     * @return array<string, array{label: string, on: \Illuminate\Support\Carbon, days: int, cleared: bool, waiting: string}>
     */
    public function cutOffs(Job $job): array
    {
        if (! $this->applies($job) || $job->shipment_type !== 'export' || $job->isClosed()) {
            return [];
        }

        $rows = [];

        foreach (self::CUT_OFFS as $kind => $cut) {
            if ($on = $job->{$cut['field']}) {
                $rows[$kind] = [
                    'label' => $cut['label'], 'on' => $on, 'waiting' => $cut['waiting'],
                    'days' => (int) today()->diffInDays($on, false),
                    'cleared' => $this->cleared($job, $kind),
                ];
            }
        }

        return $rows;
    }

    /**
     * Open sea exports with the SI or VGM cut-off within 2 days, or passed, and the step not done.
     * The gate cut-off keeps its own alert in ExportStages.
     *
     * @return array{si_near: int, si_missed: int, vgm_near: int, vgm_missed: int}
     */
    public function alerts(?User $user): array
    {
        $counts = ['si_near' => 0, 'si_missed' => 0, 'vgm_near' => 0, 'vgm_missed' => 0];
        $limit = today()->addDays(2)->toDateString();

        Job::query()->visibleTo($user)->where('shipment_type', 'export')->where('operation_type', 'sea')
            ->whereIn('status', array_values(array_diff(array_keys(Job::STATUSES), ['closed', 'cancelled'])))
            ->where(fn ($q) => $q->where('si_cut_off_on', '<=', $limit)->orWhere('vgm_cut_off_on', '<=', $limit))
            ->limit(500)->get()
            ->each(function (Job $job) use (&$counts) {
                foreach ($this->cutOffs($job) as $kind => $cut) {
                    if ($kind === 'gate' || $cut['cleared'] || $cut['days'] > 2) {
                        continue;
                    }

                    $counts[$kind . ($cut['days'] < 0 ? '_missed' : '_near')]++;
                }
            });

        return $counts;
    }

    /** Gives the job the next house B/L number of its company and year. A job that already has one keeps it. */
    public function issueHbl(Job $job): string
    {
        return DB::transaction(function () use ($job) {
            $job = Job::whereKey($job->id)->lockForUpdate()->first();

            if (filled($job->hbl_awb_cn_no)) {
                return $job->hbl_awb_cn_no;
            }

            $entity = $job->billingEntity;

            do {
                $number = NumberSequence::nextFor('hbl', $entity?->id, $job->financial_year_id, null, [
                    'prefix' => JobNumbering::prefix($entity),
                    'padding' => 4,
                    'format' => self::HBL_FORMAT,
                ]);
                // A number typed by hand earlier could clash with the series: skip past it.
            } while ($this->hblTaken($number, $job->id));

            $job->update(['hbl_awb_cn_no' => $number, 'hbl_awb_cn_date' => $job->hbl_awb_cn_date ?? today()]);

            return $number;
        });
    }

    /**
     * Whether another sea export already carries this house B/L number. Only exports are
     * checked: those are the bills we issue. An import's bill is the overseas agent's, and
     * two agents may use the same number.
     */
    public function hblTaken(string $number, ?int $exceptJobId = null): bool
    {
        return Job::query()->where('operation_type', 'sea')->where('shipment_type', 'export')->where('hbl_awb_cn_no', trim($number))
            ->when($exceptJobId, fn ($q) => $q->whereKeyNot($exceptJobId))->exists();
    }
}
