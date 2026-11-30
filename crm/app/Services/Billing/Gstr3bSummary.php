<?php

namespace App\Services\Billing;

use App\Models\ExpenseEntry;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;

/**
 * A GSTR-3B style summary for a period: outward supplies by table (3.1a taxable, 3.1b zero-rated, 3.1c nil/exempt,
 * reverse charge), the input tax credit from approved expenses, reverse-charge purchases, and the indicative net tax.
 *
 * Everything is totalled in the database by table, never invoice by invoice or expense by expense: a quarter of a busy
 * year holds hundreds of thousands of lines.
 */
class Gstr3bSummary
{
    /**
     * @return array{
     *   outward: array<string, array{label:string, taxable:float, igst:float, cgst:float, sgst:float}>,
     *   itc: array{igst:float, cgst:float, sgst:float, bills:int},
     *   rcm_inward: array{taxable:float, tax:float, entries:int},
     *   liability: array{igst:float, cgst:float, sgst:float},
     *   invoices: int
     * }
     */
    public function build(string $from, string $to, ?int $billingEntityId = null): array
    {
        $rows = [
            '3.1a' => $this->row('3.1(a) Outward taxable supplies (other than zero-rated, nil-rated and exempt)'),
            '3.1b' => $this->row('3.1(b) Outward taxable supplies, zero-rated (exports)'),
            '3.1c' => $this->row('3.1(c) Other outward supplies, nil-rated or exempt'),
            'rcm' => $this->row('Supplies on which the recipient pays the tax (reverse charge), for CA to place'),
        ];

        $invoices = Invoice::query()
            ->whereIn('invoices.status', ['issued', 'part_paid', 'paid'])
            ->whereIn('invoices.type', ['tax', 'credit_note', 'debit_note'])
            ->underGst()
            ->whereBetween('invoices.invoice_date', [$from, $to])
            ->when($billingEntityId, fn ($q) => $q->where('invoices.billing_entity_id', $billingEntityId));

        // Each line in its table: reverse charge first, then zero-rated invoices, then lines with no tax rate, the rest 3.1(a).
        // A credit note counts negative; amounts are in rupees at the line's rate, else the invoice's.
        $sign = "(CASE WHEN invoices.type = 'credit_note' THEN -1 ELSE 1 END)";
        $rate = 'COALESCE(NULLIF(invoice_lines.exchange_rate, 0), NULLIF(invoices.exchange_rate, 0), 1)';
        $bucket = "CASE WHEN invoice_lines.is_rcm = 1 THEN 'rcm' WHEN invoices.is_zero_rated = 1 THEN '3.1b'
            WHEN COALESCE(invoice_lines.cgst_percent, 0) + COALESCE(invoice_lines.sgst_percent, 0) + COALESCE(invoice_lines.igst_percent, 0) = 0 THEN '3.1c' ELSE '3.1a' END";

        $sums = (clone $invoices)->join('invoice_lines', 'invoice_lines.invoice_id', '=', 'invoices.id')
            ->selectRaw("{$bucket} AS bucket,
                SUM({$sign} * COALESCE(invoice_lines.basic_amount, 0) * {$rate}) AS taxable,
                SUM({$sign} * COALESCE(invoice_lines.igst_amount, 0) * {$rate}) AS igst,
                SUM({$sign} * COALESCE(invoice_lines.cgst_amount, 0) * {$rate}) AS cgst,
                SUM({$sign} * COALESCE(invoice_lines.sgst_amount, 0) * {$rate}) AS sgst")
            ->groupBy('bucket')->get();

        foreach ($sums as $sum) {
            foreach (['taxable', 'igst', 'cgst', 'sgst'] as $field) {
                $rows[$sum->bucket][$field] += (float) $sum->{$field};
            }
        }

        // Input tax credit and reverse-charge purchases come from approved expenses in the period.
        $expenseRate = 'COALESCE(NULLIF(exchange_rate, 0), 1)';
        $hasTax = '(COALESCE(igst_amount, 0) + COALESCE(cgst_amount, 0) + COALESCE(sgst_amount, 0)) > 0';
        $credit = "is_rcm = 0 AND {$hasTax}";
        $expenses = ExpenseEntry::query()
            ->where('status', 'approved')
            ->whereBetween('approved_at', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->when($billingEntityId, fn ($q) => $q->whereHas('job', fn ($j) => $j->where('billing_entity_id', $billingEntityId)))
            ->selectRaw("
                SUM(CASE WHEN is_rcm = 1 THEN COALESCE(basic_amount, 0) * {$expenseRate} ELSE 0 END) AS rcm_taxable,
                SUM(CASE WHEN is_rcm = 1 THEN COALESCE(basic_amount, 0) * COALESCE(rcm_percent, 0) / 100 * {$expenseRate} ELSE 0 END) AS rcm_tax,
                SUM(CASE WHEN is_rcm = 1 THEN 1 ELSE 0 END) AS rcm_entries,
                SUM(CASE WHEN {$credit} THEN COALESCE(igst_amount, 0) * {$expenseRate} ELSE 0 END) AS itc_igst,
                SUM(CASE WHEN {$credit} THEN COALESCE(cgst_amount, 0) * {$expenseRate} ELSE 0 END) AS itc_cgst,
                SUM(CASE WHEN {$credit} THEN COALESCE(sgst_amount, 0) * {$expenseRate} ELSE 0 END) AS itc_sgst,
                SUM(CASE WHEN {$credit} THEN 1 ELSE 0 END) AS itc_bills")
            ->toBase()->first();

        $itc = ['igst' => (float) ($expenses->itc_igst ?? 0), 'cgst' => (float) ($expenses->itc_cgst ?? 0), 'sgst' => (float) ($expenses->itc_sgst ?? 0), 'bills' => (int) ($expenses->itc_bills ?? 0)];
        $rcm = ['taxable' => (float) ($expenses->rcm_taxable ?? 0), 'tax' => (float) ($expenses->rcm_tax ?? 0), 'entries' => (int) ($expenses->rcm_entries ?? 0)];

        $round = fn (array $r) => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $r);

        $outward = array_map($round, $rows);
        $itc = $round($itc);

        return [
            'outward' => $outward,
            'itc' => $itc,
            'rcm_inward' => $round($rcm),
            // Output tax on ordinary taxable supplies less the credit available: what the return would pay in cash,
            // before any set-off rules between heads (IGST credit can pay CGST/SGST) that the CA applies.
            'liability' => [
                'igst' => round($outward['3.1a']['igst'] - $itc['igst'], 2),
                'cgst' => round($outward['3.1a']['cgst'] - $itc['cgst'], 2),
                'sgst' => round($outward['3.1a']['sgst'] - $itc['sgst'], 2),
            ],
            'invoices' => (clone $invoices)->count(),
        ];
    }

    private function row(string $label): array
    {
        return ['label' => $label, 'taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
    }
}
