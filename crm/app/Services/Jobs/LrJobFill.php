<?php

namespace App\Services\Jobs;

use App\Models\Job;
use App\Models\Location;
use App\Models\LrRegister;

/**
 * For road jobs the cargo, route and customs details are entered on the LR, per truck. So that job
 * lists, reports, the DSR and the customs screens still see them, a saved LR fills the fields its job
 * has left empty. It never overwrites: with several trucks on one job, the first LR to carry a value
 * is the one the job shows.
 */
class LrJobFill
{
    /** Job field => LR field, copied when the job's field is empty. */
    private const COPIED = [
        'cargo_id' => 'cargo_id',
        'item_details' => 'goods_description',
        'volume' => 'volume',
        'transporter_id' => 'transporter_id',
        'export_date' => 'export_date',
        'sb_no' => 'sb_no',
        'sb_date' => 'sb_date',
        'be_no' => 'be_no',
        'be_date' => 'be_date',
        'leo_date' => 'leo_date',
        'leo_time' => 'leo_time',
        'incoterm_id' => 'incoterm_id',
        'imo_class' => 'imo_class',
        'un_number' => 'un_number',
        'reefer_temp_c' => 'reefer_temp_c',
    ];

    /** Yes/no fields: a "yes" on the LR turns the job's "no" into "yes"; a "no" never clears the job. */
    private const FLAGS = ['is_dangerous', 'is_reefer', 'fumigation_required', 'phyto_required', 'coo_required', 'has_transhipment'];

    public function fill(LrRegister $lr): void
    {
        $job = $lr->job_id ? Job::find($lr->job_id) : null;

        if (! $job) {
            return;
        }

        $changes = [];

        foreach (self::COPIED as $jobField => $lrField) {
            if ($this->isEmpty($job->{$jobField}) && ! $this->isEmpty($lr->{$lrField})) {
                $changes[$jobField] = $lr->{$lrField};
            }
        }

        foreach (self::FLAGS as $flag) {
            if ($lr->{$flag} && ! $job->{$flag}) {
                $changes[$flag] = true;
            }
        }

        // A road job's weights, packages and volume are what all its trucks carried together, so they are
        // re-totalled from every live LR on the job each time one is saved (the road job form cannot set them).
        if ($job->operation_type === 'road') {
            $changes = array_merge($changes, $this->totals($job));
        } elseif (preg_match('/^\s*\d+\s*(.*)$/', (string) $lr->packages_count, $m) && $this->isEmpty($job->packing_type) && trim($m[1]) !== '') {
            $changes['packing_type'] = strtoupper(trim($m[1]));
        }

        // The LR prints places as text; the job points at the Locations master, so only an exact name is matched.
        foreach (['loading_point_id' => 'from_place', 'delivery_point_id' => 'to_place', 'transhipment_point_id' => 'transhipment_place'] as $jobField => $lrField) {
            if ($this->isEmpty($job->{$jobField}) && ! $this->isEmpty($lr->{$lrField})
                && ($locationId = Location::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($lr->{$lrField}))])->value('id'))) {
                $changes[$jobField] = $locationId;
            }
        }

        if ($changes) {
            $job->forceFill($changes)->save();
        }
    }

    /** Re-totals a road job after one of its LRs was cancelled or moved to another job. */
    public function retotal(?int $jobId): void
    {
        $job = $jobId ? Job::find($jobId) : null;

        if ($job?->operation_type === 'road' && ($totals = $this->totals($job))) {
            $job->forceFill($totals)->save();
        } elseif ($job?->operation_type === 'road') {
            // No live LR left: the job carries nothing yet.
            $job->forceFill(['gross_weight' => null, 'net_weight' => null, 'no_of_packages' => null, 'volume' => null])->save();
        }
    }

    /**
     * Gross and net weight, packages and volume summed over the job's live LRs. Weights are given in the unit
     * of the job's first LR, converting any LR kept in the other unit. "1200 BAGS" counts as 1200 packages.
     *
     * @return array<string, mixed>
     */
    public function totals(Job $job): array
    {
        // Only filled-in consignment notes count: an issued but unused number carries no cargo.
        $lrs = LrRegister::where('job_id', $job->id)->where('status', 'used')->orderBy('id')->get();

        if ($lrs->isEmpty()) {
            return [];
        }

        // The unit of the first LR that actually records a weight.
        $weighed = $lrs->first(fn ($lr) => (float) $lr->actual_weight > 0 || (float) $lr->charged_weight > 0);
        $unit = strtoupper((string) ($weighed?->weight_unit ?: $job->weight_type ?: 'MTS'));
        $inUnit = fn (LrRegister $lr, $value) => match (true) {
            $value === null || $value === '' => 0.0,
            strtoupper((string) $lr->weight_unit) === $unit => (float) $value,
            $unit === 'MTS' => (float) $value / 1000,
            default => (float) $value * 1000,
        };

        $packages = 0;
        $packingType = null;
        foreach ($lrs as $lr) {
            if (preg_match('/^\s*(\d+)\s*(.*)$/', (string) $lr->packages_count, $m)) {
                $packages += (int) $m[1];
                $packingType ??= trim($m[2]) !== '' ? strtoupper(trim($m[2])) : null;
            }
        }

        $net = round($lrs->sum(fn ($lr) => $inUnit($lr, $lr->actual_weight)), 4);
        // An LR without a gross weight counts its net weight as gross.
        $gross = round($lrs->sum(fn ($lr) => $inUnit($lr, $lr->charged_weight ?: $lr->actual_weight)), 4);
        $volume = round((float) $lrs->sum(fn ($lr) => (float) $lr->volume), 4);

        return array_filter([
            'gross_weight' => $gross ?: null,
            'net_weight' => $net ?: null,
            'weight_type' => ($gross || $net) ? $unit : null,
            'no_of_packages' => $packages ?: null,
            'packing_type' => $this->isEmpty($job->packing_type) ? $packingType : null,
            'volume' => $volume ?: null,
        ], fn ($v) => $v !== null);
    }

    private function isEmpty(mixed $value): bool
    {
        // Decimals come back as strings ("0.000"), so a numeric zero counts as empty whatever its type.
        return $value === null || $value === '' || (is_numeric($value) && (float) $value == 0.0);
    }
}
