<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\JobBillingApproval;
use App\Services\Billing\LossApproval;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** Billing a loss-making job: staff ask, Admin approves or rejects, with a note either way. */
class BillingApprovalController extends Controller
{
    public function __construct(private LossApproval $approval)
    {
    }

    /** Admin's list: requests waiting, then recent decisions. */
    public function index(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        $with = ['job.customer:id,name', 'job.costSheet', 'requester:id,name', 'decider:id,name'];

        return view('billing-approvals.index', [
            'waiting' => JobBillingApproval::where('status', 'requested')->with($with)->oldest('id')->get(),
            'recent' => JobBillingApproval::where('status', '!=', 'requested')->with($with)->latest('decided_at')->latest('id')->limit(30)->get(),
        ]);
    }

    public function request(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('invoices.create');
        $this->visible($request, $job);
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], [], ['note' => 'reason']);

        try {
            $this->approval->request($job, $request->user(), $data['note']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Approval asked for. Admin will see it under Billing approvals.');
    }

    public function decide(Request $request, Job $job): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'max:500'],
        ], [], ['note' => 'note']);

        try {
            $this->approval->decide($job, $request->user(), $data['decision'] === 'approve', $data['note']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $data['decision'] === 'approve'
            ? "Billing {$job->job_no} at a loss approved. Its tax invoices can now be raised and issued."
            : "Billing {$job->job_no} at a loss rejected.");
    }

    private function visible(Request $request, Job $job): void
    {
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($job->id)->exists(), 404);
    }
}
