<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\ScopesToCustomer;
use App\Models\CustomerUpload;
use App\Models\PortalQuery;
use App\Models\PortalQueryMessage;
use App\Services\Mail\PortalMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What a customer sends us: documents on a shipment (reviewed by staff before they become job documents) and queries or
 * claims about a shipment, answered in a thread. Files are checked for type and size, renamed and kept on the private disk.
 */
class CustomerWorkController extends Controller
{
    use ScopesToCustomer;

    public function __construct(private PortalMailer $mailer)
    {
    }

    // ------------------------------------------------------------------------------------------------ payment advices

    /** "We have paid": amount, date, UTR and the transfer proof. Finance checks it against the bank. */
    public function reportPayment(Request $request): RedirectResponse
    {
        $customerId = $this->customerId($request);

        $data = $request->validate([
            'invoice_id' => ['nullable', 'integer'],
            'amount' => ['required', 'numeric', 'min:1', 'max:999999999'],
            'paid_on' => ['required', 'date', 'before_or_equal:today', 'after:' . now()->subYear()->toDateString()],
            'reference_no' => ['required', 'string', 'max:60'],
            'mode' => ['nullable', 'in:' . implode(',', \App\Models\PaymentAdvice::MODES)],
            'note' => ['nullable', 'string', 'max:500'],
            'file' => ['nullable', 'file', 'mimes:' . \App\Models\PaymentAdvice::MIMES, 'max:' . \App\Models\PaymentAdvice::MAX_KB],
        ], [
            'file.mimes' => 'Send the transfer proof as a PDF or a picture (JPG/PNG).',
            'file.max' => 'The file is larger than 5 MB.',
            'reference_no.required' => 'Enter the UTR or cheque number so we can find the payment.',
        ]);

        // Only one of this customer's own issued invoices, or none (a payment on account).
        $invoice = ! empty($data['invoice_id']) ? $this->invoices($customerId)->findOrFail($data['invoice_id']) : null;
        $file = $request->file('file');

        $advice = \App\Models\PaymentAdvice::create([
            'customer_id' => $customerId, 'invoice_id' => $invoice?->id, 'amount' => $data['amount'], 'paid_on' => $data['paid_on'],
            'reference_no' => strip_tags($data['reference_no']), 'mode' => $data['mode'] ?? null, 'note' => isset($data['note']) ? strip_tags($data['note']) : null,
            'file_path' => $file?->store('portal/payments/' . $customerId, 'local'), 'original_name' => $file?->getClientOriginalName(),
            'status' => 'submitted', 'submitted_by' => $request->user()->id,
        ]);

        $this->mailer->paymentAdvised($advice->load(['customer', 'invoice']));

        return back()->with('success', "Thank you. Your payment {$advice->reference_no} has been sent to our accounts team; you will see here once it is recorded.");
    }

    public function paymentFile(Request $request, int $advice): StreamedResponse
    {
        $found = \App\Models\PaymentAdvice::where('customer_id', $this->customerId($request))->whereNotNull('file_path')->findOrFail($advice);
        abort_unless(Storage::disk('local')->exists($found->file_path), 404);

        return Storage::disk('local')->download($found->file_path, $found->original_name);
    }

    // ------------------------------------------------------------------------------------------------ uploads

    public function upload(Request $request, int $job): RedirectResponse
    {
        $found = $this->ownJob($request, $job);

        $data = $request->validate([
            'request_id' => ['nullable', 'integer'],
            'document_type_id' => ['nullable', 'exists:document_types,id'],
            'title' => ['required', 'string', 'max:191'],
            'note' => ['nullable', 'string', 'max:500'],
            'file' => ['required', 'file', 'mimes:' . CustomerUpload::MIMES, 'max:' . CustomerUpload::MAX_KB],
        ], [
            'file.mimes' => 'Send a PDF, a picture (JPG/PNG), an Excel or a Word file.',
            'file.max' => 'The file is larger than 10 MB.',
        ]);

        $file = $request->file('file');

        // Sent in answer to something staff asked for: only an open request of this customer, on this shipment.
        $asked = ! empty($data['request_id'])
            ? \App\Models\CustomerDocumentRequest::where('customer_id', $this->customerId($request))->where('job_id', $found->id)->where('status', 'open')->findOrFail($data['request_id'])
            : null;

        $upload = CustomerUpload::create([
            'customer_id' => $this->customerId($request), 'job_id' => $found->id, 'customer_document_request_id' => $asked?->id,
            'document_type_id' => $data['document_type_id'] ?? $asked?->document_type_id,
            'title' => strip_tags($data['title']), 'note' => isset($data['note']) ? strip_tags($data['note']) : null,
            'file_path' => $file->store("portal/uploads/{$found->id}", 'local'), 'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(), 'size_bytes' => $file->getSize(), 'status' => 'submitted', 'uploaded_by' => $request->user()->id,
        ]);

        $asked?->update(['status' => 'received', 'customer_upload_id' => $upload->id, 'received_at' => now()]);

        $this->mailer->uploadReceived($upload->load(['customer', 'job']));

        return back()->with('success', "\"{$upload->title}\" has been sent to our team for review. You will see here when it is accepted.");
    }

    public function uploadFile(Request $request, int $upload): StreamedResponse
    {
        $found = CustomerUpload::where('customer_id', $this->customerId($request))->findOrFail($upload);
        abort_unless(Storage::disk('local')->exists($found->file_path), 404);

        return Storage::disk('local')->download($found->file_path, $found->original_name);
    }

    // ------------------------------------------------------------------------------------------------ queries

    public function queries(Request $request): View
    {
        return view('portal.customer.queries', [
            'queries' => PortalQuery::where('customer_id', $this->customerId($request))->with(['job', 'unit'])
                ->orderByRaw("CASE status WHEN 'answered' THEN 0 WHEN 'open' THEN 1 ELSE 2 END")->latest('last_message_at')
                ->paginate(\App\Support\Pager::size(15))->withQueryString(),
        ]);
    }

    public function newQuery(Request $request): View
    {
        $customerId = $this->customerId($request);
        $job = $request->filled('job') ? $this->ownJob($request, $request->integer('job'))->load('vehicles') : null;

        return view('portal.customer.query-new', [
            'job' => $job,
            'jobs' => $this->jobs($customerId)->latest('job_date')->latest('id')->limit(100)->get(['id', 'job_no', 'job_date']),
            'invoiceId' => $request->integer('invoice') ?: null,
        ]);
    }

    public function storeQuery(Request $request): RedirectResponse
    {
        $customerId = $this->customerId($request);

        $data = $request->validate([
            'job_id' => ['nullable', 'integer'],
            'job_vehicle_id' => ['nullable', 'integer'],
            'invoice_id' => ['nullable', 'integer'],
            'type' => ['required', 'in:' . implode(',', array_keys(PortalQuery::TYPES))],
            'subject' => ['required', 'string', 'max:191'],
            'body' => ['required', 'string', 'max:4000'],
            'attachment' => ['nullable', 'file', 'mimes:' . CustomerUpload::MIMES, 'max:' . CustomerUpload::MAX_KB],
        ]);

        // Whatever is referred to must be the customer's own.
        $job = ! empty($data['job_id']) ? $this->ownJob($request, (int) $data['job_id']) : null;
        $unitId = $job && ! empty($data['job_vehicle_id']) ? $job->vehicles()->whereKey($data['job_vehicle_id'])->value('id') : null;
        $invoiceId = ! empty($data['invoice_id']) ? $this->invoices($customerId)->whereKey($data['invoice_id'])->value('id') : null;

        [$query, $message] = DB::transaction(function () use ($request, $customerId, $data, $job, $unitId, $invoiceId) {
            $query = PortalQuery::create([
                'customer_id' => $customerId, 'job_id' => $job?->id, 'job_vehicle_id' => $unitId, 'invoice_id' => $invoiceId,
                'type' => $data['type'], 'subject' => strip_tags($data['subject']), 'status' => 'open',
                'raised_by' => $request->user()->id, 'last_message_at' => now(),
            ]);

            $message = $query->messages()->create([
                'user_id' => $request->user()->id, 'from_staff' => false, 'body' => strip_tags($data['body']),
            ] + $this->storeAttachment($request, "portal/queries/{$query->id}"));

            return [$query, $message];
        });

        $this->mailer->queryRaised($query->load(['customer', 'job']), $message);

        return redirect()->route('portal.queries.show', $query)->with('success', "Your {$query->typeLabel()} {$query->reference()} has been sent. We will reply here and by email.");
    }

    public function showQuery(Request $request, int $query): View
    {
        $found = PortalQuery::where('customer_id', $this->customerId($request))->with(['job', 'unit', 'invoice', 'messages.author'])->findOrFail($query);

        return view('portal.customer.query', ['query' => $found]);
    }

    public function reply(Request $request, int $query): RedirectResponse
    {
        $found = PortalQuery::where('customer_id', $this->customerId($request))->findOrFail($query);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
            'attachment' => ['nullable', 'file', 'mimes:' . CustomerUpload::MIMES, 'max:' . CustomerUpload::MAX_KB],
        ]);

        // Writing again reopens a closed or answered query: it is back with us.
        $message = DB::transaction(function () use ($request, $found, $data) {
            $message = $found->messages()->create([
                'user_id' => $request->user()->id, 'from_staff' => false, 'body' => strip_tags($data['body']),
            ] + $this->storeAttachment($request, "portal/queries/{$found->id}"));
            $found->update(['status' => 'open', 'last_message_at' => now(), 'closed_at' => null]);

            return $message;
        });

        $this->mailer->queryRaised($found->load(['customer', 'job']), $message);

        return back()->with('success', 'Your message has been sent.');
    }

    public function attachment(Request $request, int $message): StreamedResponse
    {
        $found = PortalQueryMessage::whereHas('portalQuery', fn ($q) => $q->where('customer_id', $this->customerId($request)))->findOrFail($message);
        abort_unless($found->attachment_path && Storage::disk('local')->exists($found->attachment_path), 404);

        return Storage::disk('local')->download($found->attachment_path, $found->attachment_name);
    }

    /** @return array<string, string> */
    private function storeAttachment(Request $request, string $folder): array
    {
        $file = $request->file('attachment');

        return $file ? ['attachment_path' => $file->store($folder, 'local'), 'attachment_name' => $file->getClientOriginalName()] : [];
    }
}
