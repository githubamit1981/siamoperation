<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Recording the e-invoice reference (IRN, acknowledgement number and date) that the government invoice portal returned for an invoice.
 * The system does not talk to the portal: someone uploads or generates the invoice there and records what came back.
 */
class EInvoice
{
    private const TYPES = ['tax', 'debit_note', 'credit_note'];

    public function enabled(): bool
    {
        return (bool) Setting::get('einvoice.enabled', false);
    }

    /** @param array{irn: string, irn_ack_no?: ?string, irn_ack_on?: ?string, signed_qr?: ?string} $data the signed QR is printed as the bill's QR code */
    public function record(Invoice $invoice, array $data): void
    {
        if (! $invoice->isIssued() || ! in_array($invoice->type, self::TYPES, true)) {
            throw new RuntimeException('An e-invoice reference can be recorded on an issued tax invoice, debit note or credit note only.');
        }

        $irn = strtolower(trim((string) $data['irn']));

        if (! preg_match('/^[0-9a-f]{64}$/', $irn)) {
            throw new RuntimeException('An IRN is 64 letters and digits (a hash). Copy it exactly from the invoice portal.');
        }

        if (Invoice::where('irn', $irn)->whereKeyNot($invoice->id)->exists()) {
            throw new RuntimeException('That IRN is already recorded on another invoice.');
        }

        $on = filled($data['irn_ack_on'] ?? null) ? Carbon::parse($data['irn_ack_on']) : null;

        if ($on && ($on->gt(today()) || $on->lt($invoice->invoice_date))) {
            throw new RuntimeException('The acknowledgement date cannot be before the invoice date or in the future.');
        }

        $invoice->update(['irn' => $irn, 'irn_ack_no' => filled($data['irn_ack_no'] ?? null) ? strip_tags(trim($data['irn_ack_no'])) : null, 'irn_ack_on' => $on?->toDateString(),
            'signed_qr' => filled($data['signed_qr'] ?? null) ? trim($data['signed_qr']) : $invoice->signed_qr]);
    }

    /** Issued invoices that need an IRN and do not have one: to a registered customer or an export. Zero unless the setting is on. */
    public function missing(?User $user = null): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        return Invoice::query()->whereIn('status', ['issued', 'part_paid', 'paid'])->whereIn('type', self::TYPES)->whereNull('irn')
            // A bill type that needs no e-invoice (exempted transport, reimbursement) is never counted as missing one.
            ->where(fn ($q) => $q->whereNull('invoice_category_id')->orWhereHas('category', fn ($c) => $c->where('e_invoice', true)))
            ->where(fn ($q) => $q->where('is_export', true)->orWhereHas('customer', fn ($c) => $c->whereNotNull('gstin')->where('gstin', '!=', '')))->count();
    }
}
