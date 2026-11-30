<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\JobCostEstimate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Up-front cost estimate lines on a job, judged later against approved expenses. Added, corrected and removed here. */
class JobEstimateController extends Controller
{
    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('expenses.create');
        $this->authorizeVisibility($request, $job);

        $job->costEstimates()->create($this->validated($request) + ['created_by' => $request->user()->id]);

        return $this->back($job, 'Estimate Cost added.');
    }

    public function update(Request $request, JobCostEstimate $estimate): RedirectResponse
    {
        $this->authorize('expenses.edit');
        $this->authorizeVisibility($request, $estimate->job);

        $estimate->update($this->validated($request));

        return $this->back($estimate->job, 'Estimate Cost updated.');
    }

    public function destroy(Request $request, JobCostEstimate $estimate): RedirectResponse
    {
        $this->authorize('expenses.edit');

        $job = $estimate->job;
        $this->authorizeVisibility($request, $job);

        $estimate->delete();

        return $this->back($job, 'Estimate Cost removed.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'charge_head_id' => ['nullable', 'exists:charge_heads,id'],
            'description' => ['required', 'string', 'max:191'],
            'amount_inr' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
        ], [], ['amount_inr' => 'amount', 'charge_head_id' => 'charge head']);
    }

    private function back(Job $job, string $message): RedirectResponse
    {
        return redirect()->route('jobs.show', $job)->withFragment('cost-estimate')->with('success', $message);
    }

    private function authorizeVisibility(Request $request, Job $job): void
    {
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($job->id)->exists(), 404);
    }
}
