<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Billing\InvoiceAmendment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** Admin editing an issued invoice, within the safe limits of InvoiceAmendment, with every old version kept. */
class InvoiceAmendController extends Controller
{
    public function __construct(private InvoiceAmendment $amendment)
    {
    }

    public function edit(Request $request, Invoice $invoice): View|RedirectResponse
    {
        $this->authorize('invoices.view');
        abort_unless($request->user()->isAdmin(), 403, 'Only Admin can edit an issued invoice.');

        if ($why = $this->amendment->blockers($invoice, $request->user())) {
            return redirect()->route('invoices.show', $invoice)->with('error', 'This invoice cannot be edited: ' . implode(' ', $why));
        }

        return view('invoices.amend', ['invoice' => $invoice->load(['lines.chargeHead', 'customer', 'job'])]);
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('invoices.view');
        abort_unless($request->user()->isAdmin(), 403, 'Only Admin can edit an issued invoice.');

        $data = $request->validate([
            'invoice_date' => ['required', 'date'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.0001', 'max:999999'],
            'lines.*.rate' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.narration_text' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:500'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => 'Tick to confirm you will send the corrected invoice to the customer.'], ['reason' => 'reason for the change']);

        try {
            $invoice = $this->amendment->amend($invoice, $request->user(), $data, $data['reason']);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('success', "Invoice {$invoice->invoice_no} edited; total now ₹ " . \App\Support\Format::money($invoice->grand_total_inr) . '. The earlier version is kept under Edit history. Send the corrected invoice to the customer.');
    }
}
