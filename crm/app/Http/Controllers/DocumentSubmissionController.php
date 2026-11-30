<?php

namespace App\Http\Controllers;

use App\Models\DocumentSubmission;
use App\Models\DocumentType;
use App\Models\Job;
use App\Services\Billing\BillingGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tracks the originals for a job — which have come in, when they were sent on
 * and by what route. The five flagged `required_for_billing` are what the
 * billing gate checks.
 */
class DocumentSubmissionController extends Controller
{
    public function __construct(private BillingGate $gate)
    {
    }

    public function index(Request $request, Job $job): View
    {
        $this->authorize('documents.view');

        $job->load(['documentSubmissions.documentType', 'documents.documentType', 'vehicles', 'customer']);

        return view('documents.index', [
            'job' => $job,
            'gate' => $this->gate->check($job),
            'checklist' => app(\App\Services\Jobs\JobChecklist::class)->forJob($job),
            'countryRules' => $job->tradeLane?->destinationCountry?->ruleProfile,
            'destination' => $job->tradeLane?->destinationCountry,
            'certificates' => app(\App\Services\Compliance\CountryCertificates::class)->status($job),
            'documentTypes' => DocumentType::where('is_active', true)->orderBy('category')->orderBy('name')->get(),
            // Documents asked of the customer through their portal.
            'customerRequests' => \App\Models\CustomerDocumentRequest::where('job_id', $job->id)->with(['upload', 'requester'])->latest('id')->get(),
            'customerHasLogin' => $job->customer_id && \App\Services\Mail\PortalMailer::customerLogins((int) $job->customer_id)->isNotEmpty(),
        ]);
    }

    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('documents.create');

        $data = $request->validate([
            'document_type_id' => ['required', 'exists:document_types,id'],
            'job_vehicle_id' => ['nullable', 'exists:job_vehicles,id'],
            'state' => ['required', 'in:pending,received,sent,acknowledged'],
            'received_on' => ['nullable', 'date'],
            'sent_on' => ['nullable', 'date'],
            'sent_mode' => ['nullable', 'string', 'max:30'],
            'ho_received_on' => ['nullable', 'date'],
            'reference_no' => ['nullable', 'string', 'max:60'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $data['job_id'] = $job->id;

        // One row per document type per vehicle, updated as it progresses.
        DocumentSubmission::updateOrCreate(
            [
                'job_id' => $job->id,
                'document_type_id' => $data['document_type_id'],
                'job_vehicle_id' => $data['job_vehicle_id'] ?? null,
            ],
            $data
        );

        return back()->with('success', 'Document status recorded.');
    }

    /** One-tap "the original is in" from the checklist. */
    public function markReceived(Request $request, Job $job, DocumentType $documentType): RedirectResponse
    {
        $this->authorize('documents.edit');

        DocumentSubmission::updateOrCreate(
            ['job_id' => $job->id, 'document_type_id' => $documentType->id, 'job_vehicle_id' => null],
            ['state' => 'received', 'received_on' => now()->toDateString()]
        );

        $gate = $this->gate->check($job);

        return back()->with(
            'success',
            $gate['passed']
                ? "{$documentType->name} received. All required originals are now in — this job can be billed."
                : "{$documentType->name} received. " . count($gate['missing']) . ' still outstanding.'
        );
    }

    public function destroy(Request $request, DocumentSubmission $submission): RedirectResponse
    {
        $this->authorize('documents.delete');

        $jobId = $submission->job_id;
        $submission->delete();

        return redirect()->route('documents.index', $jobId)->with('success', 'Entry removed.');
    }
}
