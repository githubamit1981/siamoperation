<?php

namespace App\Services\Jobs;

use App\Models\Job;
use App\Models\JobStatusHistory;
use App\Models\Setting;
use App\Services\Billing\BillingGate;

/**
 * Moves a delivered job on to "Billing pending" as soon as every original needed to bill it is in hand, and to "Docs
 * pending" while some are still missing, so the ready-to-bill list fills itself instead of depending on someone
 * remembering to change a status. It only ever looks at a job that has been delivered (or is already waiting on papers),
 * never at one that is billed, closed or cancelled, and it can be switched off with the same setting as the other
 * automatic status changes (`jobs.auto_status`).
 */
class BillingReadiness
{
    public function __construct(private readonly BillingGate $gate)
    {
    }

    /** @return string|null the status the job was moved to, or null when nothing changed */
    public function sync(int|Job $job, ?int $userId = null): ?string
    {
        if (! Setting::get('jobs.auto_status', true)) {
            return null;
        }

        // A fresh copy, so documents received a moment ago are counted.
        $job = Job::query()->find($job instanceof Job ? $job->id : $job);

        if (! $job || ! in_array($job->status, ['delivered', 'docs_pending'], true)) {
            return null;
        }

        $target = $this->gate->passes($job) ? 'billing_pending' : 'docs_pending';

        if ($target === $job->status) {
            return null;
        }

        $from = $job->status;
        $job->update(['status' => $target]);

        JobStatusHistory::create([
            'job_id' => $job->id,
            'from_status' => $from,
            'to_status' => $target,
            'reason' => $target === 'billing_pending'
                ? 'Automatic: every original needed for billing is in hand.'
                : 'Automatic: delivered, but some originals needed for billing are still missing.',
            'changed_by' => $userId ?? auth()->id(),
        ]);

        return $target;
    }
}
