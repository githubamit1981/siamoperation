<?php

namespace App\Http\Controllers;

use App\Models\BillingEntity;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Job;
use App\Services\Billing\BillingGate;
use App\Services\Billing\InvoiceBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class InvoiceController extends Controller
{
    public function __construct(
        private InvoiceBuilder $builder,
        private BillingGate $gate
    ) {
    }

    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorize('invoices.view');

        $base = Invoice::query()
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('bill_type'), fn ($q) => $q->where('invoice_category_id', $request->integer('bill_type')));

        $filtered = (clone $base)
            ->with(['customer', 'job', 'billingEntity', 'currency', 'category'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = trim($request->input('q'));

                // Invoice and job numbers from the start, the customer's name anywhere (see Search).
                $customerIds = \App\Support\Search::customerIds($term);
                $jobIds = \App\Support\Search::jobNoIds($term);
                $query->where(fn ($q) => $q->where('invoice_no', 'like', \App\Support\Search::prefix($term))
                    ->orWhereIn('customer_id', $customerIds)
                    ->orWhereIn('job_id', $jobIds));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->input('customer_id')))
            ->latest('invoice_date')
            ->latest('id');

        // The whole filtered list, not just this page.
        if (\App\Support\Spreadsheet::wanted($request)) {
            $this->authorize('invoices.export');

            return \App\Support\Spreadsheet::download('invoices-' . now()->format('Y-m-d'), [
                'Invoice no', 'Date', 'Type', 'Bill type', 'Status', 'Customer', 'Job', 'Billing entity', 'Currency',
                'Before GST', 'CGST', 'SGST', 'IGST', 'Total', 'Total (INR)', 'Received', 'Due date',
            ], $filtered->lazy(500), fn (Invoice $i) => [
                str_starts_with($i->invoice_no, 'DRAFT-') ? 'Draft' : $i->invoice_no, $i->invoice_date, \Illuminate\Support\Str::headline($i->type),
                $i->category?->name, \Illuminate\Support\Str::headline($i->status), $i->customer?->name, $i->job?->job_no, $i->billingEntity?->name,
                $i->currency?->code, (float) $i->basic_total, (float) $i->cgst_total, (float) $i->sgst_total, (float) $i->igst_total,
                (float) $i->grand_total, (float) $i->grand_total_inr, (float) $i->paid_amount, $i->due_date,
            ]);
        }

        $invoices = $filtered->paginate(\App\Support\Pager::size(25))->withQueryString();

        // Per job: how many invoices it has (to spot a job billed twice) and whether the statement can be opened.
        $checks = \App\Services\Jobs\JobStatement::snapshot($invoices->pluck('job_id'));
        $canStatement = $request->user()->can('cost_sheets.view');

        $outstanding = (clone $base)
            ->receivable()
            ->selectRaw('COALESCE(SUM(' . Invoice::signedBalanceSql() . '), 0) AS total')
            ->value('total');

        return view('invoices.index', [
            'invoices' => $invoices,
            'checks' => $checks,
            'canStatement' => $canStatement,
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => \App\Models\InvoiceCategory::orderBy('sort_order')->get(['id', 'name']),
            'stats' => [
                'outstanding' => $outstanding,
                'draft' => (clone $base)->where('status', 'draft')->count(),
                'issuedMonth' => (clone $base)
                    ->where('status', '!=', 'cancelled')
                    ->whereBetween('invoice_date', [now()->startOfMonth(), now()->endOfMonth()])
                    ->sum('grand_total_inr'),
            ],
        ]);
    }

    public function show(Invoice $invoice): View
    {
        $this->authorize('invoices.view');

        $invoice->load([
            'customer.state', 'customer.country', 'billingEntity.state', 'billingEntity.bank',
            'job', 'currency', 'lines.chargeHead', 'allocations.receipt',
        ]);

        return view('invoices.show', compact('invoice'));
    }

    /** Shows the gate and the options before a draft is raised. */
    public function createForJob(Request $request, Job $job): View
    {
        $this->authorize('invoices.create');

        $job->load(['customer', 'billingEntity', 'consignee', 'costSheet.lines.chargeHead.hsnSacCode', 'costSheet.lines.chargeHead.invoiceCategory']);
        $header = app(\App\Services\Billing\InvoiceHeader::class);

        return view('invoices.create', [
            'job' => $job,
            'gate' => $this->gate->check($job),
            // The bill types, each sell line's usual type, and the lines already on a bill (with that bill's number).
            'categories' => \App\Models\InvoiceCategory::where('is_active', true)->orderBy('sort_order')->get(),
            'lineCategory' => ($job->costSheet?->lines ?? collect())->mapWithKeys(fn ($l) => [$l->id => \App\Models\InvoiceCategory::forHead($l->chargeHead)?->id]),
            'billedOn' => $this->builder->billedOn($job),
            'headerDefaults' => $header->defaultsFor($job),
            'unitList' => $header->unitList($job),
            'consignees' => \App\Models\Consignee::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'entities' => BillingEntity::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function storeForJob(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('invoices.create');

        $data = $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'invoice_date' => ['required', 'date'],
            'type' => ['required', 'in:tax,proforma'],
            'invoice_category_id' => ['required', 'exists:invoice_categories,id'],
            'line_ids' => ['required', 'array', 'min:1'],
            'line_ids.*' => ['integer'],
            'line_details' => ['nullable', 'array'],
            'line_details.*' => ['nullable', 'string', 'max:2000'],
            'gta_option' => ['nullable', 'in:' . implode(',', array_keys(\App\Models\InvoiceCategory::GTA_OPTIONS))],
            'exemption_confirmed' => ['nullable', 'boolean'],
            'exemption_text' => ['nullable', 'string', 'max:1000'],
            'consignee_id' => ['nullable', 'exists:consignees,id'],
            'ref_date' => ['nullable', 'date'],
            'buyer_order_date' => ['nullable', 'date'],
            'delivery_note_date' => ['nullable', 'date'],
            'terms_of_delivery' => ['nullable', 'string', 'max:500'],
            'dispatch_doc_no' => ['nullable', 'string', 'max:191'],
            'other_references' => ['nullable', 'string', 'max:191'],
            'ref_no' => ['nullable', 'string', 'max:100'],
            'buyer_order_no' => ['nullable', 'string', 'max:100'],
            'dispatched_through' => ['nullable', 'string', 'max:120'],
            'bl_lr_no' => ['nullable', 'string', 'max:100'],
            'payment_terms' => ['nullable', 'string', 'max:100'],
            'destination' => ['nullable', 'string', 'max:120'],
            'vehicle_no' => ['nullable', 'string', 'max:120'],
            'delivery_note' => ['nullable', 'string', 'max:100'],
            'is_export' => ['nullable', 'boolean'],
            'is_lut' => ['nullable', 'boolean'],
            'export_with_payment' => ['nullable', 'boolean'],
            'override_gate' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ], [
            'line_ids.required' => 'Tick at least one charge to bill. A charge already on a bill cannot be ticked again on a tax invoice.',
            'line_ids.min' => 'Tick at least one charge to bill.',
            'invoice_category_id.required' => 'Choose the bill type.',
        ]);

        // Only a user who can finalise billing may bypass the document gate,
        // and never without a reason on record.
        $override = $request->boolean('override_gate');

        if ($override) {
            $this->authorize('invoices.finalise');

            if (blank($data['override_reason'] ?? null)) {
                return back()->withInput()->with('error', 'Give a reason for billing without the required originals.');
            }
        }

        try {
            $invoice = $this->builder->draftFromJob($job, $request->user()->id, [
                'customer_id' => $data['customer_id'] ?? null,
                'invoice_date' => $data['invoice_date'],
                'type' => $data['type'],
                'is_export' => $request->boolean('is_export'),
                'is_lut' => $request->boolean('is_lut'),
                'export_with_payment' => $request->boolean('export_with_payment'),
                'override_gate' => $override,
                'invoice_category_id' => $data['invoice_category_id'],
                'line_ids' => $data['line_ids'],
                'line_details' => array_filter($data['line_details'] ?? [], 'filled'),
                'gta_option' => $data['gta_option'] ?? null,
                'exemption_confirmed' => $request->boolean('exemption_confirmed'),
                'exemption_text' => $data['exemption_text'] ?? null,
                'consignee_id' => $data['consignee_id'] ?? null,
            ] + array_map(fn ($v) => filled($v) ? $v : null, array_intersect_key($data, Invoice::HEADER_FIELDS)));
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($override) {
            $invoice->update([
                'remarks' => trim(($invoice->remarks ?? '') . "\nBilling gate overridden: " . $data['override_reason']),
            ]);
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('success', 'Draft invoice prepared. Check the tax breakup, then issue it to take a number.');
    }

    public function recordIrn(Request $request, Invoice $invoice, \App\Services\Billing\EInvoice $einvoice): RedirectResponse
    {
        $this->authorize('invoices.finalise');

        $data = $request->validate(['irn' => ['required', 'string', 'max:64'], 'irn_ack_no' => ['nullable', 'string', 'max:30'], 'irn_ack_on' => ['nullable', 'date'], 'signed_qr' => ['nullable', 'string', 'max:8000']]);

        try {
            $einvoice->record($invoice, $data);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'e-Invoice reference saved.');
    }

    public function issue(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('invoices.finalise');

        try {
            $this->builder->issue($invoice, $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Invoice issued as {$invoice->fresh()->invoice_no}. It is now immutable.");
    }

    public function creditNote(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('invoices.create');

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        try {
            $note = $this->builder->creditNote($invoice, $request->user()->id, $data['reason']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('invoices.show', $note)
            ->with('success', 'Credit note drafted against ' . $invoice->invoice_no . '.');
    }

    public function debitNote(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('invoices.create');

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'lines' => ['required', 'array', 'max:10'],
            'lines.*.charge_head_id' => ['nullable', 'exists:charge_heads,id'],
            'lines.*.description' => ['nullable', 'string', 'max:191'],
            'lines.*.amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);

        $lines = collect($data['lines'])
            ->filter(fn ($l) => (float) ($l['amount'] ?? 0) > 0)
            ->map(fn ($l) => $l + ['description' => filled($l['description'] ?? null) ? $l['description'] : 'Additional charge'])
            ->all();

        try {
            $note = $this->builder->debitNote($invoice, $request->user()->id, $data['reason'], $lines);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('invoices.show', $note)
            ->with('success', 'Debit note drafted against ' . $invoice->invoice_no . '. Check the tax, then issue it to take a DN number.');
    }

    public function cancel(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('invoices.finalise');

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        try {
            $this->builder->cancel($invoice, $data['reason']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Invoice cancelled with the reason recorded.');
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        $this->authorize('invoices.delete');

        // An issued invoice is part of the statutory series and never disappears.
        abort_if($invoice->isIssued(), 403, 'An issued invoice cannot be deleted. Cancel it or raise a credit note.');

        $invoice->delete();

        return redirect()->route('invoices.index')->with('success', 'Draft invoice deleted.');
    }

    public function print(Invoice $invoice): View
    {
        $this->authorize('invoices.view');

        $invoice->load([
            'customer.state', 'customer.country', 'billingEntity.state', 'billingEntity.bank',
            'billingEntity.country', 'job', 'currency', 'lines',
        ]);

        return view('invoices.print', compact('invoice'));
    }

    /** Emails an issued invoice to the customer with the PDF attached. */
    public function email(Request $request, Invoice $invoice, \App\Services\Mail\TemplatedMail $mail): RedirectResponse
    {
        $this->authorize('invoices.view');
        $this->authorize('invoices.create');

        $data = $request->validate([
            'to' => ['required', 'email', 'max:191'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        // A draft may go to the customer for checking before it is issued: its own wording, and the PDF carries the
        // DRAFT mark and no number. A cancelled invoice is not sent.
        $isDraft = ! $invoice->isIssued() && $invoice->status !== 'cancelled';

        if (! $invoice->isIssued() && ! $isDraft) {
            return back()->with('error', 'A cancelled invoice cannot be emailed.');
        }

        $invoice->load(['customer', 'billingEntity', 'currency', 'lines']);

        try {
            $key = match (true) {
                $isDraft => 'invoice.draft',
                $invoice->type === 'credit_note' => 'credit_note.sent',
                $invoice->type === 'debit_note' => 'debit_note.sent',
                default => 'invoice.sent',
            };

            $log = $mail->send($key, $data['to'], $invoice->customer?->name, app(\App\Services\Mail\MailValues::class)->forInvoice($invoice, $data['note'] ?? ''), $invoice, $request->user()->id, [
                'name' => $isDraft
                    ? 'Draft invoice ' . str_replace(['/', '\\'], '-', $invoice->job?->job_no ?? (string) $invoice->id) . '.pdf'
                    : 'Invoice ' . str_replace(['/', '\\'], '-', $invoice->invoice_no) . '.pdf',
                'mime' => 'application/pdf',
                'data' => \Barryvdh\DomPDF\Facade\Pdf::loadView('invoices.print', [
                    'invoice' => $invoice->load(['customer.state', 'customer.country', 'billingEntity.state', 'billingEntity.bank', 'billingEntity.country', 'job']),
                    'pdf' => true,
                ])->setPaper('a4')->output(),
            ]);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        // "Emailed" on an invoice means the final one went out; a draft sent for checking is only in the email log.
        if (! $isDraft) {
            $invoice->forceFill(['emailed_at' => now()])->save();
        }

        return back()->with('success', ($isDraft ? 'Draft invoice' : 'Invoice') . ' emailed to ' . $data['to'] . ($log->status === 'queued' ? ' (queued for delivery).' : '.'));
    }

    /** The printed invoice as a PDF, for saving or attaching to an email. */
    public function pdf(Request $request, Invoice $invoice): \Illuminate\Http\Response
    {
        $this->authorize('invoices.view');

        $invoice->load([
            'customer.state', 'customer.country', 'billingEntity.state', 'billingEntity.bank',
            'billingEntity.country', 'job', 'currency', 'lines',
        ]);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('invoices.print', ['invoice' => $invoice, 'pdf' => true])->setPaper('a4');
        // A draft has no number yet, and its file says plainly that it is a draft.
        $filename = $invoice->isIssued() || $invoice->status === 'cancelled'
            ? 'Invoice ' . str_replace(['/', '\\'], '-', $invoice->invoice_no) . '.pdf'
            : 'Draft invoice ' . $invoice->id . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($filename) : $pdf->download($filename);
    }

    /** Outstanding by customer with the standard ageing buckets. */
    public function ageing(Request $request): View
    {
        $this->authorize('invoices.view');

        $invoices = Invoice::query()
            ->receivable()
            ->with('customer')
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->input('customer_id')))
            ->get();

        $empty = ['Not due' => 0.0, '0-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 0.0];
        $buckets = $empty;
        $byCustomer = [];

        foreach ($invoices as $invoice) {
            // A credit note is money owed back, so it nets against the customer's buckets.
            $balance = $invoice->signedBalance();

            if (abs($balance) < 0.005) {
                continue;
            }

            $bucket = $invoice->ageingBucket();
            $name = $invoice->customer?->name ?? 'Unknown';

            $buckets[$bucket] += $balance;

            $byCustomer[$name] ??= $empty + ['Total' => 0.0];
            $byCustomer[$name][$bucket] += $balance;
            $byCustomer[$name]['Total'] += $balance;
        }

        ksort($byCustomer);

        return view('invoices.ageing', [
            'buckets' => $buckets,
            'byCustomer' => $byCustomer,
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
