<?php

namespace App\Support;

use App\Models\JobMilestone;
use App\Models\Setting;

/**
 * The remarks offered on a milestone update: the standard list (Settings > Jobs, one per line), then the remarks
 * already used on the same milestone, most used first. Staff pick one or type their own in the same field.
 */
class MilestoneRemarks
{
    public const DEFAULTS = "On time\n"
        . "Vehicle reached, waiting at the gate\n"
        . "Waiting for loading\n"
        . "Waiting for unloading\n"
        . "Partial loading\n"
        . "Partial unloading\n"
        . "Delayed: vehicle breakdown\n"
        . "Delayed: traffic / road blocked\n"
        . "Delayed: documents pending\n"
        . "Delayed: customer not ready\n"
        . "Delayed: weather\n"
        . "Driver not reachable\n"
        . "Detention started\n"
        . "POD received\n"
        . 'Documents handed over';

    /** @return list<string> */
    public static function standard(): array
    {
        return collect(preg_split('/\R/', (string) Setting::get('milestones.remark_options', self::DEFAULTS)))
            ->map(fn ($l) => trim($l))->filter()->unique()->values()->all();
    }

    /** @return list<string> the standard remarks, then up to 10 already used on this milestone (by code) */
    public static function for(?string $code): array
    {
        $standard = self::standard();
        $used = $code === null ? [] : JobMilestone::query()
            ->where('code', $code)->whereNotNull('remarks')->where('remarks', '!=', '')
            ->groupBy('remarks')->selectRaw('remarks, COUNT(*) AS uses')
            ->orderByDesc('uses')->limit(10)->pluck('remarks')->all();

        $known = array_map('mb_strtolower', $standard);
        $extra = array_values(array_filter($used, fn ($r) => ! in_array(mb_strtolower(trim($r)), $known, true)));

        return array_values(array_merge($standard, $extra));
    }
}
