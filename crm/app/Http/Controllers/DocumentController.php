<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Job;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * File storage for job documents (scope F-DOC-01, F-DOC-04, F-DOC-05).
 *
 * Uploads go to the private `local` disk, which sits outside the webroot, and
 * are only ever served back through an authorised controller action — a file
 * is never reachable by guessing a public URL.
 */
class DocumentController extends Controller
{
    private const ALLOWED = 'pdf,jpg,jpeg,png,doc,docx,xls,xlsx';

    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('documents.create');

        $data = $request->validate([
            'document_type_id' => ['required', 'exists:document_types,id'],
            'title' => ['nullable', 'string', 'max:191'],
            'file' => ['required', 'file', 'mimes:' . self::ALLOWED, 'max:200'],
            'expires_on' => ['nullable', 'date'],
            'is_original_received' => ['nullable', 'boolean'],
            'is_customer_visible' => ['nullable', 'boolean'],
        ]);

        $file = $request->file('file');
        $type = DocumentType::find($data['document_type_id']);

        // Each job keeps its own folder; the stored name is randomised so the
        // original filename cannot be used to guess a path.
        $path = $file->store("documents/jobs/{$job->id}", 'local');

        $version = Document::where('documentable_type', Job::class)
            ->where('documentable_id', $job->id)
            ->where('document_type_id', $type?->id)
            ->max('version') ?? 0;

        $job->documents()->create([
            'document_type_id' => $type?->id,
            'title' => $data['title'] ?: ($type?->name ?? $file->getClientOriginalName()),
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize(),
            'version' => $version + 1,
            'expires_on' => $data['expires_on'] ?? null,
            'is_original_received' => $request->boolean('is_original_received'),
            'is_customer_visible' => $request->boolean('is_customer_visible'),
            'uploaded_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Document uploaded.');
    }

    /** Streams a stored file back; the path itself is never exposed. */
    public function download(Request $request, Document $document): StreamedResponse
    {
        $this->authorize('documents.view');

        abort_unless(Storage::disk('local')->exists($document->file_path), 404, 'The stored file is missing.');

        return Storage::disk('local')->download($document->file_path, $document->original_name);
    }

    /** Bundles a job's whole document set into one archive (F-DOC-05). */
    public function downloadAll(Request $request, Job $job): StreamedResponse
    {
        $this->authorize('documents.export');

        $documents = $job->documents()->with('documentType')->get();

        abort_if($documents->isEmpty(), 404, 'This job has no stored documents.');

        $zipPath = storage_path("app/tmp-{$job->id}-" . uniqid() . '.zip');
        @mkdir(dirname($zipPath), 0775, true);

        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($documents as $document) {
            if (! Storage::disk('local')->exists($document->file_path)) {
                continue;
            }

            $folder = $document->documentType?->category ?: 'Other';
            $zip->addFromString(
                "{$folder}/{$document->original_name}",
                Storage::disk('local')->get($document->file_path)
            );
        }

        $zip->close();

        return response()->streamDownload(function () use ($zipPath) {
            readfile($zipPath);
            @unlink($zipPath);
        }, str_replace('/', '-', $job->job_no) . '-documents.zip');
    }

    public function destroy(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('documents.delete');

        // The row is soft-deleted so the audit trail survives; the file goes.
        Storage::disk('local')->delete($document->file_path);
        $document->delete();

        return back()->with('success', 'Document removed.');
    }

    /** Documents that have expired or are about to, across all jobs (F-DOC-04). */
    public function expiring(Request $request): View
    {
        $this->authorize('documents.view');

        $documents = Document::whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', now()->addDays(60))
            ->with(['documentType', 'documentable'])
            ->orderBy('expires_on')
            ->paginate(\App\Support\Pager::size(30))
            ->withQueryString();

        return view('documents.expiring', compact('documents'));
    }
}
