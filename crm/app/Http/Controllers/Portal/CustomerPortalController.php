<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\ScopesToCustomer;
use App\Models\CustomerUpload;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\LrRegister;
use App\Models\PortalQuery;
use App\Models\Receipt;
use App\Services\Mail\PortalMailer;
use App\Support\CustomerView;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A customer's own view: their shipments and where each truck, container or wagon is, their LRs, documents, issued
 * invoices and statement. Nothing internal is ever loaded here (no costs, transporter money, margins, notes or compliance):
 * what a customer may see goes through CustomerView, and every query starts from the signed-in account's own customer,
 * so a guessed id from another customer is simply not found.
 */
class CustomerPortalController extends Controller
{
    use ScopesToCustomer;

    public function home(Request $request): View
    {
        $customerId = $this->customerId($request);
        $jobs = $this->jobs($customerId);
        $invoices = $this->invoices($customerId);
        $today = Carbon::today();

        $open = (clone $jobs)->open()->with(['vehicles.milestones', 'invoices', 'loadingPoint', 'deliveryPoint'])->latest('job_date')->latest('id')->get();
        $open->each(fn (Job $job) => $job->vehicles->each->setRelation('job', $job));
        $moving = $open->flatMap->vehicles->whereNotIn('status', ['delivered', 'cancelled']);
        $delayed = $moving->filter(fn (JobVehicle $u) => CustomerView::isDelayed($u));
        $unpaid = (clone $invoices)->whereIn('status', ['issued', 'part_paid'])->get();
        $overdue = $unpaid->filter(fn (Invoice $i) => $i->due_date && $i->due_date->lt($today));
        $dueSoon = $unpaid->filter(fn (Invoice $i) => $i->due_date && $i->due_date->between($today, $today->copy()->addDays(7)));

        $deliveredThisMonth = JobVehicle::whereIn('job_id', (clone $jobs)->select('id'))->where('status', 'delivered')
            ->whereHas('milestones', fn ($m) => $m->where('code', 'unloading')->whereBetween('actual_date', [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()]))
            ->count();

        // What needs the customer's attention, most pressing first.
        $actions = collect();
        foreach (\App\Models\CustomerDocumentRequest::where('customer_id', $customerId)->where('status', 'open')->with('job:id,job_no')->orderByRaw('due_on is null')->orderBy('due_on')->get() as $r) {
            $actions->push(['tone' => $r->isOverdue() ? 'danger' : 'warning', 'icon' => 'file-earmark-arrow-up',
                'text' => "Please send \"{$r->title}\" for {$r->job?->job_no}" . ($r->due_on ? ' by ' . $r->due_on->format('d M') : ''), 'href' => route('portal.job', $r->job_id) . '#send-document']);
        }
        foreach (CustomerQuotationController::forCustomer($customerId)->where('status', 'sent')->where(fn ($w) => $w->whereNull('valid_until')->orWhere('valid_until', '>=', $today))->orderBy('valid_until')->get() as $q) {
            $actions->push(['tone' => 'info', 'icon' => 'file-earmark-text',
                'text' => "Quotation {$q->quotation_no} is waiting for your answer" . ($q->valid_until ? ' (valid until ' . $q->valid_until->format('d M') . ')' : ''), 'href' => route('portal.quotations', ['show' => 'waiting'])]);
        }
        foreach ($overdue as $i) {
            $actions->push(['tone' => 'danger', 'icon' => 'exclamation-octagon', 'text' => "Invoice {$i->invoice_no} is overdue (due " . $i->due_date->format('d M') . ')', 'href' => route('portal.invoices')]);
        }
        foreach ($dueSoon as $i) {
            $actions->push(['tone' => 'warning', 'icon' => 'calendar-event', 'text' => "Invoice {$i->invoice_no} is due on " . $i->due_date->format('d M'), 'href' => route('portal.invoices')]);
        }
        foreach ($delayed as $u) {
            $actions->push(['tone' => 'warning', 'icon' => 'hourglass-split', 'text' => "{$u->vehicle_no} on {$u->job->job_no} is behind schedule", 'href' => route('portal.job', $u->job_id)]);
        }
        foreach (PortalQuery::where('customer_id', $customerId)->where('status', 'answered')->latest('last_message_at')->limit(5)->get() as $q) {
            $actions->push(['tone' => 'info', 'icon' => 'chat-dots', 'text' => "We replied to your query {$q->reference()}: {$q->subject}", 'href' => route('portal.queries.show', $q)]);
        }
        foreach (CustomerUpload::where('customer_id', $customerId)->where('status', 'rejected')->where('reviewed_at', '>=', now()->subDays(14))->with('job')->get() as $u) {
            // A company (KYC) document is followed up on the profile, a shipment's on the shipment.
            $actions->push(['tone' => 'warning', 'icon' => 'file-earmark-x',
                'text' => "Your document \"{$u->title}\" " . ($u->job ? "for {$u->job->job_no} " : '') . "was not accepted: {$u->rejection_reason}",
                'href' => $u->job_id ? route('portal.job', $u->job_id) : route('profile.edit') . '#company-documents']);
        }
        foreach (\App\Models\PaymentAdvice::where('customer_id', $customerId)->where('status', 'rejected')->where('reviewed_at', '>=', now()->subDays(14))->get() as $p) {
            $actions->push(['tone' => 'warning', 'icon' => 'cash-coin', 'text' => "We could not match your payment {$p->reference_no}: {$p->rejection_reason}", 'href' => route('portal.invoices')]);
        }
        // Proof of delivery recorded in the last week.
        foreach (JobVehicle::whereIn('job_id', (clone $jobs)->select('id'))->where('pod_received_at', '>=', now()->subDays(7))->with('job:id,job_no')->latest('pod_received_at')->limit(5)->get() as $u) {
            $actions->push(['tone' => 'info', 'icon' => 'patch-check', 'text' => "Proof of delivery for {$u->vehicle_no} on {$u->job?->job_no} is available", 'href' => route('portal.job', $u->job_id)]);
        }

        return view('portal.customer.home', [
            'openJobs' => $open->count(),
            'vehiclesMoving' => $moving->count(),
            'delayedCount' => $delayed->count(),
            'deliveredThisMonth' => $deliveredThisMonth,
            'uploadsInReview' => CustomerUpload::where('customer_id', $customerId)->where('status', 'submitted')->count(),
            'outstanding' => $unpaid->sum(fn (Invoice $i) => $i->signedBalance()),
            'overdueAmount' => $overdue->sum(fn (Invoice $i) => $i->signedBalance()),
            'actions' => $actions->take(10),
            'live' => $open->take(6),
            // When nothing is moving, the latest shipments fill the space instead.
            'recentJobs' => $open->isEmpty() ? (clone $jobs)->with(['vehicles.milestones', 'invoices', 'loadingPoint', 'deliveryPoint'])->latest('job_date')->latest('id')->limit(6)->get() : collect(),
            'recentInvoices' => (clone $invoices)->latest('invoice_date')->latest('id')->limit(4)->get(),
            // The latest LRs are on the latest jobs: look among those, not across every job the customer ever had.
            'latestLrs' => LrRegister::whereIn('job_id', (clone $jobs)->latest('job_date')->latest('id')->limit(200)->pluck('id'))
                ->where('status', 'used')->latest('lr_date')->latest('id')->limit(4)->get(['id', 'lr_no', 'vehicle_no', 'lr_date']),
            'company' => \App\Models\BillingEntity::where('is_active', true)->orderBy('id')->first(),
            'manager' => \App\Models\Customer::with('accountManager:id,name,email,phone,designation_id', 'accountManager.designation')->find($customerId)?->accountManager,
            'quotationsWaiting' => CustomerQuotationController::forCustomer($customerId)->where('status', 'sent')->where(fn ($w) => $w->whereNull('valid_until')->orWhere('valid_until', '>=', $today))->count(),
        ]);
    }

    public function jobs_index(Request $request)
    {
        $jobs = $this->filteredJobs($request)->with(['vehicles.milestones', 'invoices', 'loadingPoint', 'deliveryPoint', 'consignee']);

        if ($request->input('export') === 'xlsx') {
            return $this->xlsx('My shipments ' . now()->format('Y-m-d') . '.xlsx',
                ['Job no', 'Date', 'Mode', 'Direction', 'From', 'To', 'Consignee', 'Your order no', 'Units', 'Weight', 'Packages', 'Stage'],
                $jobs->latest('job_date')->latest('id')->lazy()->map(fn (Job $j) => [
                    $j->job_no, $j->job_date, ucfirst($j->operation_type), ucfirst($j->shipment_type), $j->loadingPoint?->name, $j->deliveryPoint?->name,
                    $j->consignee?->name, $j->customer_order_no, $j->vehicles->where('status', '!=', 'cancelled')->count(),
                    $j->gross_weight ? (float) $j->gross_weight . ' ' . $j->weight_type : null, $j->no_of_packages, CustomerView::stageLabel($j),
                ]));
        }

        return view('portal.customer.jobs', [
            'jobs' => $jobs->latest('job_date')->latest('id')->paginate(\App\Support\Pager::size(15))->withQueryString(),
        ]);
    }

    public function job(Request $request, int $job): View
    {
        $found = $this->jobs($this->customerId($request))
            ->with(['vehicles.milestones', 'vehicles.vehicleType', 'tradeLane', 'loadingPoint', 'deliveryPoint', 'consignee', 'invoices', 'incoterm'])
            ->findOrFail($job);

        return view('portal.customer.job', [
            'job' => $found,
            // Only the LR fields a customer may see, keyed by the truck they belong to.
            'lrs' => LrRegister::where('job_id', $found->id)->where('status', 'used')->with('incoterm')->get()
                ->mapWithKeys(fn (LrRegister $lr) => [$lr->job_vehicle_id ?? 'lr-' . $lr->id => ['id' => $lr->id] + CustomerView::lr($lr)]),
            'documents' => Document::where('documentable_type', Job::class)->where('documentable_id', $found->id)
                ->where('is_customer_visible', true)->with('documentType')->latest('id')->get(),
            'invoices' => $this->invoices($this->customerId($request))->where('job_id', $found->id)->get(),
            'uploads' => CustomerUpload::where('job_id', $found->id)->where('customer_id', $this->customerId($request))->with('documentType')->latest('id')->get(),
            'queries' => PortalQuery::where('job_id', $found->id)->where('customer_id', $this->customerId($request))->latest('id')->get(),
            'documentTypes' => DocumentType::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'requests' => \App\Models\CustomerDocumentRequest::where('job_id', $found->id)->where('customer_id', $this->customerId($request))->where('status', 'open')->orderBy('due_on')->get(),
        ]);
    }

    /** The LR of one of the customer's trucks, as the same printed document staff issue (no transporter money is on it). */
    /**
     * Everything the customer may download for one shipment in a single ZIP: the shared documents, each LR and each
     * issued invoice. Built in a temporary file that is removed once sent.
     */
    public function zip(Request $request, int $job)
    {
        $customerId = $this->customerId($request);
        $found = $this->ownJob($request, $job);
        $safe = fn (string $name) => trim(preg_replace('/[^A-Za-z0-9 ._()-]+/', '-', $name), ' -') ?: 'file';

        $path = tempnam(sys_get_temp_dir(), 'shipment');
        $zip = new \ZipArchive();
        abort_unless($zip->open($path, \ZipArchive::OVERWRITE) === true, 500, 'Could not build the ZIP.');

        $used = [];
        $add = function (string $folder, string $name, string $content) use ($zip, &$used, $safe) {
            $entry = $folder . '/' . $safe($name);
            for ($i = 2; isset($used[$entry]); $i++) {
                $entry = $folder . '/' . pathinfo($safe($name), PATHINFO_FILENAME) . " ({$i})." . pathinfo($name, PATHINFO_EXTENSION);
            }
            $used[$entry] = true;
            $zip->addFromString($entry, $content);
        };

        $documents = \App\Models\Document::where('documentable_type', Job::class)->where('documentable_id', $found->id)->where('is_customer_visible', true)->get();
        foreach ($documents as $document) {
            if (\Illuminate\Support\Facades\Storage::disk('local')->exists($document->file_path)) {
                $add('Documents', $document->original_name ?: $document->title, \Illuminate\Support\Facades\Storage::disk('local')->get($document->file_path));
            }
        }

        foreach (LrRegister::where('job_id', $found->id)->where('status', 'used')->get() as $lr) {
            $add('LRs', 'LR ' . $lr->lr_no . '.pdf', Pdf::loadView('lr.print', $lr->printData('consignor'))->setPaper('a4', 'landscape')->output());
        }

        foreach ($this->invoices($customerId)->where('job_id', $found->id)->get() as $invoice) {
            $invoice->load(['customer.state', 'customer.country', 'billingEntity.state', 'billingEntity.bank', 'billingEntity.country', 'job', 'currency', 'lines']);
            $add('Invoices', 'Invoice ' . str_replace(['/', '\\'], '-', $invoice->invoice_no) . '.pdf', Pdf::loadView('invoices.print', ['invoice' => $invoice, 'pdf' => true])->setPaper('a4')->output());
        }

        if ($used === []) {
            $zip->close();
            @unlink($path);

            return back()->with('info', 'There is nothing to download for this shipment yet.');
        }

        $zip->close();

        return response()->download($path, 'Shipment ' . str_replace(['/', '\\'], '-', $found->job_no) . '.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function lrPdf(Request $request, int $lr)
    {
        $ownJobIds = $this->jobs($this->customerId($request))->select('id');
        $found = LrRegister::whereIn('job_id', $ownJobIds)->where('status', 'used')->findOrFail($lr);

        return Pdf::loadView('lr.print', $found->printData('consignor'))->setPaper('a4', 'landscape')
            ->download('LR ' . str_replace(['/', '\\'], '-', $found->lr_no) . '.pdf');
    }

    public function invoices_index(Request $request): View
    {
        $invoices = $this->invoices($this->customerId($request))
            ->with('job')
            ->latest('invoice_date')->latest('id')
            ->paginate(\App\Support\Pager::size(15))
            ->withQueryString();

        $customerId = $this->customerId($request);

        return view('portal.customer.invoices', [
            'invoices' => $invoices,
            // Payments they reported, newest first, with where each stands.
            'advices' => \App\Models\PaymentAdvice::where('customer_id', $customerId)->with('invoice:id,invoice_no')->latest('id')->limit(10)->get(),
            'unpaid' => $this->invoices($customerId)->whereIn('status', ['issued', 'part_paid'])->where('type', '!=', 'credit_note')->orderBy('invoice_date')->get(),
        ]);
    }

    public function invoicePdf(Request $request, int $invoice)
    {
        $found = $this->invoices($this->customerId($request))->findOrFail($invoice);
        $found->load(['customer.state', 'customer.country', 'billingEntity.state', 'billingEntity.bank', 'billingEntity.country', 'job', 'currency', 'lines']);

        return Pdf::loadView('invoices.print', ['invoice' => $found, 'pdf' => true])->setPaper('a4')
            ->download('Invoice ' . str_replace(['/', '\\'], '-', $found->invoice_no) . '.pdf');
    }

    /** The customer disputes an invoice; Finance is told and reminders pause until it is resolved. */
    public function dispute(Request $request, int $invoice, PortalMailer $mailer): RedirectResponse
    {
        $found = $this->invoices($this->customerId($request))->whereIn('type', ['tax', 'debit_note'])->findOrFail($invoice);

        if ($found->isDisputed()) {
            return back()->with('info', "Invoice {$found->invoice_no} is already under dispute.");
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $found->forceFill([
            'dispute_status' => 'open', 'dispute_reason' => strip_tags($data['reason']), 'disputed_at' => now(), 'disputed_by' => $request->user()->id,
            'dispute_resolution' => null, 'dispute_resolved_at' => null, 'dispute_resolved_by' => null,
        ])->save();

        $mailer->disputeRaised($found->load('customer'));

        return back()->with('success', "Your dispute on invoice {$found->invoice_no} has been sent to our accounts team. Payment reminders for it are paused until it is resolved.");
    }

    public function statement(Request $request)
    {
        $customerId = $this->customerId($request);

        // A statement for a period (this financial year unless chosen), opening with what was owed before it: a large
        // customer has tens of thousands of invoices, so the history before the period is totalled, not listed.
        $from = $request->date('from')?->toDateString()
            ?? (string) (\App\Models\FinancialYear::where('is_current', true)->value('starts_on') ?? now()->startOfYear()->toDateString());
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $issued = $this->invoices($customerId);
        $signedTotal = "CASE WHEN invoices.type = 'credit_note' THEN -invoices.grand_total_inr ELSE invoices.grand_total_inr END";
        $opening = (float) (clone $issued)->where('invoice_date', '<', $from)->sum(\Illuminate\Support\Facades\DB::raw($signedTotal))
            - (float) Receipt::where('customer_id', $customerId)->where('receipt_date', '<', $from)->sum('amount');

        $invoices = (clone $issued)->whereBetween('invoice_date', [$from, $to])->with('job:id,job_no')->orderBy('invoice_date')->orderBy('id')->get();
        $receipts = Receipt::where('customer_id', $customerId)->whereBetween('receipt_date', [$from, $to])->orderBy('receipt_date')->orderBy('id')->get();

        if ($request->input('export') === 'xlsx') {
            $rows = collect([[\Illuminate\Support\Carbon::parse($from), 'Opening balance', null, null, $opening >= 0 ? round($opening, 2) : null, $opening < 0 ? round(-$opening, 2) : null]])
                ->concat($invoices->map(fn (Invoice $i) => [$i->invoice_date, 'Invoice', $i->invoice_no, $i->job?->job_no, round($i->signed('grand_total_inr'), 2), null]))
                ->concat($receipts->map(fn (Receipt $r) => [$r->receipt_date, 'Payment', $r->receipt_no, $r->reference_no, null, round((float) $r->amount, 2)]))
                ->sortBy(fn ($row) => $row[0]?->timestamp ?? 0)->values();

            return $this->xlsx("Statement {$from} to {$to}.xlsx", ['Date', 'Entry', 'Number', 'Job / reference', 'Billed', 'Paid'], $rows);
        }

        return view('portal.customer.statement', [
            'customer' => $request->user()->customer,
            'invoices' => $invoices,
            'receipts' => $receipts,
            'from' => $from,
            'to' => $to,
            'opening' => round($opening, 2),
            'billed' => $invoices->sum(fn (Invoice $i) => $i->signed('grand_total_inr')),
            'received' => (float) $receipts->sum('amount'),
            // Everything still owed, whatever its date.
            'outstanding' => (float) (clone $issued)->whereIn('status', ['issued', 'part_paid'])->sum(\Illuminate\Support\Facades\DB::raw(Invoice::signedBalanceSql())),
        ]);
    }

    public function document(Request $request, int $document): StreamedResponse
    {
        $ownJobIds = $this->jobs($this->customerId($request))->select('id');

        $found = Document::where('documentable_type', Job::class)
            ->whereIn('documentable_id', $ownJobIds)
            ->where('is_customer_visible', true)
            ->findOrFail($document);

        // A row whose file has gone missing is a not-found, not a server error.
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($found->file_path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->download($found->file_path, $found->original_name);
    }

    /** The customer's requests for bookings, and the form to make a new one. */
    public function requests(Request $request): View
    {
        $customerId = $this->customerId($request);

        return view('portal.customer.requests', [
            'requests' => \App\Models\BookingRequest::query()->where('customer_id', $customerId)->with(['job', 'quotation', 'files'])->latest('id')->limit(15)->get(),
        ]);
    }

    public function storeRequest(Request $request): RedirectResponse
    {
        $customerId = $this->customerId($request);

        $data = $request->validate([
            // A booking (move this) or a quotation request (what would it cost); the volume they expect matters for a price.
            'kind' => ['nullable', 'in:booking,quote'],
            'expected_volume' => ['nullable', 'string', 'max:191'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'mimes:' . \App\Models\CustomerUpload::MIMES, 'max:' . \App\Models\CustomerUpload::MAX_KB],
            'operation_type' => ['required', 'in:' . implode(',', array_keys(Job::OPERATION_TYPES))],
            'shipment_type' => ['required', 'in:export,import,domestic'],
            'loading_point' => ['required', 'string', 'max:191'],
            'delivery_point' => ['required', 'string', 'max:191'],
            'cargo_description' => ['required', 'string', 'max:191'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'weight_type' => ['nullable', 'in:MTS,KGS'],
            'vehicles_needed' => ['nullable', 'integer', 'min:1', 'max:200'],
            'ready_on' => ['nullable', 'date', 'after_or_equal:today'],
            'contact_name' => ['nullable', 'string', 'max:191'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'files.max' => 'Attach up to 5 files.',
            'files.*.mimes' => 'Attach a PDF, a picture (JPG/PNG), an Excel or a Word file.',
            'files.*.max' => 'Each file can be up to 10 MB.',
        ]);

        // Free text from a customer is stored as plain text; the customer and requester come from the account, never the form.
        $clean = collect($data)->except('files')->map(fn ($v) => is_string($v) ? strip_tags($v) : $v)->all();

        $booking = \App\Models\BookingRequest::create($clean + [
            'customer_id' => $customerId, 'requested_by' => $request->user()->id, 'status' => 'new', 'kind' => $clean['kind'] ?? 'booking',
            'weight_type' => $clean['weight_type'] ?? 'MTS', 'vehicles_needed' => $clean['vehicles_needed'] ?? 1,
        ]);

        // Attached documents are kept privately and opened only through a permission check.
        foreach ($request->file('files', []) as $file) {
            $booking->files()->create([
                'file_path' => $file->store("portal/requests/{$booking->id}", 'local'), 'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(), 'size_bytes' => $file->getSize(), 'uploaded_by' => $request->user()->id,
            ]);
        }

        app(\App\Services\Mail\JobMailer::class)->bookingRequested($booking->load('customer'));

        return redirect()->route('portal.requests')->with('success', $booking->isQuote()
            ? 'Your quotation request has been sent. We will send you a quotation, or come back to you.'
            : 'Your request has been sent. We will confirm it as a booking, or come back to you.');
    }

    /**
     * The customer's own status-report choices, from their profile: on or off, daily or weekly (on a day), and up to five
     * addresses. These sit on the customer, so every login of the company shares them; staff see the same on the record.
     */
    public function statusReport(Request $request): RedirectResponse
    {
        $customer = \App\Models\Customer::findOrFail($this->customerId($request));

        $data = $request->validate([
            'subscribed' => ['nullable', 'boolean'],
            'frequency' => ['required', 'in:daily,weekly'],
            'weekday' => ['required_if:frequency,weekly', 'nullable', 'integer', 'between:1,7'],
            'recipients' => ['nullable', 'array', 'max:5'],
            'recipients.*' => ['nullable', 'email', 'max:191'],
        ], [
            'recipients.*.email' => 'Each address must be a valid email address.',
            'weekday.required_if' => 'Choose the day for the weekly report.',
        ]);

        $addresses = collect($data['recipients'] ?? [])->map(fn ($e) => mb_strtolower(trim((string) $e)))->filter()->unique()->values();

        if ($request->boolean('subscribed') && $addresses->isEmpty()) {
            return back()->withInput()->withErrors(['recipients' => 'Give at least one address to send the report to.']);
        }

        $customer->update([
            'dsr_daily' => $request->boolean('subscribed'),
            'dsr_frequency' => $data['frequency'],
            'dsr_weekday' => (int) ($data['weekday'] ?? $customer->dsr_weekday ?? 1),
            'dsr_email' => $addresses->first() ?? $customer->dsr_email,
            'dsr_recipients' => $addresses->slice(1)->implode(', ') ?: null,
        ]);

        return redirect()->to(route('profile.edit') . '#status-report')->with('success', $request->boolean('subscribed')
            ? 'Your status report is set: ' . ($data['frequency'] === 'weekly' ? 'every ' . \App\Models\Customer::WEEKDAYS[$customer->dsr_weekday] : 'every day') . ', to ' . $addresses->implode(', ') . '.'
            : 'The status report is switched off.');
    }

    /**
     * A renewed company (KYC) document from the profile: GST, PAN, IEC certificate and the like. It goes to staff for
     * review, like a shipment document; accepted, it is filed on the customer's record with the date it runs out.
     */
    public function companyDocument(Request $request): RedirectResponse
    {
        $customerId = $this->customerId($request);

        $data = $request->validate([
            'document_type_id' => ['required', \Illuminate\Validation\Rule::exists('document_types', 'id')->where('for_parties', true)->where('is_active', true)],
            'expires_on' => ['nullable', 'date', 'after:today'],
            'note' => ['nullable', 'string', 'max:500'],
            'file' => ['required', 'file', 'mimes:' . \App\Models\CustomerUpload::MIMES, 'max:' . \App\Models\CustomerUpload::MAX_KB],
        ], [
            'file.mimes' => 'Send a PDF, a picture (JPG/PNG), an Excel or a Word file.',
            'file.max' => 'The file is larger than 10 MB.',
            'expires_on.after' => 'The valid-till date must be in the future.',
        ]);

        $file = $request->file('file');
        $type = \App\Models\DocumentType::findOrFail($data['document_type_id']);

        $upload = \App\Models\CustomerUpload::create([
            'customer_id' => $customerId, 'job_id' => null, 'document_type_id' => $type->id, 'title' => $type->name,
            'note' => isset($data['note']) ? strip_tags($data['note']) : null, 'expires_on' => $data['expires_on'] ?? null,
            'file_path' => $file->store("portal/company/{$customerId}", 'local'), 'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(), 'size_bytes' => $file->getSize(), 'status' => 'submitted', 'uploaded_by' => $request->user()->id,
        ]);

        app(\App\Services\Mail\PortalMailer::class)->uploadReceived($upload->load('customer'));

        return redirect()->to(route('profile.edit') . '#company-documents')
            ->with('success', "Your {$type->name} has been sent to our team for review. You will see here when it is accepted.");
    }

    /** A document the customer attached to one of their own requests. */
    public function requestFile(Request $request, int $file): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $found = \App\Models\BookingRequestFile::whereHas('bookingRequest', fn ($q) => $q->where('customer_id', $this->customerId($request)))->findOrFail($file);
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($found->file_path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->download($found->file_path, $found->original_name);
    }

    /** The shipments list, filtered as the customer asked. */
    private function filteredJobs(Request $request)
    {
        $term = trim((string) $request->input('q'));

        return $this->jobs($this->customerId($request))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('job_no', 'like', "%{$term}%")
                ->orWhere('customer_order_no', 'like', "%{$term}%")
                ->orWhere('sb_no', 'like', "%{$term}%")
                ->orWhere('be_no', 'like', "%{$term}%")
                // A truck, container or wagon number, or an LR number.
                ->orWhereHas('vehicles', fn ($v) => $v->where('vehicle_no', 'like', "%{$term}%")->orWhere('lr_no', 'like', "%{$term}%"))))
            ->when($request->input('show') === 'open', fn ($q) => $q->open())
            ->when($request->input('show') === 'done', fn ($q) => $q->whereIn('status', ['delivered', 'docs_pending', 'billing_pending', 'billed', 'closed']))
            ->when($request->filled('mode'), fn ($q) => $q->where('operation_type', $request->input('mode')))
            ->when($request->filled('direction'), fn ($q) => $q->where('shipment_type', $request->input('direction')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('job_date', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('job_date', '<=', $request->input('to')));
    }
}
