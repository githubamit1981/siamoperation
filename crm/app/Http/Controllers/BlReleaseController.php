<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Services\Jobs\BlRelease;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Issue, release and surrender of a job's bill of lading or airway bill. */
class BlReleaseController extends Controller
{
    public function __construct(private readonly BlRelease $bills)
    {
    }

    public function step(Request $request, Job $job, string $step): RedirectResponse
    {
        $this->authorize('jobs.edit');
        abort_if($request->user()->isOperationScoped() && ! in_array($job->operation_type, $request->user()->allowedOperationTypes(), true), 404);

        $data = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(BlRelease::TYPES))],
            'on' => ['nullable', 'date'],
            'override_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->bills->step($job, $step, $request->user(), $data);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Bill marked ' . strtolower(BlRelease::STATES[BlRelease::STEPS[$step]]) . '.');
    }
}
