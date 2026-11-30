<?php

namespace App\Support;

use App\Models\Job;
use App\Models\JobMilestone;
use Illuminate\Support\Carbon;

/**
 * Some facts a person can record in two places: a date on the job (or its container), and a milestone on the container's tracking chain
 * (gate-in, shipped on board, empty pick-up and so on). Rather than ask for both, screens read the date on the job when there is one and
 * otherwise the earliest completed milestone with a matching code, so a fact entered in either place is seen everywhere.
 */
class MilestoneFacts
{
    /** The earliest actual date of a completed milestone with one of these codes, optionally on one container only. */
    public static function date(Job $job, array $codes, ?int $jobVehicleId = null): ?Carbon
    {
        $date = JobMilestone::query()->where('job_id', $job->id)->whereIn('code', $codes)->where('is_completed', true)->whereNotNull('actual_date')
            ->when($jobVehicleId, fn ($q) => $q->where('job_vehicle_id', $jobVehicleId))->min('actual_date');

        return $date ? Carbon::parse($date)->startOfDay() : null;
    }
}
