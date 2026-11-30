<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Services\Jobs\DutyEstimator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Estimates the customs duty of an import from its HS code and value, and can carry the figure into the job's duty amount. */
class DutyEstimateController extends Controller
{
    public function __construct(private readonly DutyEstimator $duty)
    {
    }

    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('jobs.view');
        $this->guard($request, $job);

        $data = $request->validate([
            'freight_inr' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'insurance_inr' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'landing' => ['nullable', 'boolean'],
        ]);

        try {
            $estimate = $this->duty->estimate($job, (float) ($data['freight_inr'] ?? 0), (float) ($data['insurance_inr'] ?? 0), $request->boolean('landing'));
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->withInput()->with('duty_estimate', ['rate' => $estimate['rate']->only(['bcd_percent', 'sws_percent', 'cess_percent', 'igst_percent'])] + collect($estimate)->except('rate')->all());
    }

    public function apply(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('jobs.edit');
        $this->guard($request, $job);

        if ($job->duty_paid_on) {
            return back()->with('error', 'The duty has been paid already; the amount is not changed by an estimate.');
        }

        $data = $request->validate(['freight_inr' => ['nullable', 'numeric', 'min:0'], 'insurance_inr' => ['nullable', 'numeric', 'min:0'], 'landing' => ['nullable', 'boolean']]);

        try {
            $estimate = $this->duty->estimate($job, (float) ($data['freight_inr'] ?? 0), (float) ($data['insurance_inr'] ?? 0), $request->boolean('landing'));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $job->update(['duty_amount' => $estimate['total']]);

        return back()->with('success', 'Duty amount set to the estimate of ' . number_format($estimate['total'], 2) . '. Correct it when the bill of entry is assessed.');
    }

    private function guard(Request $request, Job $job): void
    {
        abort_if($request->user()->isOperationScoped() && ! in_array($job->operation_type, $request->user()->allowedOperationTypes(), true), 404);
    }
}
