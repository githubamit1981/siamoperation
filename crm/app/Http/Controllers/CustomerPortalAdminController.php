<?php

namespace App\Http\Controllers;

use App\Models\CustomerSignup;
use App\Models\CustomerUpload;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\PortalQuery;
use App\Services\Mail\PortalMailer;
use App\Services\Portal\CustomerSignups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff side of the customer portal: approving sign-ups, answering queries and claims, reviewing documents customers
 * send, and resolving invoice disputes.
 */
class CustomerPortalAdminController extends Controller
{
    public function __construct(private PortalMailer $mailer)
    {
    }

    // ------------------------------------------------------------------------------------------------ sign-ups

    public function signups(Request $request): View
    {
        $this->authorize('customer_portal.view');

        $status = $request->input('status', CustomerSignup::PENDING);

        return view('customer-portal.signups', [
            'signups' => CustomerSignup::query()->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(\App\Support\Pager::size(25))->withQueryString(),
            'status' => $status,
            'counts' => $this->counts(),
        ]);
    }

    public function signup(CustomerSignup $signup): View
    {
        $this->authorize('customer_portal.view');

        $existing = $signup->existingCustomer();
        $domain = fn (?string $email) => $email && str_contains($email, '@') ? strtolower(substr(strrchr($email, '@'), 1)) : null;

        return view('customer-portal.signup', [
            'signup' => $signup->load(['state', 'customer', 'decidedBy']),
            'existing' => $existing,
            // The logins the customer already has, and whether a place is left for this person.
            'existingLogins' => $existing ? $existing->portalLogins()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']) : collect(),
            'loginsFull' => $existing && ! \App\Services\Portal\PortalLogins::hasRoom($existing),
            // What approving would hand over, so the approver weighs it.
            'exposure' => $existing ? [
                'jobs' => Job::where('customer_id', $existing->id)->count(),
                'outstanding' => (float) Invoice::where('customer_id', $existing->id)->whereIn('status', ['issued', 'part_paid'])->get()->sum(fn ($i) => $i->signedBalance()),
            ] : null,
            'domainMatches' => $existing && $domain($existing->email) ? $domain($existing->email) === $domain($signup->email) : null,
            'counts' => $this->counts(),
        ]);
    }

    public function approve(Request $request, CustomerSignup $signup, CustomerSignups $signups): RedirectResponse
    {
        $this->authorize('customer_portal.approve');

        try {
            $user = $signups->approve($signup, $request->user(), $request->boolean('confirmed_representative'));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('customer-portal.signups')
            ->with('success', "Approved. {$user->name} can now sign in for {$signup->fresh()->customer?->name}; they have been emailed.");
    }

    public function reject(Request $request, CustomerSignup $signup, CustomerSignups $signups): RedirectResponse
    {
        $this->authorize('customer_portal.approve');

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $signups->reject($signup, $request->user(), $data['reason']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('customer-portal.signups')->with('success', "Request from {$signup->company_name} rejected; they have been emailed the reason.");
    }

    public function kyc(CustomerSignup $signup, string $file): StreamedResponse
    {
        $this->authorize('customer_portal.view');
        abort_unless(in_array($file, ['gst_certificate', 'pan_card'], true), 404);

        $path = $signup->{$file . '_path'};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $signup->{$file . '_name'});
    }

    // ------------------------------------------------------------------------------------------------ queries

    public function queries(Request $request): View
    {
        $this->authorize('customer_portal.view');

        $status = $request->input('status', 'open');

        return view('customer-portal.queries', [
            'queries' => PortalQuery::query()->with(['customer', 'job', 'unit'])
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->orderByDesc('last_message_at')->paginate(\App\Support\Pager::size(25))->withQueryString(),
            'status' => $status,
            'counts' => $this->counts(),
        ]);
    }

    public function showQuery(PortalQuery $query): View
    {
        $this->authorize('customer_portal.view');

        return view('customer-portal.query', [
            'query' => $query->load(['customer', 'job', 'unit', 'invoice', 'messages.author', 'raisedBy']),
            'counts' => $this->counts(),
        ]);
    }

    public function reply(Request $request, PortalQuery $query): RedirectResponse
    {
        $this->authorize('customer_portal.edit');

        $data = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
            'close' => ['nullable', 'boolean'],
            'attachment' => ['nullable', 'file', 'mimes:' . CustomerUpload::MIMES, 'max:' . CustomerUpload::MAX_KB],
        ]);

        $message = DB::transaction(function () use ($request, $query, $data) {
            $message = $query->messages()->create([
                'user_id' => $request->user()->id, 'from_staff' => true, 'body' => $data['body'],
            ] + $this->attachment($request, "portal/queries/{$query->id}"));

            $close = $request->boolean('close');
            $query->update(['status' => $close ? 'closed' : 'answered', 'last_message_at' => now(), 'closed_at' => $close ? now() : null]);

            return $message;
        });

        $this->mailer->queryAnswered($query->fresh(['customer', 'job']), $message);

        return back()->with('success', 'Reply sent to the customer' . ($request->boolean('close') ? ' and the query closed.' : '.'));
    }

    public function close(PortalQuery $query): RedirectResponse
    {
        $this->authorize('customer_portal.edit');

        $query->update(['status' => 'closed', 'closed_at' => now()]);

        return back()->with('success', $query->reference() . ' closed.');
    }

    public function queryAttachment(\App\Models\PortalQueryMessage $message): StreamedResponse
    {
        $this->authorize('customer_portal.view');
        abort_unless($message->attachment_path && Storage::disk('local')->exists($message->attachment_path), 404);

        return Storage::disk('local')->download($message->attachment_path, $message->attachment_name);
    }

    // ------------------------------------------------------------------------------------------------ uploads

    public function uploads(Request $request): View
    {
        $this->authorize('customer_portal.view');

        $status = $request->input('status', 'submitted');

        return view('customer-portal.uploads', [
            'uploads' => CustomerUpload::query()->with(['customer', 'job', 'documentType', 'uploadedBy', 'reviewedBy'])
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(\App\Support\Pager::size(25))->withQueryString(),
            'status' => $status,
            'counts' => $this->counts(),
        ]);
    }

    public function uploadFile(CustomerUpload $upload): StreamedResponse
    {
        $this->authorize('customer_portal.view');
        abort_unless(Storage::disk('local')->exists($upload->file_path), 404);

        return Storage::disk('local')->download($upload->file_path, $upload->original_name);
    }

    /** Accepting files the upload as a job document, visible to the customer, and ticks it on the job's checklist. */
    public function accept(Request $request, CustomerUpload $upload): RedirectResponse
    {
        $this->authorize('customer_portal.edit');
        abort_unless($upload->status === 'submitted', 422, 'This document has already been reviewed.');

        // A company (KYC) document is filed on the customer's own record, as the next version of its type.
        if ($upload->isCompanyDocument()) {
            DB::transaction(function () use ($request, $upload) {
                $customer = $upload->customer;
                $document = $customer->documents()->create([
                    'document_type_id' => $upload->document_type_id,
                    'title' => $upload->title . ' (from customer)',
                    'file_path' => $upload->file_path,
                    'original_name' => $upload->original_name,
                    'mime_type' => $upload->mime_type,
                    'size_bytes' => $upload->size_bytes,
                    'expires_on' => $upload->expires_on,
                    'version' => (Document::where('documentable_type', \App\Models\Customer::class)->where('documentable_id', $customer->id)->where('document_type_id', $upload->document_type_id)->max('version') ?? 0) + 1,
                    'is_original_received' => false,
                    'is_customer_visible' => true,
                    'uploaded_by' => $upload->uploaded_by,
                ]);

                $upload->update(['status' => 'accepted', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'document_id' => $document->id]);
            });

            $this->mailer->uploadReviewed($upload->fresh());

            return back()->with('success', "{$upload->title} accepted and filed on {$upload->customer?->name}'s record.");
        }

        DB::transaction(function () use ($request, $upload) {
            $job = $upload->job;
            $document = $job->documents()->create([
                'document_type_id' => $upload->document_type_id,
                'title' => $upload->title . ' (from customer)',
                'file_path' => $upload->file_path,
                'original_name' => $upload->original_name,
                'mime_type' => $upload->mime_type,
                'size_bytes' => $upload->size_bytes,
                'version' => (Document::where('documentable_type', Job::class)->where('documentable_id', $job->id)->where('document_type_id', $upload->document_type_id)->max('version') ?? 0) + 1,
                'is_original_received' => false,
                'is_customer_visible' => true,
                'uploaded_by' => $upload->uploaded_by,
            ]);

            if ($upload->document_type_id) {
                $job->documentSubmissions()->firstOrCreate(
                    ['document_type_id' => $upload->document_type_id, 'job_vehicle_id' => null],
                    ['state' => 'received', 'received_on' => now()->toDateString()]
                );
            }

            $upload->update(['status' => 'accepted', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'document_id' => $document->id]);
        });

        $this->mailer->uploadReviewed($upload->fresh(['job']));

        return back()->with('success', "{$upload->title} accepted and filed on {$upload->job?->job_no}.");
    }

    public function rejectUpload(Request $request, CustomerUpload $upload): RedirectResponse
    {
        $this->authorize('customer_portal.edit');
        abort_unless($upload->status === 'submitted', 422, 'This document has already been reviewed.');

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $upload->update(['status' => 'rejected', 'rejection_reason' => $data['reason'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

        // If it answered something we asked for, the request is open again until a right one comes in.
        \App\Models\CustomerDocumentRequest::where('customer_upload_id', $upload->id)->where('status', 'received')
            ->update(['status' => 'open', 'customer_upload_id' => null, 'received_at' => null]);
        $this->mailer->uploadReviewed($upload->fresh(['job']));

        return back()->with('success', "{$upload->title} rejected; the customer has been told why.");
    }

    // ------------------------------------------------------------------------------------------------ disputes

    public function disputes(Request $request): View
    {
        $this->authorize('customer_portal.view');

        $status = $request->input('status', 'open');

        return view('customer-portal.disputes', [
            'invoices' => Invoice::query()->with(['customer', 'job'])->whereNotNull('dispute_status')
                ->when($status !== 'all', fn ($q) => $q->where('dispute_status', $status))
                ->latest('disputed_at')->paginate(\App\Support\Pager::size(25))->withQueryString(),
            'status' => $status,
            'counts' => $this->counts(),
        ]);
    }

    public function resolveDispute(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('customer_portal.edit');
        abort_unless($invoice->isDisputed(), 422, 'This invoice has no open dispute.');

        $data = $request->validate([
            'decision' => ['required', 'in:accepted,rejected'],
            'resolution' => ['required', 'string', 'max:1000'],
        ]);

        $invoice->forceFill([
            'dispute_status' => $data['decision'], 'dispute_resolution' => $data['resolution'],
            'dispute_resolved_at' => now(), 'dispute_resolved_by' => $request->user()->id,
        ])->save();

        $this->mailer->disputeResolved($invoice);

        return back()->with('success', "Dispute on {$invoice->invoice_no} " . ($data['decision'] === 'accepted' ? 'accepted' : 'rejected') . '; the customer has been told.'
            . ($data['decision'] === 'accepted' ? ' Raise a credit note from the invoice if the amount changes.' : ''));
    }

    // ------------------------------------------------------------------------------------------------ helpers

    /** @return array<string, int> */
    /** What is waiting on staff in each tab. */
    public static function counts(): array
    {
        return [
            'signups' => CustomerSignup::where('status', CustomerSignup::PENDING)->count(),
            'queries' => PortalQuery::where('status', 'open')->count(),
            'uploads' => CustomerUpload::where('status', 'submitted')->count(),
            'disputes' => Invoice::where('dispute_status', 'open')->count(),
            'payments' => \App\Models\PaymentAdvice::where('status', 'submitted')->count(),
        ];
    }

    /** @return array<string, string> */
    private function attachment(Request $request, string $folder): array
    {
        $file = $request->file('attachment');

        return $file ? ['attachment_path' => $file->store($folder, 'local'), 'attachment_name' => $file->getClientOriginalName()] : [];
    }
}
