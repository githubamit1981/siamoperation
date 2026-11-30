<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Services\Jobs\JobStatement;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A job's financial statement: on screen, and downloaded as a PDF or an Excel workbook (one tab per section). For those
 * who may see both cost sheets and invoices (Admin and Finance by default); downloading also needs the export right.
 */
class JobStatementController extends Controller
{
    public function __construct(private JobStatement $statement)
    {
    }

    public function show(Request $request, Job $job): View
    {
        $this->authorizeFor($request, $job);

        return view('jobs.statement', ['s' => $this->statement->for($job)]);
    }

    public function download(Request $request, Job $job, string $format)
    {
        $this->authorizeFor($request, $job);
        $this->authorize('cost_sheets.export');
        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 404);

        $s = $this->statement->for($job);
        $name = 'Financial statement ' . str_replace(['/', '\\'], '-', $job->job_no);

        if ($format === 'pdf') {
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('jobs.statement-pdf', ['s' => $s])->setPaper('a4', 'landscape')->download($name . '.pdf');
        }

        return $this->workbook($s, $name . '.xlsx');
    }

    private function authorizeFor(Request $request, Job $job): void
    {
        $this->authorize('cost_sheets.view');
        $this->authorize('invoices.view');
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($job->id)->exists(), 404);
    }

    /** One tab per section, in the order of the screen. Amounts are plain numbers so they add up in Excel. */
    private function workbook(array $s, string $filename): StreamedResponse
    {
        $m = $s['summary'];
        $date = fn ($d) => $d ? \App\Support\Format::date($d) : '';

        $tabs = [
            'Summary' => [['Figure', 'Amount (INR)'], ...array_map(null, [
                'Revenue (cost sheet)', 'Cost (approved)', 'Profit', 'Margin %', 'Cost waiting approval', 'Invoiced before GST', 'Invoiced with GST',
                'Received', 'Customer TDS', 'Still to collect', 'Revenue not invoiced yet', 'Invoiced above the cost sheet', 'Still owed to vendors',
                'Approved cost not yet billed by vendors',
            ], [
                $m['revenue'], $m['cost'], $m['profit'], $m['margin_percent'], $m['cost_waiting'], $m['billed_basic'], $m['billed_total'],
                $m['received'], $m['customer_tds'], $m['to_collect'], $m['not_billed'], $m['over_billed'], $m['vendor_owed'], $m['cost_not_billed_by_vendor'],
            ])],
            'Job details' => [['Field', 'Value'], ...array_map(null, array_keys($s['overview']), array_values($s['overview']))],
            'Agreed price' => [['Charge', 'Description', 'Vehicle type', 'Basis', 'Qty', 'Rate', 'Amount'],
                ...$s['quoted']->map(fn ($l) => [$l['head'], $l['description'], $l['vehicle_type'], $l['basis'], $l['quantity'], $l['rate'], $l['amount']])->all()],
            'Revenue and cost' => [['Charge', 'Description', 'Basis', 'Qty', 'Sale rate', 'Revenue', 'Cost rate', 'Cost', 'Margin', 'Added by hand'],
                ...$s['sales']['lines']->map(fn ($l) => [$l['head'], $l['description'], $l['basis'], $l['quantity'], $l['sale_rate'], $l['sale'], $l['cost_rate'], $l['cost'], $l['margin'], $l['manual'] ? 'Yes' : ''])->all()],
            'Billing vs cost sheet' => [['Charge', 'Revenue (cost sheet)', 'Invoiced before GST', 'Still to invoice'],
                ...$s['billingByHead']->map(fn ($b) => [$b['head'], $b['sale'], $b['billed'], $b['difference']])->all()],
            'Units' => [['Unit', 'Type', 'Transporter', 'LR', 'Status', 'First milestone', 'Latest milestone', 'Done %', 'Weight', 'POD', 'Detention payable', 'Detention billable', 'Parking'],
                ...$s['units']->map(fn ($u) => [$u['unit'], $u['type'], $u['transporter'], $u['lr_no'], $u['status'], $u['first'], $u['last'], $u['progress'], $u['weight'], $u['pod'], $u['detention_payable'], $u['detention_billable'], $u['parking']])->all()],
            'Trucks cost and sell' => [['LR', 'Vehicle', 'Transporter', 'Weight (MT)', 'Sell', 'Sell from', 'Freight', 'LR charges', 'Margin', 'Advance', 'TDS', 'Debit', 'Balance', 'Balance paid on', 'Expense'],
                ...$s['trucks']->map(fn ($t) => [$t['lr']->lr_no, $t['lr']->vehicle_no, $t['transporter'], $t['weight_mt'], $t['sell'], $t['sell_source'], $t['freight'], $t['charges'], $t['margin'], $t['advance'], $t['tds'], $t['debit'], $t['balance'], $date($t['balance_paid_on']), $t['expense']])->all()],
            'Costs' => [['Booked', 'Charge', 'Details', 'Vendor', 'Unit', 'LR', 'Amount', 'GST', 'Total', 'Status', 'Vendor bill'],
                ...$s['expenses']['rows']->map(fn ($e) => [$date($e['date']), $e['head'], $e['narration'], $e['vendor'], $e['vehicle'], $e['lr_no'], $e['basic'], $e['gst'], $e['total'], $e['status'], $e['vendor_bill_no']])->all()],
            'Detention' => [['Unit', 'Clock from', 'Clock to', 'Days', 'Payable', 'Billable', 'Margin', 'Approved'],
                ...$s['detention']->map(fn ($d) => [$d['unit'], $d['from'], $d['to'], $d['days'], $d['payable'], $d['billable'], $d['margin'], $d['approved'] ? 'Yes' : 'No'])->all()],
            'Parking' => [['Unit', 'Yard', 'Vendor', 'Slip', 'In', 'Out', 'Amount', 'Billable'],
                ...$s['parking']->map(fn ($p) => [$p['unit'], $p['yard'], $p['vendor'], $p['slip'], $p['in'], $p['out'], $p['amount'], $p['billable'] ? 'Yes' : 'No'])->all()],
            'Invoices' => [['Number', 'Type', 'Date', 'Status', 'Before GST', 'GST', 'Total', 'Received', 'TDS', 'Outstanding'],
                ...$s['invoices']['rows']->map(fn ($i) => [$i['invoice']->invoice_no, $i['type'], $date($i['invoice']->invoice_date), $i['invoice']->status, $i['signed_basic'], $i['gst'], $i['signed_total'], $i['received'], $i['tds'], $i['outstanding']])->all()],
            'Invoice lines' => [['Invoice', 'Charge', 'Description', 'Unit', 'SAC', 'Qty', 'Rate', 'Before GST', 'GST', 'Total'],
                ...$s['invoiceLines']->map(fn ($l) => [$l['invoice_no'], $l['head'], $l['narration'], $l['unit'], $l['sac'], $l['quantity'], $l['rate'], $l['basic'], $l['gst'], $l['total']])->all()],
            'Receipts' => [['Receipt', 'Date', 'Mode', 'Reference', 'Against invoice', 'Amount', 'TDS deducted'],
                ...$s['receipts']->map(fn ($r) => [$r['receipt_no'], $r['date'], $r['mode'], $r['reference'], $r['invoice_no'], $r['amount'], $r['tds']])->all()],
            'Vendor bills' => [['Bill no', 'Vendor', 'Date', 'Status', 'Total', 'TDS', 'Payable', 'Paid', 'Balance'],
                ...$s['vendorBills']->map(fn ($b) => [$b['bill']->bill_no, $b['vendor'], $date($b['bill']->bill_date), $b['bill']->status, $b['total'], $b['tds'], $b['payable'], $b['paid'], $b['balance']])->all()],
        ];

        return response()->streamDownload(function () use ($tabs) {
            $writer = new Writer();
            $writer->openToFile('php://output');
            $first = true;
            foreach ($tabs as $name => $rows) {
                if (! $first) {
                    $writer->addNewSheetAndMakeItCurrent();
                }
                $writer->getCurrentSheet()->setName(mb_substr($name, 0, 31));
                foreach ($rows as $row) {
                    $writer->addRow(Row::fromValues(array_map(fn ($v) => is_float($v) || is_int($v) || is_string($v) || $v === null ? $v : (string) $v, $row)));
                }
                $first = false;
            }
            $writer->close();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
