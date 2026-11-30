<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Services\Jobs\ImportClearance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The clearance stages, port free time and duty of an import job. */
class ImportClearanceController extends Controller
{
    public function __construct(private readonly ImportClearance $clearance)
    {
    }

    public function update(Request $request, Job $job): RedirectResponse
    {
        $this->guard($request, $job);

        $data = $request->validate([
            'shipping_line_id' => ['nullable', 'exists:vendors,id'],
            'igm_no' => ['nullable', 'string', 'max:60'],
            'igm_date' => ['nullable', 'date'],
            'discharge_on' => ['nullable', 'date'],
            'duty_amount' => ['nullable', 'numeric', 'min:0'],
            'duty_paid_on' => ['nullable', 'date'],
            'examination_on' => ['nullable', 'date'],
            'out_of_charge_on' => ['nullable', 'date'],
            'do_no' => ['nullable', 'string', 'max:60'],
            'do_date' => ['nullable', 'date'],
            'cfs_name' => ['nullable', 'string', 'max:191'],
            'cfs_in_on' => ['nullable', 'date'],
            'cfs_out_on' => ['nullable', 'date', 'after_or_equal:discharge_on'],
            'port_free_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'demurrage_per_day' => ['nullable', 'numeric', 'min:0'],
        ]);

        $job->fill($data);

        // Free days and the daily rate come from the shipping line's rule unless somebody typed their own.
        $filled = false;

        if ($job->shipping_line_id && ($job->port_free_days === null || $job->demurrage_per_day === null) && $rule = $this->clearance->ruleFor($job)) {
            $job->port_free_days ??= $rule->free_days;
            $job->demurrage_per_day ??= $rule->rate_per_day;
            $filled = true;
        }

        $job->save();

        return back()->with('success', 'Clearance details saved.' . ($filled ? ' Free days and the daily rate were filled in from the shipping line\'s rule.' : ''));
    }

    public function bookDuty(Request $request, Job $job): RedirectResponse
    {
        $this->guard($request, $job);
        $this->authorize('expenses.create');

        $expense = $this->clearance->bookDuty($job, $request->user());

        return back()->with($expense ? 'success' : 'error', $expense
            ? 'Duty booked as an expense of ' . number_format((float) $job->duty_amount, 2) . ', to be billed to the customer at cost once approved.'
            : 'There is no duty to book: enter the duty amount first, or it was booked already.');
    }

    private function guard(Request $request, Job $job): void
    {
        $this->authorize('jobs.edit');
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($job->id)->exists(), 403);
        abort_unless($job->shipment_type === 'import' && ! $job->isLeg(), 404, 'Clearance stages belong to the main import job, not to a leg.');
    }
}
