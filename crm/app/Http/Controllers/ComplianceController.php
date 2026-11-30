<?php

namespace App\Http\Controllers;

use App\Models\ComplianceException;
use App\Models\Job;
use App\Services\Compliance\ComplianceScreener;
use App\Services\Compliance\ComplianceSignOff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ComplianceController extends Controller
{
    public function __construct(private ComplianceScreener $screener)
    {
    }

    /** The exception register: every hit raised, and whether it was overridden. */
    public function index(Request $request): View
    {
        $this->authorize('compliance.view');

        $base = \App\Support\JobScope::apply(ComplianceException::query(), $request->user());

        $exceptions = (clone $base)
            ->with(['job.customer', 'approver'])
            ->when($request->filled('severity'), fn ($q) => $q->where('severity', $request->input('severity')))
            ->when($request->input('state') === 'overridden', fn ($q) => $q->where('was_overridden', true))
            ->when($request->input('state') === 'open', fn ($q) => $q->where('was_overridden', false))
            ->latest('id')
            ->paginate(\App\Support\Pager::size(25))
            ->withQueryString();

        return view('compliance.index', [
            'exceptions' => $exceptions,
            'stats' => [
                'blocks' => (clone $base)->where('severity', 'block')->count(),
                'warnings' => (clone $base)->where('severity', 'warning')->count(),
                'overridden' => (clone $base)->where('was_overridden', true)->count(),
            ],
        ]);
    }

    /** Re-screens a job on demand and shows what the gate finds now. */
    public function screen(Request $request, Job $job): View
    {
        $this->authorize('compliance.view');

        $findings = $this->screener->screen($job);
        $this->screener->record($job, $findings);

        return view('compliance.screen', [
            'job' => $job,
            'findings' => $findings,
            'blocked' => $findings->contains(fn ($f) => $f['severity'] === ComplianceScreener::SEVERITY_BLOCK),
            'exceptions' => $job->complianceExceptions()->with('approver')->get(),
            'signoff' => app(ComplianceSignOff::class)->status($job),
            'signoffRequired' => app(ComplianceSignOff::class)->required(),
            'signedBy' => $job->compliance_signed_off_by ? \App\Models\User::find($job->compliance_signed_off_by) : null,
        ]);
    }

    /** Confirms the compliance position before customs filing, or withdraws that confirmation. */
    public function signOff(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('compliance.approve');

        $signOff = app(ComplianceSignOff::class);

        if ($request->boolean('withdraw')) {
            $signOff->withdraw($job);

            return back()->with('success', 'Sign-off withdrawn. Customs details stay locked until it is given again.');
        }

        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        if ($reason = $signOff->refusal($job)) {
            return back()->with('error', $reason);
        }

        $signOff->signOff($job, $request->user(), $data['note'] ?? null);

        return back()->with('success', 'Compliance signed off. The Shipping Bill / Bill of Entry can now be entered.');
    }

    /**
     * Records an Admin override of a restricted finding. A hard block is never
     * overridable here — it has to be cleared by changing the flag itself.
     */
    public function override(Request $request, ComplianceException $exception): RedirectResponse
    {
        $this->authorize('compliance.approve');

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        if ($exception->severity === ComplianceScreener::SEVERITY_BLOCK) {
            return back()->with(
                'error',
                'A blocked party or cargo cannot be overridden. Change the flag on the master record if it is wrong.'
            );
        }

        $exception->update([
            'was_overridden' => true,
            'override_reason' => $data['reason'],
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        return back()->with('success', 'Override recorded against the compliance exception.');
    }
}
