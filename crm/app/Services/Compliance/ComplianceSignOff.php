<?php

namespace App\Services\Compliance;

use App\Models\ComplianceException;
use App\Models\Job;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The compliance sign-off before customs filing (`F-CMP-06`).
 *
 * Before a Shipping Bill or Bill of Entry number goes on a job, someone with the right to approve compliance
 * confirms the screening result. A blocked party or cargo can never be signed off. A restricted finding must
 * have an Admin override on record first, so the sign-off is always the last step, never a way around one.
 */
class ComplianceSignOff
{
    public function __construct(private ComplianceScreener $screener, private CountryCertificates $certificates)
    {
    }

    public function required(): bool
    {
        return (bool) Setting::get('compliance.signoff_before_filing', true);
    }

    /**
     * @return array{blocks: Collection, open: Collection, missing_certificates: array<int,string>, ready: bool, signed: bool}
     */
    public function status(Job $job): array
    {
        $findings = $this->screener->screen($job);
        $overridden = ComplianceException::where('job_id', $job->id)->where('was_overridden', true)->pluck('rule_code')->flip();

        $blocks = $findings->where('severity', ComplianceScreener::SEVERITY_BLOCK)->values();
        $open = $findings->where('severity', ComplianceScreener::SEVERITY_WARNING)
            ->reject(fn ($f) => $overridden->has($f['rule_code']))
            ->values();

        $missing = $this->certificates->missing($job);

        return [
            'blocks' => $blocks,
            'open' => $open,
            'missing_certificates' => $missing,
            'ready' => $blocks->isEmpty() && $open->isEmpty() && $missing === [],
            'signed' => $job->compliance_signed_off_at !== null,
        ];
    }

    /** @return null|string why the sign-off cannot be given, or null when it can */
    public function refusal(Job $job): ?string
    {
        $status = $this->status($job);

        return match (true) {
            $status['blocks']->isNotEmpty() => 'A blocked party or cargo is on this job, so it cannot be signed off.',
            $status['open']->isNotEmpty() => $status['open']->count() . ' restricted finding(s) still need an Admin override with a reason before sign-off.',
            $status['missing_certificates'] !== [] => 'The destination country requires certificates that are not in hand yet: ' . implode(', ', $status['missing_certificates']) . '.',
            default => null,
        };
    }

    public function signOff(Job $job, User $user, ?string $note = null): void
    {
        $job->forceFill([
            'compliance_signed_off_at' => now(),
            'compliance_signed_off_by' => $user->id,
            'compliance_signoff_note' => $note,
        ])->save();

        app(\App\Services\Mail\JobMailer::class)->complianceSignedOff($job, $user, $note);
    }

    public function withdraw(Job $job): void
    {
        $job->forceFill(['compliance_signed_off_at' => null, 'compliance_signed_off_by' => null, 'compliance_signoff_note' => null])->save();
    }

    /**
     * Whether the customs filing reference on this job may be entered or changed now.
     * Returns a reason when it may not; null when it is fine.
     */
    public function filingBlock(Job $job): ?string
    {
        // Certificates the destination country demands are checked every time and cannot be switched off:
        // a Shipping Bill or Bill of Entry filed without them is refused at the other end.
        if ($missing = $this->certificates->missing($job)) {
            return 'Customs details cannot be entered until the certificates the destination country requires are in hand: ' . implode(', ', $missing) . '. Mark them received or upload them on the Documents screen.';
        }

        if (! $this->required()) {
            return null;
        }

        if ($this->screener->hasBlocker($job)) {
            return 'Customs details cannot be entered: a blocked party or cargo is on this job.';
        }

        return $job->compliance_signed_off_at === null
            ? 'Compliance must be signed off before the Shipping Bill / Bill of Entry is entered. Open the Compliance screen and sign off first.'
            : null;
    }
}
