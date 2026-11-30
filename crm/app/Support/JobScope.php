<?php

namespace App\Support;

use App\Models\Job;
use App\Models\User;

/**
 * Limits records that belong to a job (expenses, units, detention, cost sheets ...) to the jobs a user may see.
 *
 * A user limited to some modes gets "job in the jobs I may see", as before. Everyone else may see every job, so the
 * only thing to leave out is records of deleted jobs: "job not in the deleted jobs" reads the short list of deleted
 * jobs, where "job in all live jobs" made the database list a million job ids first.
 */
class JobScope
{
    /** @param \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder $query */
    public static function apply($query, ?User $user, string $column = 'job_id')
    {
        if ($user && $user->isOperationScoped()) {
            return $query->whereIn($column, Job::query()->visibleTo($user)->select('id'));
        }

        return $query->whereNotNull($column)->whereNotIn($column, Job::onlyTrashed()->select('id'));
    }
}
