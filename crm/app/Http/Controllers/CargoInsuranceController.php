<?php

namespace App\Http\Controllers;

use App\Models\CargoInsurance;
use App\Models\Job;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Marine cargo insurance policies on a job. */
class CargoInsuranceController extends Controller
{
    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('jobs.edit');
        $this->guard($request, $job);

        $data = $request->validate([
            'insurer' => ['required', 'string', 'max:191'],
            'policy_no' => ['required', 'string', 'max:80'],
            'clauses' => ['nullable', 'string', 'max:191'],
            'sum_insured' => ['required', 'numeric', 'gt:0', 'max:99999999999'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'premium' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'covered_from' => ['nullable', 'date'],
            'covered_to' => ['nullable', 'date', 'after_or_equal:covered_from'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $data['remarks'] = isset($data['remarks']) ? strip_tags($data['remarks']) : null;
        CargoInsurance::create($data + ['job_id' => $job->id, 'created_by' => $request->user()->id]);

        return back()->with('success', 'Insurance policy recorded.');
    }

    public function destroy(Request $request, Job $job, CargoInsurance $insurance): RedirectResponse
    {
        $this->authorize('jobs.edit');
        $this->guard($request, $job);
        abort_unless($insurance->job_id === $job->id, 404);

        $insurance->delete();

        return back()->with('success', 'Insurance policy removed.');
    }

    private function guard(Request $request, Job $job): void
    {
        abort_if($request->user()->isOperationScoped() && ! in_array($job->operation_type, $request->user()->allowedOperationTypes(), true), 404);
    }
}
