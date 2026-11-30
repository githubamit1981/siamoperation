<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Services\Documents\JobDocuments;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Prints, or downloads as PDF, a shipping document filled from a job (packing list, shipping instruction, and so on). */
class JobDocumentController extends Controller
{
    public function __construct(private readonly JobDocuments $documents)
    {
    }

    public function show(Request $request, Job $job, string $document): View|\Illuminate\Http\Response
    {
        $this->authorize('jobs.view');
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($job->id)->exists(), 403);
        abort_unless($this->documents->isAvailable($job, $document), 404, 'That document does not apply to this job.');

        $job->load([
            'customer', 'consignee', 'billingEntity.bank', 'loadingPoint', 'deliveryPoint', 'portOfLoading', 'portOfDischarge', 'cargo', 'currency',
            'incoterm', 'agent', 'coloader', 'vehicles' => fn ($q) => $q->where('status', '!=', 'cancelled'),
        ]);

        $data = ['job' => $job, 'units' => $job->vehicles, 'entity' => $job->billingEntity, 'label' => $this->documents->available($job)[$document], 'terms' => $this->documents->freightTerms($job)];

        if ($request->boolean('pdf')) {
            return Pdf::loadView("job-documents.{$document}", $data + ['pdf' => true])->setPaper('a4')->download(str_replace('/', '-', $job->job_no) . ' ' . $data['label'] . '.pdf');
        }

        return view("job-documents.{$document}", $data);
    }
}
