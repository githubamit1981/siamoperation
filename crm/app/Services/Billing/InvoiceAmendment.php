<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\InvoiceRevision;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Admin editing an invoice after it was issued, kept safe:
 *  - only while nothing outside the system depends on it yet: no e-invoice IRN, no money or TDS received against it,
 *    no credit or debit note raised on it, and its month's GST return (GSTR-1) not marked filed in Settings;
 *  - the number stays; the date may move only within its own month (so the GST month and the series do not change);
 *  - quantities, rates and descriptions of its lines may change; tax rates stay as issued and the totals are worked out again;
 *  - the invoice as it was is kept in full (InvoiceRevision), with the reason and who changed it, and a note is
 *    left on the job.
 * Anything past those points is corrected with a credit or debit note instead.
 */
class InvoiceAmendment
{
    public function __construct(private InvoiceBuilder $builder)
    {
    }

    /** @return list<string> why this invoice cannot be edited now (empty when it can) */
    public function blockers(Invoice $invoice, ?User $user = null): array
    {
        $why = [];
        if ($user && ! $user->isAdmin()) {
            $why[] = 'Only Admin can edit an issued invoice.';
        }
        if (! $invoice->isIssued() || $invoice->status === 'cancelled') {
            $why[] = $invoice->status === 'cancelled' ? 'The invoice is cancelled.' : 'The invoice is not issued yet.';
        }
        if (filled($invoice->irn)) {
            $why[] = 'An e-invoice IRN is recorded on it: cancel the e-invoice on the portal and correct it with a credit or debit note.';
        }
        if ((float) $invoice->paid_amount > 0.004 || $invoice->allocations()->exists()) {
            $why[] = 'Money (or TDS) has been received against it.';
        }
        if (Invoice::where('against_invoice_id', $invoice->id)->where('status', '!=', 'cancelled')->exists()) {
            $why[] = 'A credit or debit note has been raised on it.';
        }
        if ($this->monthFiled($invoice->invoice_date)) {
            $why[] = 'Its month\'s GST return (GSTR-1) is marked filed (Settings > GST return filed up to '
                . Carbon::createFromFormat('Y-m', Setting::get('gst.filed_upto'))->format('M Y') . ').';
        }

        return $why;
    }

    /**
     * @param  array{invoice_date: string, remarks?: ?string, lines: array<int, array{quantity: float|string, rate: float|string, narration_text?: ?string}>}  $data
     */
    public function amend(Invoice $invoice, User $admin, array $data, string $reason): Invoice
    {
        if ($why = $this->blockers($invoice, $admin)) {
            throw new RuntimeException('This invoice cannot be edited: ' . implode(' ', $why));
        }

        $newDate = Carbon::parse($data['invoice_date']);
        if (! $newDate->isSameMonth($invoice->invoice_date)) {
            throw new RuntimeException('The date can only move within ' . $invoice->invoice_date->format('M Y') . ', so the GST month and the number series stay the same.');
        }

        return DB::transaction(function () use ($invoice, $admin, $data, $reason, $newDate) {
            $invoice->load('lines');

            InvoiceRevision::create([
                'invoice_id' => $invoice->id,
                'revision' => ((int) $invoice->revisions()->max('revision')) + 1,
                'snapshot' => ['invoice' => $invoice->only(['invoice_no', 'invoice_date', 'due_date', 'basic_total', 'cgst_total', 'sgst_total', 'igst_total', 'round_off', 'grand_total', 'grand_total_inr', 'remarks']),
                    'lines' => $invoice->lines->map->only(['id', 'narration_text', 'hsn_sac_code', 'quantity', 'rate', 'basic_amount', 'cgst_amount', 'sgst_amount', 'igst_amount', 'total_value'])->values()->all()],
                'reason' => $reason,
                'changed_by' => $admin->id,
            ]);

            foreach ($invoice->lines as $line) {
                $in = $data['lines'][$line->id] ?? null;
                if (! $in) {
                    continue;
                }
                $quantity = round((float) $in['quantity'], 4);
                $basic = round($quantity * (float) $in['rate'], 2);
                // Tax at the rates the line was issued with.
                $cgst = round($basic * (float) $line->cgst_percent / 100, 2);
                $sgst = round($basic * (float) $line->sgst_percent / 100, 2);
                $igst = round($basic * (float) $line->igst_percent / 100, 2);
                $total = round($basic + ($line->is_rcm ? 0 : $cgst + $sgst + $igst), 2);
                $line->update([
                    'quantity' => $quantity, 'rate' => (float) $in['rate'],
                    'narration_text' => filled($in['narration_text'] ?? null) ? $in['narration_text'] : $line->narration_text,
                    'basic_amount' => $basic, 'cgst_amount' => $cgst, 'sgst_amount' => $sgst, 'igst_amount' => $igst,
                    'total_value' => $total, 'total_value_inr' => round($total * ((float) $line->exchange_rate ?: 1), 4),
                ]);
            }

            // The credit period stays as it was, counted from the new date.
            $creditDays = $invoice->due_date ? $invoice->invoice_date->diffInDays($invoice->due_date) : 0;
            $invoice->update(['invoice_date' => $newDate->toDateString(), 'due_date' => $newDate->copy()->addDays((int) $creditDays)->toDateString(),
                'remarks' => array_key_exists('remarks', $data) ? $data['remarks'] : $invoice->remarks]);
            $invoice = $this->builder->recalculate($invoice->fresh());

            if ($invoice->job_id) {
                \App\Models\JobNote::create(['job_id' => $invoice->job_id, 'is_internal' => true, 'created_by' => $admin->id,
                    'body' => "Invoice {$invoice->invoice_no} edited after issue by {$admin->name}: {$reason}. Total now ₹ " . \App\Support\Format::money($invoice->grand_total_inr) . '.']);
            }

            return $invoice;
        });
    }

    private function monthFiled($date): bool
    {
        $upto = (string) Setting::get('gst.filed_upto', '');
        if (! preg_match('/^\d{4}-\d{2}$/', $upto) || ! $date) {
            return false;
        }

        return Carbon::parse($date)->format('Y-m') <= $upto;
    }
}
