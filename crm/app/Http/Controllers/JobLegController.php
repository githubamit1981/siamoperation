<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Services\Jobs\JobLegs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Adds a leg (a linked job in another mode) to a job. */
class JobLegController extends Controller
{
    public function __construct(private readonly JobLegs $legs)
    {
    }

    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('jobs.create');
        $user = $request->user();

        // The user must be able to see the job they are adding to, and to work in the mode of the leg.
        abort_if($user->isOperationScoped() && ! in_array($job->operation_type, $user->allowedOperationTypes(), true), 404);

        $data = $request->validate([
            'operation_type' => ['required', Rule::in($user->isOperationScoped() ? $user->allowedOperationTypes() : ['road', 'sea', 'air', 'rail'])],
            'leg_label' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $leg = $this->legs->add($job, $data['operation_type'], $data['leg_label'] ?? null, $user);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('jobs.edit', $leg)->with('success', "Leg {$leg->job_no} created for {$job->job_no}. Check the ports and dates, then add its " . \App\Support\UnitLabels::title($leg->operation_type, true) . '.');
    }
}
