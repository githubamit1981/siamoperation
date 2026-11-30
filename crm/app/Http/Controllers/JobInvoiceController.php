<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\JobInvoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The shipper's own commercial and tax invoice numbers for a job (`P2-JOB-06`): one job
 * can carry several, and they print on the job file cover sheet. These are references
 * typed in from the customer's paperwork, not invoices the company raises (see InvoiceController).
 */
class JobInvoiceController extends Controller
{
    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('jobs.edit');
        $this->authorizeVisibility($request, $job);

        abort_if($job->isClosed(), 403, 'A closed job cannot be edited.');

        $data = $request->validate([
            'type' => ['required', 'in:commercial,tax'],
            'invoice_no' => ['required', 'string', 'max:60'],
            'invoice_date' => ['nullable', 'date'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
        ]);

        // The same number twice on one job is a typing slip, not a second invoice.
        if ($job->jobInvoices()->where('type', $data['type'])->where('invoice_no', $data['invoice_no'])->exists()) {
            return back()->withInput()->with('error', "{$data['invoice_no']} is already recorded on this job.");
        }

        $job->jobInvoices()->create($data);

        return back()->with('success', "Invoice {$data['invoice_no']} recorded on the job.");
    }

    public function destroy(Request $request, JobInvoice $jobInvoice): RedirectResponse
    {
        $this->authorize('jobs.edit');

        $job = $jobInvoice->job;
        $this->authorizeVisibility($request, $job);

        abort_if($job->isClosed(), 403, 'A closed job cannot be edited.');

        $jobInvoice->delete();

        return back()->with('success', 'Invoice reference removed.');
    }

    /** Same visibility rule as the job screens: an operation-scoped user only reaches their own modes. */
    private function authorizeVisibility(Request $request, Job $job): void
    {
        $user = $request->user();

        abort_if(
            $user->isOperationScoped() && ! in_array($job->operation_type, $user->allowedOperationTypes(), true),
            403,
            'You are not permitted to work on this operation type.'
        );
    }
}
