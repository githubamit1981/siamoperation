<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentType;
use App\Support\MasterRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Official documents (PAN, GST certificate, cancelled cheque, agreement, ...) kept against a Customer or
 * Vendor record itself, not against a job. Uses the same `documents` table and storage as job documents
 * (`DocumentController`), scoped here to the two master-data registers that opted in
 * (`MasterRegistry::find($master)['documents']`) and gated by that register's own permission group.
 */
class PartyDocumentController extends Controller
{
    /** Images and PDFs only, up to 200 MB. */
    private const ALLOWED = 'pdf,jpg,jpeg,png';

    private const MAX_KB = 200;

    public function store(Request $request, string $master, int $id): RedirectResponse
    {
        $config = $this->config($master);
        $this->authorize($config['permission'] . '.edit');

        $record = $config['model']::findOrFail($id);

        $data = $request->validate([
            'document_type_id' => ['required', 'exists:document_types,id'],
            'title' => ['nullable', 'string', 'max:191'],
            'file' => ['required', 'file', 'mimes:' . self::ALLOWED, 'max:' . self::MAX_KB],
            'expires_on' => ['nullable', 'date'],
        ]);

        $type = DocumentType::findOrFail($data['document_type_id']);
        abort_unless($type->for_parties, 422, 'That document type is not offered for customers or vendors.');

        $file = $request->file('file');

        // Each party keeps its own folder; the stored name is randomised so the original filename cannot be
        // used to guess a path (the file is served back only through download(), never a public URL).
        $path = $file->store("documents/parties/{$master}/{$record->id}", 'local');

        $version = Document::where('documentable_type', $config['model'])
            ->where('documentable_id', $record->id)
            ->where('document_type_id', $type->id)
            ->max('version') ?? 0;

        $record->documents()->create([
            'document_type_id' => $type->id,
            'title' => ($data['title'] ?? null) ?: $type->name,
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize(),
            'version' => $version + 1,
            'expires_on' => $data['expires_on'] ?? null,
            'uploaded_by' => $request->user()->id,
        ]);

        return redirect()->route('masters.edit', [$master, $record->id])->with('success', "{$type->name} uploaded.");
    }

    public function download(Request $request, string $master, int $id, Document $document): StreamedResponse
    {
        $config = $this->config($master);
        $this->authorize($config['permission'] . '.view');

        abort_unless($document->documentable_type === $config['model'] && $document->documentable_id === $id, 404);
        abort_unless(Storage::disk('local')->exists($document->file_path), 404, 'The stored file is missing.');

        // ?inline=1 opens the PDF or image in the browser (for the Preview button) instead of saving it.
        if ($request->boolean('inline')) {
            return Storage::disk('local')->response($document->file_path, $document->original_name, [
                'Content-Type' => $document->mime_type ?? 'application/octet-stream',
            ]);
        }

        return Storage::disk('local')->download($document->file_path, $document->original_name);
    }

    public function destroy(Request $request, string $master, int $id, Document $document): RedirectResponse
    {
        $config = $this->config($master);
        $this->authorize($config['permission'] . '.edit');

        abort_unless($document->documentable_type === $config['model'] && $document->documentable_id === $id, 404);

        // Soft-deleted so the audit trail survives; the stored file itself is removed.
        Storage::disk('local')->delete($document->file_path);
        $document->delete();

        return redirect()->route('masters.edit', [$master, $id])->with('success', 'Document removed.');
    }

    private function config(string $master): array
    {
        $config = MasterRegistry::find($master);

        abort_if(! $config || empty($config['documents']), 404, 'This master does not keep documents.');

        return $config;
    }
}
