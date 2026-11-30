<?php

namespace App\Services\Accounts;

use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use Illuminate\Support\Collection;

/**
 * Turns a period's sales, purchases, receipts and payments into accounting vouchers for the accounts package (Tally stays
 * the book of record). Each voucher balances to the paisa: the ledger names come from Settings > Accounts export, amounts
 * are in rupees, and any rounding difference from a foreign-currency document goes to the round-off ledger.
 *
 * An entry's amount is signed the way the export needs it: positive is a debit, negative a credit.
 *
 * @phpstan-type Entry array{ledger: string, amount: float}
 * @phpstan-type Voucher array{type: string, date: string, number: string, party: string, narration: string, entries: array<int, Entry>}
 */
class AccountsExport
{
    /** Setting key => [label, default ledger name]. Shown on the settings screen and used by the export. */
    public const LEDGERS = [
        'accounts.company' => ['Tally company name (leave empty to import into the open company)', ''],
        'accounts.sales_ledger' => ['Sales ledger (freight and services billed)', 'Sales - Freight Services'],
        'accounts.output_cgst' => ['Output CGST ledger', 'Output CGST'],
        'accounts.output_sgst' => ['Output SGST ledger', 'Output SGST'],
        'accounts.output_igst' => ['Output IGST ledger', 'Output IGST'],
        'accounts.round_off' => ['Round-off ledger', 'Round Off'],
        'accounts.purchase_ledger' => ['Purchase ledger (transport and other costs bought)', 'Freight and Other Charges'],
        'accounts.input_cgst' => ['Input CGST ledger', 'Input CGST'],
        'accounts.input_sgst' => ['Input SGST ledger', 'Input SGST'],
        'accounts.input_igst' => ['Input IGST ledger', 'Input IGST'],
        'accounts.tds_receivable' => ['TDS receivable ledger (tax customers deducted)', 'TDS Receivable'],
        'accounts.tds_payable' => ['TDS payable ledger (tax the company deducted from vendors)', 'TDS Payable'],
        'accounts.bank' => ['Bank ledger (receipts and payments)', 'Bank Account'],
    ];

    public function ledger(string $key): string
    {
        return (string) (Setting::get($key, self::LEDGERS[$key][1]) ?: self::LEDGERS[$key][1]);
    }

    /**
     * @param  array<int, string>  $kinds  any of sales, purchases, receipts, payments
     * @return Collection<int, Voucher>
     */
    public function vouchers(string $from, string $to, array $kinds = ['sales', 'purchases', 'receipts', 'payments']): Collection
    {
        $vouchers = collect();

        if (in_array('sales', $kinds, true)) {
            $vouchers = $vouchers->concat($this->sales($from, $to));
        }

        if (in_array('purchases', $kinds, true)) {
            $vouchers = $vouchers->concat($this->purchases($from, $to));
        }

        if (in_array('receipts', $kinds, true)) {
            $vouchers = $vouchers->concat($this->receipts($from, $to));
        }

        if (in_array('payments', $kinds, true)) {
            $vouchers = $vouchers->concat($this->payments($from, $to));
        }

        return $vouchers->sortBy(fn ($v) => $v['date'] . $v['type'] . $v['number'])->values();
    }

    /** @return Collection<int, Voucher> */
    private function sales(string $from, string $to): Collection
    {
        return Invoice::query()->whereIn('status', ['issued', 'part_paid', 'paid'])->whereIn('type', ['tax', 'debit_note', 'credit_note'])
            ->whereBetween('invoice_date', [$from, $to])->with(['customer', 'lines', 'currency'])->orderBy('invoice_date')->orderBy('id')->get()
            ->map(function (Invoice $invoice) {
                $rate = (float) ($invoice->exchange_rate ?: 1);
                $credit = $invoice->type === 'credit_note';
                $sign = $credit ? -1 : 1;   // a credit note reverses the sale

                // Reverse-charge tax is the recipient's to pay, so it is not part of what the customer owes or the company books.
                $tax = fn (string $field) => round($invoice->lines->where('is_rcm', false)->sum($field) * $rate, 2);
                $entries = [
                    ['ledger' => $this->ledger('accounts.sales_ledger'), 'amount' => -$sign * round((float) $invoice->basic_total * $rate, 2)],
                    ['ledger' => $this->ledger('accounts.output_cgst'), 'amount' => -$sign * $tax('cgst_amount')],
                    ['ledger' => $this->ledger('accounts.output_sgst'), 'amount' => -$sign * $tax('sgst_amount')],
                    ['ledger' => $this->ledger('accounts.output_igst'), 'amount' => -$sign * $tax('igst_amount')],
                ];

                $total = round((float) $invoice->grand_total_inr, 2);
                $entries[] = ['ledger' => $invoice->customer?->name ?? 'Sundry Debtors', 'amount' => $sign * $total];

                return $this->balanced([
                    'type' => $credit ? 'Credit Note' : 'Sales', 'date' => $invoice->invoice_date->format('Y-m-d'), 'number' => $invoice->invoice_no,
                    'party' => $invoice->customer?->name ?? 'Sundry Debtors',
                    'narration' => ($credit ? 'Credit note' : 'Invoice') . ' ' . $invoice->invoice_no . ($invoice->job ? ' for job ' . $invoice->job->job_no : ''),
                    'entries' => $entries,
                ]);
            });
    }

    /** @return Collection<int, Voucher> */
    private function purchases(string $from, string $to): Collection
    {
        return VendorBill::query()->whereIn('status', ['approved', 'part_paid', 'paid'])->whereBetween('bill_date', [$from, $to])
            ->with(['vendor', 'job'])->orderBy('bill_date')->orderBy('id')->get()
            ->map(function (VendorBill $bill) {
                $rate = (float) ($bill->exchange_rate ?: 1);
                $inr = fn ($amount) => round((float) $amount * $rate, 2);

                return $this->balanced([
                    'type' => 'Purchase', 'date' => $bill->bill_date->format('Y-m-d'), 'number' => $bill->bill_no,
                    'party' => $bill->vendor?->name ?? 'Sundry Creditors',
                    'narration' => 'Bill ' . $bill->bill_no . ($bill->job ? ' for job ' . $bill->job->job_no : ''),
                    'entries' => [
                        ['ledger' => $this->ledger('accounts.purchase_ledger'), 'amount' => $inr($bill->basic_amount)],
                        ['ledger' => $this->ledger('accounts.input_cgst'), 'amount' => $inr($bill->cgst_amount)],
                        ['ledger' => $this->ledger('accounts.input_sgst'), 'amount' => $inr($bill->sgst_amount)],
                        ['ledger' => $this->ledger('accounts.input_igst'), 'amount' => $inr($bill->igst_amount)],
                        ['ledger' => $this->ledger('accounts.tds_payable'), 'amount' => -$inr($bill->tds_amount)],
                        ['ledger' => $bill->vendor?->name ?? 'Sundry Creditors', 'amount' => -$inr($bill->payable_amount)],
                    ],
                ]);
            });
    }

    /** @return Collection<int, Voucher> */
    private function receipts(string $from, string $to): Collection
    {
        return Receipt::query()->whereBetween('receipt_date', [$from, $to])->with(['customer', 'allocations'])->orderBy('receipt_date')->orderBy('id')->get()
            ->map(function (Receipt $receipt) {
                $cash = round((float) $receipt->amount * (float) ($receipt->exchange_rate ?: 1), 2);
                $tds = round((float) $receipt->allocations->sum('tds_amount'), 2);
                $party = $receipt->customer?->name ?? 'Sundry Debtors';

                return $this->balanced([
                    'type' => 'Receipt', 'date' => $receipt->receipt_date->format('Y-m-d'), 'number' => $receipt->receipt_no, 'party' => $party,
                    'narration' => 'Receipt ' . $receipt->receipt_no . ($receipt->reference_no ? ' (' . $receipt->reference_no . ')' : ''),
                    'entries' => [
                        ['ledger' => $this->ledger('accounts.bank'), 'amount' => $cash],
                        ['ledger' => $this->ledger('accounts.tds_receivable'), 'amount' => $tds],
                        ['ledger' => $party, 'amount' => -($cash + $tds)],
                    ],
                ]);
            });
    }

    /** @return Collection<int, Voucher> */
    private function payments(string $from, string $to): Collection
    {
        return VendorPayment::query()->whereBetween('payment_date', [$from, $to])->with('vendor')->orderBy('payment_date')->orderBy('id')->get()
            ->map(function (VendorPayment $payment) {
                $amount = round((float) $payment->amount, 2);
                $party = $payment->vendor?->name ?? 'Sundry Creditors';

                return $this->balanced([
                    'type' => 'Payment', 'date' => $payment->payment_date->format('Y-m-d'), 'number' => $payment->payment_no, 'party' => $party,
                    'narration' => 'Payment ' . $payment->payment_no . ($payment->reference_no ? ' (' . $payment->reference_no . ')' : ''),
                    'entries' => [
                        ['ledger' => $party, 'amount' => $amount],
                        ['ledger' => $this->ledger('accounts.bank'), 'amount' => -$amount],
                    ],
                ]);
            });
    }

    /**
     * Drops empty lines and puts any difference (from converting a foreign-currency document) on the round-off ledger, so
     * every voucher balances to the paisa.
     *
     * @param  Voucher  $voucher
     * @return Voucher
     */
    private function balanced(array $voucher): array
    {
        $voucher['entries'] = array_values(array_filter($voucher['entries'], fn ($e) => abs($e['amount']) >= 0.005));
        $difference = round(array_sum(array_column($voucher['entries'], 'amount')), 2);

        if (abs($difference) >= 0.005) {
            $voucher['entries'][] = ['ledger' => $this->ledger('accounts.round_off'), 'amount' => -$difference];
        }

        return $voucher;
    }

    /** Tally "Import Data" XML for the vouchers. Debits carry a negative amount with ISDEEMEDPOSITIVE Yes, credits a positive one with No. */
    public function tallyXml(Collection $vouchers): string
    {
        $xml = new \XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('ENVELOPE');
        $xml->startElement('HEADER');
        $xml->writeElement('TALLYREQUEST', 'Import Data');
        $xml->endElement();
        $xml->startElement('BODY');
        $xml->startElement('IMPORTDATA');
        $xml->startElement('REQUESTDESC');
        $xml->writeElement('REPORTNAME', 'Vouchers');

        if ($company = $this->ledger('accounts.company')) {
            $xml->startElement('STATICVARIABLES');
            $xml->writeElement('SVCURRENTCOMPANY', $company);
            $xml->endElement();
        }

        $xml->endElement();
        $xml->startElement('REQUESTDATA');

        foreach ($vouchers as $voucher) {
            $xml->startElement('TALLYMESSAGE');
            $xml->writeAttribute('xmlns:UDF', 'TallyUDF');
            $xml->startElement('VOUCHER');
            $xml->writeAttribute('VCHTYPE', $voucher['type']);
            $xml->writeAttribute('ACTION', 'Create');
            $xml->writeAttribute('OBJVIEW', 'Accounting Voucher View');
            $xml->writeElement('DATE', str_replace('-', '', $voucher['date']));
            $xml->writeElement('VOUCHERTYPENAME', $voucher['type']);
            $xml->writeElement('VOUCHERNUMBER', $voucher['number']);
            $xml->writeElement('PARTYLEDGERNAME', $voucher['party']);
            $xml->writeElement('NARRATION', $voucher['narration']);

            foreach ($voucher['entries'] as $entry) {
                $debit = $entry['amount'] > 0;
                $xml->startElement('ALLLEDGERENTRIES.LIST');
                $xml->writeElement('LEDGERNAME', $entry['ledger']);
                $xml->writeElement('ISDEEMEDPOSITIVE', $debit ? 'Yes' : 'No');
                $xml->writeElement('AMOUNT', number_format($debit ? -$entry['amount'] : abs($entry['amount']), 2, '.', ''));
                $xml->endElement();
            }

            $xml->endElement();
            $xml->endElement();
        }

        $xml->endElement();
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();

        return $xml->outputMemory();
    }

    /** One row per ledger line, for checking the export in Excel before importing it. @return array<int, array<int, mixed>> */
    public function rows(Collection $vouchers): array
    {
        $rows = [];

        foreach ($vouchers as $voucher) {
            foreach ($voucher['entries'] as $entry) {
                $rows[] = [$voucher['date'], $voucher['type'], $voucher['number'], $voucher['party'], $entry['ledger'], $entry['amount'] > 0 ? $entry['amount'] : null, $entry['amount'] < 0 ? -$entry['amount'] : null, $voucher['narration']];
            }
        }

        return $rows;
    }
}
