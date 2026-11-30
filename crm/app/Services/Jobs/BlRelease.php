<?php

namespace App\Services\Jobs;

use App\Models\Job;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * The life of a bill of lading or airway bill: issued, released to the party entitled to the cargo, and (on an import) surrendered
 * to the carrier. A release can be held until the job's invoices are paid; an authorised person may override with a written reason.
 */
class BlRelease
{
    public const TYPES = ['original' => 'Original set', 'telex' => 'Telex / express release', 'seaway' => 'Sea waybill (no original)'];

    public const STATES = ['not_issued' => 'Not issued', 'issued' => 'Issued', 'released' => 'Released', 'surrendered' => 'Surrendered'];

    /** The step that moves a job to each state. */
    public const STEPS = ['issue' => 'issued', 'release' => 'released', 'surrender' => 'surrendered'];

    public function applies(Job $job): bool
    {
        return $job->operation_type !== 'road';
    }

    /** The step that may be taken next, or null when the bill has reached its last state. */
    public function nextStep(Job $job): ?string
    {
        $order = array_keys(self::STATES);
        $next = $order[array_search($job->bl_status ?: 'not_issued', $order, true) + 1] ?? null;

        // Only an original set is surrendered to the carrier; a telex release or a sea waybill is complete once released.
        if ($next === 'surrendered' && $job->bl_type !== 'original') {
            return null;
        }

        return $next ? array_search($next, self::STEPS, true) : null;
    }

    /** Receivable balance on the job's issued invoices (credit notes are not debts). */
    public function unpaid(Job $job): float
    {
        return round((float) $job->invoices()->receivable()->where('type', '!=', 'credit_note')->get()->sum(fn ($i) => $i->balanceDue()), 2);
    }

    public function holdsUntilPaid(): bool
    {
        return (bool) Setting::get('bl.hold_until_paid', false);
    }

    /** @param array{type?: ?string, on?: ?string, override_reason?: ?string} $data */
    public function step(Job $job, string $step, User $by, array $data = []): void
    {
        if (! $this->applies($job)) {
            throw new RuntimeException('A road job has no bill of lading to release.');
        }

        if (! isset(self::STEPS[$step])) {
            throw new RuntimeException('Unknown step.');
        }

        if ($this->nextStep($job) !== $step) {
            throw new RuntimeException($this->nextStep($job)
                ? 'The next step for this bill is "' . $this->nextStep($job) . '".'
                : 'This bill has already been ' . strtolower(self::STATES[$job->bl_status]) . '.');
        }

        $on = filled($data['on'] ?? null) ? Carbon::parse($data['on']) : today();

        if ($on->gt(today())) {
            throw new RuntimeException('The date cannot be in the future.');
        }

        match ($step) {
            'issue' => $this->issue($job, $data['type'] ?? null, $on),
            'release' => $this->release($job, $by, $on, $data['override_reason'] ?? null),
            'surrender' => $job->fill(['bl_status' => 'surrendered', 'bl_surrendered_on' => $on]),
        };

        $job->save();
    }

    private function issue(Job $job, ?string $type, Carbon $on): void
    {
        if (! isset(self::TYPES[$type])) {
            throw new RuntimeException('Choose the type of bill issued.');
        }

        if (blank($job->hbl_awb_cn_no)) {
            throw new RuntimeException('Enter the house bill / airway bill number on the job first.');
        }

        $job->fill(['bl_type' => $type, 'bl_status' => 'issued', 'bl_issued_on' => $on]);
    }

    private function release(Job $job, User $by, Carbon $on, ?string $override): void
    {
        $unpaid = $this->holdsUntilPaid() ? $this->unpaid($job) : 0.0;

        if ($unpaid > 0) {
            if (blank($override)) {
                throw new RuntimeException('This bill is held: ' . number_format($unpaid, 2) . ' is still unpaid on this job. Someone who can finalise billing may release it with a written reason.');
            }

            if (! $by->hasPermission('invoices.finalise')) {
                throw new RuntimeException('Only someone who can finalise billing may release a bill that is held for payment.');
            }

            if (mb_strlen(trim($override)) < 10) {
                throw new RuntimeException('Give the reason for releasing a held bill in at least 10 characters.');
            }

            $job->bl_hold_override_reason = strip_tags(trim($override));
        }

        $job->fill(['bl_status' => 'released', 'bl_released_on' => $on, 'bl_released_by' => $by->id]);
    }

    /** @return array{unsurrendered: int, unreleased: int} counts for the bell, for the jobs this user may see */
    public function alerts(?User $user): array
    {
        $base = fn () => Job::query()->visibleTo($user)->where('operation_type', '!=', 'road')->whereNotIn('status', ['closed', 'cancelled']);

        return [
            // Cargo has landed but the original is still out: the carrier will not issue the delivery order.
            'unsurrendered' => $base()->where('shipment_type', 'import')->where('bl_type', 'original')->whereIn('bl_status', ['issued', 'released'])
                ->whereNotNull('discharge_on')->whereDate('discharge_on', '<=', today()->toDateString())->whereNull('do_date')->count(),
            // Issued days ago and still not handed over.
            'unreleased' => $base()->where('bl_status', 'issued')->whereNotNull('bl_issued_on')->whereDate('bl_issued_on', '<=', today()->subDays(3)->toDateString())->count(),
        ];
    }
}
