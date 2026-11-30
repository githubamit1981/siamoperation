<?php

namespace App\Http\Controllers;

use App\Models\Job;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Documents the system can produce from a job's own data (`F-DOC-02`): the packing list and the cargo manifest.
 * (The LR, invoice, quotation and job cover sheet have their own screens.) Each opens on screen for checking and
 * downloads as a PDF. They print exactly what is recorded on the job and its vehicles, so blanks mean the data
 * has not been entered yet, and the sheet says so instead of guessing.
 */
class GeneratedDocumentController extends Controller
{
    public const KINDS = [
        'packing-list' => ['title' => 'Packing List', 'icon' => 'box-seam'],
        'cargo-manifest' => ['title' => 'Cargo Manifest', 'icon' => 'list-check'],
    ];

    public function show(Request $request, Job $job, string $kind): View
    {
        return view('documents.generated', $this->data($request, $job, $kind));
    }

    public function pdf(Request $request, Job $job, string $kind): Response
    {
        $data = $this->data($request, $job, $kind) + ['pdf' => true];

        $pdf = Pdf::loadView('documents.generated', $data)->setPaper('a4');
        $filename = self::KINDS[$kind]['title'] . ' ' . str_replace(['/', '\\'], '-', $job->job_no) . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($filename) : $pdf->download($filename);
    }

    private function data(Request $request, Job $job, string $kind): array
    {
        $this->authorize('documents.view');
        abort_unless(isset(self::KINDS[$kind]), 404);
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($job->id)->exists(), 404);

        $job->load([
            'billingEntity.state', 'customer', 'consignee', 'cargo', 'loadingPoint', 'deliveryPoint',
            'portOfLoading', 'portOfDischarge', 'jobInvoices',
            'vehicles' => fn ($q) => $q->whereNotIn('status', ['cancelled'])->orderBy('id'),
            'vehicles.transporter', 'vehicles.vehicleType',
        ]);

        return [
            'job' => $job,
            'kind' => $kind,
            'title' => self::KINDS[$kind]['title'],
            'entity' => $job->billingEntity,
            'vehicles' => $job->vehicles,
            'totals' => [
                'packages' => $job->vehicles->sum('no_of_packages'),
                'weight' => $job->vehicles->sum('weight'),
            ],
        ];
    }
}
