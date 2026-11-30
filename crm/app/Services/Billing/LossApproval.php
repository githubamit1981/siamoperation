<?php

namespace App\Services\Billing;

use App\Models\Job;
use App\Models\JobBillingApproval;
use App\Models\User;
use RuntimeException;

/**
 * A job whose cost sheet margin is negative may not be billed on a tax invoice until Admin approves it. One approval
 * covers the job: its invoices can then be raised and issued, unless the loss grows beyond the margin approved (new
 * costs, a rebuild), when Admin must approve again. Proformas are not bills and are never held back.
 */
class LossApproval
{
    /** Rupees of slack before a worse margin needs a fresh approval (rounding on a rebuild). */
    private const TOLERANCE = 1.0;

    /**
     * @return array{needed: bool, blocked: bool, margin: float, percent: ?float, revenue: float, cost: float,
     *   approved: ?JobBillingApproval, lapsed: ?JobBillingApproval, pending: ?JobBillingApproval, rejected: ?JobBillingApproval}
     */
    public function state(Job $job): array
    {
        $sheet = $job->costSheet;
        $margin = round((float) ($sheet?->grand_total_inr ?? 0), 2);
        $needed = $sheet !== null && $margin < -0.004;

        $rows = JobBillingApproval::where('job_id', $job->id)->with(['requester:id,name', 'decider:id,name'])->latest('id')->get();
        $latestApproved = $rows->firstWhere('status', 'approved');
        $approved = $latestApproved && $margin >= (float) $latestApproved->margin_inr - self::TOLERANCE ? $latestApproved : null;
        $latest = $rows->first();

        return [
            'needed' => $needed,
            'blocked' => $needed && ! $approved,
            'margin' => $margin,
            'percent' => $sheet ? round((float) $sheet->margin_percent, 1) : null,
            'revenue' => round((float) ($sheet?->revenue_total_inr ?? 0), 2),
            'cost' => round((float) ($sheet?->cost_total_inr ?? 0), 2),
            'approved' => $approved,
            // Approved once, but the loss has grown since.
            'lapsed' => $latestApproved && ! $approved ? $latestApproved : null,
            'pending' => $latest?->status === 'requested' ? $latest : null,
            'rejected' => $latest?->status === 'rejected' ? $latest : null,
        ];
    }

    /** Stops a tax invoice on a loss-making job that Admin has not approved. */
    public function assertCanBill(Job $job): void
    {
        $state = $this->state($job);

        if ($state['blocked']) {
            throw new RuntimeException('This job\'s margin is negative (₹ ' . number_format($state['margin'], 2)
                . '). A tax invoice needs Admin approval first: ask for it on the invoice screen.');
        }
    }

    public function request(Job $job, User $user, string $note): JobBillingApproval
    {
        $state = $this->state($job);
        if (! $state['blocked']) {
            throw new RuntimeException('This job does not need approval to be billed.');
        }
        if ($state['pending']) {
            throw new RuntimeException('Approval has already been asked for and is waiting for Admin.');
        }

        return JobBillingApproval::create([
            'job_id' => $job->id, 'status' => 'requested', 'margin_inr' => $state['margin'], 'margin_percent' => $state['percent'],
            'requested_by' => $user->id, 'request_note' => $note,
        ]);
    }

    /** Admin's decision: on the waiting request if there is one, or directly (Admin billing it themself). */
    public function decide(Job $job, User $admin, bool $approve, string $note): JobBillingApproval
    {
        if (! $admin->isAdmin()) {
            throw new RuntimeException('Only Admin can approve billing a job at a loss.');
        }
        $state = $this->state($job);
        // A request left waiting after the margin recovered can still be closed.
        if (! $state['needed'] && ! $state['pending']) {
            throw new RuntimeException('This job\'s margin is not negative, so no approval is needed.');
        }

        $decision = ['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $admin->id, 'decided_at' => now(), 'decision_note' => $note,
            'margin_inr' => $state['margin'], 'margin_percent' => $state['percent']];

        if ($state['pending']) {
            $state['pending']->update($decision);

            return $state['pending'];
        }

        return JobBillingApproval::create($decision + ['job_id' => $job->id, 'requested_by' => $admin->id]);
    }

    /** Requests waiting for Admin, for the menu badge and the list. */
    public static function waitingCount(): int
    {
        return JobBillingApproval::where('status', 'requested')->count();
    }
}
