<?php

namespace App\Http\Controllers;

use App\Models\BillingEntity;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\NumberSequence;
use App\Models\Receipt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorize('receipts.view');

        $filtered = Receipt::query()
            ->with(['customer', 'billingEntity', 'currency'])
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->input('customer_id')))
            ->when($request->filled('q'), fn ($q) => $q->where('reference_no', 'like', \App\Support\Search::prefix($request->input('q'))))
            ->latest('receipt_date')
            ->latest('id');

        // The whole filtered list, not just this page.
        if (\App\Support\Spreadsheet::wanted($request)) {
            $this->authorize('receipts.export');

            return \App\Support\Spreadsheet::download('receipts-' . now()->format('Y-m-d'), [
                'Receipt no', 'Date', 'Customer', 'Billing entity', 'Mode', 'Reference', 'Currency', 'Amount', 'Remarks',
            ], $filtered->lazy(500), fn (Receipt $r) => [
                $r->receipt_no, $r->receipt_date, $r->customer?->name, $r->billingEntity?->name, \Illuminate\Support\Str::headline((string) $r->mode),
                $r->reference_no, $r->currency?->code, (float) $r->amount, $r->remarks,
            ]);
        }

        $receipts = $filtered->paginate(\App\Support\Pager::size(25))->withQueryString();

        return view('receipts.index', [
            'receipts' => $receipts,
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'monthTotal' => Receipt::whereBetween('receipt_date', [now()->startOfMonth(), now()->endOfMonth()])->sum('amount'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('receipts.create');

        $customerId = $request->input('customer_id');

        return view('receipts.create', [
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'entities' => BillingEntity::where('is_active', true)->orderBy('name')->get(),
            'currencies' => Currency::where('is_active', true)->orderBy('code')->get(),
            'openInvoices' => $customerId
                ? Invoice::where('customer_id', $customerId)
                    ->whereIn('status', ['issued', 'part_paid'])
                    ->where('type', '!=', 'proforma')
                    ->orderBy('invoice_date')
                    ->get()
                : collect(),
            'selectedCustomerId' => $customerId,
            // Recording the receipt for a payment the customer reported on the portal: the form starts from their details.
            'advice' => $request->filled('payment_advice_id')
                ? \App\Models\PaymentAdvice::where('status', 'submitted')->where('customer_id', $customerId)->find($request->input('payment_advice_id'))
                : null,
        ]);
    }

    /**
     * Records money in and allocates it across open invoices. Each invoice's
     * paid amount and status follow from its allocations, so a part payment
     * shows correctly without anyone setting a status by hand.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('receipts.create');

        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'billing_entity_id' => ['nullable', 'exists:billing_entities,id'],
            'receipt_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'exchange_rate' => ['required', 'numeric', 'min:0.000001'],
            'mode' => ['nullable', 'string', 'max:30'],
            'reference_no' => ['nullable', 'string', 'max:60'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'allocations' => ['nullable', 'array'],
            'allocations.*' => ['nullable', 'numeric', 'min:0'],
            'tds' => ['nullable', 'array'],
            'tds.*' => ['nullable', 'numeric', 'min:0'],
            'payment_advice_id' => ['nullable', 'integer', 'exists:payment_advices,id'],
        ]);

        $allocations = collect($data['allocations'] ?? [])
            ->filter(fn ($amount) => (float) $amount > 0);

        // Tax the customer deducted at source: it settles part of the invoice but is not money in the bank, so it is not
        // counted against the receipt amount.
        $deductions = collect($data['tds'] ?? [])->filter(fn ($amount) => (float) $amount > 0);

        $allocated = (float) $allocations->sum();

        if ($allocated > (float) $data['amount'] + 0.001) {
            return back()->withInput()->with(
                'error',
                'The amounts allocated to invoices exceed the receipt amount.'
            );
        }

        $receipt = DB::transaction(function () use ($data, $allocations, $deductions, $request) {
            $receipt = Receipt::create([
                'receipt_no' => NumberSequence::nextFor('receipt', $data['billing_entity_id'] ?? null, null, null, [
                    'prefix' => 'RC',
                    'padding' => 5,
                    'format' => '{PREFIX}/{SEQ}',
                ]),
                'customer_id' => $data['customer_id'],
                'billing_entity_id' => $data['billing_entity_id'] ?? null,
                'receipt_date' => $data['receipt_date'],
                'amount' => $data['amount'],
                'currency_id' => $data['currency_id'] ?? null,
                'exchange_rate' => $data['exchange_rate'],
                'mode' => $data['mode'] ?? null,
                'reference_no' => $data['reference_no'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            foreach ($allocations->keys()->merge($deductions->keys())->unique() as $invoiceId) {
                $invoice = Invoice::lockForUpdate()->find($invoiceId);

                if (! $invoice) {
                    continue;
                }

                // The cash actually received comes first; the deduction then takes what is left of the balance, no more.
                $applied = min((float) ($allocations[$invoiceId] ?? 0), $invoice->balanceDue());
                $tds = min((float) ($deductions[$invoiceId] ?? 0), $invoice->balanceDue() - $applied);

                if ($applied <= 0 && $tds <= 0) {
                    continue;
                }

                $receipt->allocations()->create([
                    'invoice_id' => $invoice->id,
                    'amount' => max(0, $applied),
                    'tds_amount' => $tds,
                ]);

                $paid = round((float) $invoice->paid_amount + max(0, $applied) + $tds, 4);

                $invoice->update([
                    'tds_total' => round((float) $invoice->tds_total + $tds, 4),
                    'paid_amount' => $paid,
                    'status' => $paid >= (float) $invoice->grand_total_inr - 0.001 ? 'paid' : 'part_paid',
                ]);
            }

            return $receipt;
        });

        // After the allocations exist, so the thank-you can say which invoices the money was applied to.
        app(\App\Services\Mail\JobMailer::class)->receiptRecorded($receipt->fresh());

        // A payment the customer reported on the portal is confirmed by this receipt, and the customer told.
        if (! empty($data['payment_advice_id'])) {
            \App\Http\Controllers\CustomerPortalAccountsController::confirmFromReceipt(\App\Models\PaymentAdvice::find($data['payment_advice_id']), $receipt, $request->user());
        }

        return redirect()->route('receipts.index')
            ->with('success', "Receipt {$receipt->receipt_no} recorded.");
    }

    public function show(Receipt $receipt): View
    {
        $this->authorize('receipts.view');

        $receipt->load(['customer', 'billingEntity', 'currency', 'allocations.invoice']);

        return view('receipts.show', compact('receipt'));
    }

    /** Customer ledger: invoices raised against receipts applied. */
    public function ledger(Request $request, Customer $customer): View
    {
        $this->authorize('receipts.view');

        $invoices = Invoice::where('customer_id', $customer->id)
            ->where('type', '!=', 'proforma')
            ->where('status', '!=', 'cancelled')
            ->with('job')
            ->orderBy('invoice_date')
            ->get();

        $receipts = Receipt::where('customer_id', $customer->id)
            ->with('allocations')
            ->orderBy('receipt_date')
            ->get();

        return view('receipts.ledger', [
            'customer' => $customer,
            'invoices' => $invoices,
            'receipts' => $receipts,
            'billed' => $invoices->sum(fn ($i) => $i->signed('grand_total_inr')),
            'collected' => $invoices->sum('paid_amount'),
            'outstanding' => $invoices->sum(fn ($i) => $i->status === 'draft' ? 0 : $i->signedBalance()),
        ]);
    }
}
