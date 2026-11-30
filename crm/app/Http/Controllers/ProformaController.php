<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Services\Billing\InvoiceBuilder;
use App\Services\Billing\ProformaCharges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** A proforma's own actions: change a draft one into the tax invoice, and (Admin) add a charge to it so it gets billed. */
class ProformaController extends Controller
{
    public function toTax(Request $request, Invoice $invoice, InvoiceBuilder $builder): RedirectResponse
    {
        $this->authorize('invoices.create');

        try {
            // The billing gate is skipped for a user who may finalise, as on the screen that raises an invoice.
            $builder->proformaToTax($invoice, $request->user()->can('invoices.finalise'));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('success', 'The proforma is now a tax invoice draft. Check it, then issue it to take the tax invoice number.');
    }

    /** A new draft tax invoice made from an issued proforma; the proforma stays as it is. */
    public function makeTax(Request $request, Invoice $invoice, InvoiceBuilder $builder): RedirectResponse
    {
        $this->authorize('invoices.create');

        try {
            $tax = $builder->taxFromProforma($invoice, $request->user()->id, $request->user()->can('invoices.finalise'));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('invoices.show', $tax)
            ->with('success', "Tax invoice draft made from proforma {$invoice->invoice_no}. Check it, then issue it to take the tax invoice number.");
    }

    public function addCharge(Request $request, Invoice $invoice, ProformaCharges $charges): RedirectResponse
    {
        $this->authorize('invoices.create');
        abort_unless($request->user()->isAdmin(), 403, 'Only Admin can add a charge: it changes the job\'s sell.');

        $data = $request->validate([
            'charge_head_id' => ['required', \Illuminate\Validation\Rule::exists('charge_heads', 'id')->where('is_active', true)],
            'description' => ['required', 'string', 'max:191'],
            'quantity' => ['required', 'numeric', 'min:0.0001', 'max:999999'],
            'rate' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'reason' => ['required', 'string', 'max:500'],
        ], [], ['charge_head_id' => 'charge head']);

        try {
            $invoice = $charges->add($invoice, $request->user(), (int) $data['charge_head_id'], $data['description'],
                (float) $data['quantity'], (float) $data['rate'], $data['reason']);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('success', "\"{$data['description']}\" added to the proforma and to the job's cost sheet. Total now ₹ " . \App\Support\Format::money($invoice->grand_total_inr) . '.');
    }

    /** Ticked charges from the job's cost sheet added to the proforma: a draft by anyone who makes invoices, an issued one by Admin with a reason. */
    public function addLines(Request $request, Invoice $invoice, ProformaCharges $charges): RedirectResponse
    {
        $this->authorize('invoices.create');
        abort_if($invoice->isIssued() && ! $request->user()->isAdmin(), 403, 'Only Admin can change an issued proforma.');

        $data = $request->validate([
            'line_ids' => ['required', 'array', 'min:1'],
            'line_ids.*' => ['integer'],
            'reason' => [$invoice->isIssued() ? 'required' : 'nullable', 'string', 'max:500'],
        ], ['line_ids.required' => 'Tick the charges to add.'], ['reason' => 'reason for the change']);

        try {
            $invoice = $charges->addLines($invoice, $request->user(), $data['line_ids'], $data['reason'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $count = count($data['line_ids']);

        return redirect()->route('invoices.show', $invoice)
            ->with('success', $count . ' ' . \Illuminate\Support\Str::plural('charge', $count) . ' added to the proforma. Total now ₹ ' . \App\Support\Format::money($invoice->grand_total_inr) . '.');
    }

    /** A charge taken off a proforma: a draft by anyone who makes invoices, an issued one by Admin with a reason. */
    public function removeLine(Request $request, Invoice $invoice, InvoiceLine $line, ProformaCharges $charges): RedirectResponse
    {
        $this->authorize('invoices.create');
        abort_unless((int) $line->invoice_id === (int) $invoice->id, 404);
        abort_if($invoice->isIssued() && ! $request->user()->isAdmin(), 403, 'Only Admin can change an issued proforma.');

        $data = $request->validate([
            'reason' => [$invoice->isIssued() ? 'required' : 'nullable', 'string', 'max:500'],
        ], [], ['reason' => 'reason for the change']);

        try {
            $invoice = $charges->removeLine($invoice, $line, $request->user(), $data['reason'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('success', "\"{$line->narration_text}\" removed from the proforma. Total now ₹ " . \App\Support\Format::money($invoice->grand_total_inr) . '.');
    }
}
