{{--
    The job financial statement's sections, shared by the screen and the PDF (plain tables, styled by each wrapper).
    $s is App\Services\Jobs\JobStatement::for($job).
--}}
@php
    $m = $s['summary'];
    $rs = fn ($v) => $v === null ? '—' : \App\Support\Format::money($v);
    $basis = fn ($b) => ucfirst(str_replace('_', ' ', (string) $b));
    $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 3), '0'), '.');
    $sheet = $s['sales']['sheet'];
@endphp

{{-- 1. Summary --}}
<h3 class="st-h">1. Summary</h3>
<table class="st-table st-summary">
    <tr><th>Revenue (cost sheet)</th><td class="r">{{ $rs($m['revenue']) }}</td><th>Invoiced (before GST)</th><td class="r">{{ $rs($m['billed_basic']) }}</td></tr>
    <tr><th>Cost (approved)</th><td class="r">{{ $rs($m['cost']) }}</td><th>Invoiced (with GST)</th><td class="r">{{ $rs($m['billed_total']) }}</td></tr>
    <tr><th>Profit</th><td class="r st-strong {{ $m['profit'] < 0 ? 'st-neg' : '' }}">{{ $rs($m['profit']) }}</td><th>Received</th><td class="r">{{ $rs($m['received']) }}</td></tr>
    <tr><th>Margin</th><td class="r st-strong">{{ $m['margin_percent'] !== null ? $m['margin_percent'] . ' %' : '—' }}</td><th>Customer TDS</th><td class="r">{{ $rs($m['customer_tds']) }}</td></tr>
    <tr><th>Cost waiting approval</th><td class="r">{{ $rs($m['cost_waiting']) }}</td><th>Still to collect</th><td class="r st-strong">{{ $rs($m['to_collect']) }}</td></tr>
    <tr><th>Approved cost not yet billed by vendors</th><td class="r">{{ $rs($m['cost_not_billed_by_vendor']) }}</td><th>Still owed to vendors</th><td class="r st-strong">{{ $rs($m['vendor_owed']) }}</td></tr>
</table>

@php
    $warnings = array_filter([
        $s['sales']['preview'] ? 'No cost sheet is built yet: revenue and cost below are what it would show if built now.' : null,
        $s['sales']['stale'] ? 'The cost sheet is out of date. Built: revenue ' . $rs($s['sales']['stale']['sale']) . ', cost ' . $rs($s['sales']['stale']['cost'])
            . '. As things stand now: revenue ' . $rs($s['sales']['stale']['now_sale']) . ', cost ' . $rs($s['sales']['stale']['now_cost'])
            . ' (costs approved, trucks placed or detention added after it was built). Rebuild it on the job\'s Cost and Sell tab.' : null,
        $m['not_billed'] > 0 ? 'Revenue not invoiced yet: ' . $rs($m['not_billed']) . '.' : null,
        $m['over_billed'] > 0 ? 'Invoiced ' . $rs($m['over_billed']) . ' more than the cost sheet\'s revenue: check for a duplicate invoice or a charge missing from the cost sheet (see section 5).' : null,
        $m['cost_waiting'] > 0 ? 'Costs of ' . $rs($m['cost_waiting']) . ' are waiting for approval and are not in the cost yet.' : null,
    ]);
@endphp
@if ($warnings)
    <div class="st-warn">
        @foreach ($warnings as $w)<div>&#9888; {{ $w }}</div>@endforeach
    </div>
@endif

{{-- 2. The job --}}
<h3 class="st-h">2. Job details</h3>
<table class="st-table st-kv">
    @foreach (array_chunk($s['overview'], 2, true) as $pair)
        <tr>
            @foreach ($pair as $label => $value)<th>{{ $label }}</th><td>{{ $value }}</td>@endforeach
            @if (count($pair) === 1)<th></th><td></td>@endif
        </tr>
    @endforeach
</table>

{{-- 3. The agreed price --}}
<h3 class="st-h">3. Agreed price (quotation {{ $s['job']->quotation?->quotation_no ?? '—' }})</h3>
@if ($s['quoted']->isEmpty())
    <p class="st-muted">This job was not booked from a quotation.</p>
@else
    <table class="st-table">
        <thead><tr><th>Charge</th><th>Description</th><th>Vehicle type</th><th>Basis</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Amount</th></tr></thead>
        <tbody>
            @foreach ($s['quoted'] as $l)
                <tr><td>{{ $l['head'] }}</td><td>{{ $l['description'] }}</td><td>{{ $l['vehicle_type'] ?? '—' }}</td><td>{{ $basis($l['basis']) }}</td>
                    <td class="r">{{ $qty($l['quantity']) }}</td><td class="r">{{ $rs($l['rate']) }}</td><td class="r">{{ $rs($l['amount']) }}</td></tr>
            @endforeach
        </tbody>
        <tfoot><tr><th colspan="6" class="r">Quoted total</th><th class="r">{{ $rs($s['quoted']->sum('amount')) }}</th></tr></tfoot>
    </table>
@endif

{{-- 4. Revenue and cost, line by line --}}
<h3 class="st-h">4. Revenue and cost by line
    <span class="st-muted">({{ $sheet ? 'cost sheet ' . ($sheet->ref_no ?: '#' . $sheet->id) . ', revision ' . $sheet->revision . ', ' . ucfirst($sheet->status) . ', built ' . \App\Support\Format::date($sheet->created_at) : 'preview: not built yet' }})</span></h3>
<table class="st-table">
    <thead><tr><th>Charge</th><th>Description</th><th>Basis</th><th class="r">Qty</th><th class="r">Sale rate</th><th class="r">Revenue</th><th class="r">Cost rate</th><th class="r">Cost</th><th class="r">Margin</th></tr></thead>
    <tbody>
        @forelse ($s['sales']['lines'] as $l)
            <tr><td>{{ $l['head'] }}@if ($l['manual']) <span class="st-muted">(added by hand)</span>@endif</td><td>{{ $l['description'] }}</td><td>{{ $basis($l['basis']) }}</td>
                <td class="r">{{ $qty($l['quantity']) }}</td><td class="r">{{ $rs($l['sale_rate']) }}</td><td class="r">{{ $rs($l['sale']) }}</td>
                <td class="r">{{ $rs($l['cost_rate']) }}</td><td class="r">{{ $rs($l['cost']) }}</td><td class="r {{ $l['margin'] < 0 ? 'st-neg' : '' }}">{{ $rs($l['margin']) }}</td></tr>
        @empty
            <tr><td colspan="9" class="st-muted">No lines.</td></tr>
        @endforelse
    </tbody>
    <tfoot><tr><th colspan="5" class="r">Total</th><th class="r">{{ $rs($m['revenue']) }}</th><th></th><th class="r">{{ $rs($m['cost']) }}</th><th class="r">{{ $rs($m['profit']) }}</th></tr></tfoot>
</table>

{{-- 5. Billing against the cost sheet --}}
<h3 class="st-h">5. Billing against the cost sheet, by charge</h3>
<table class="st-table">
    <thead><tr><th>Charge</th><th class="r">Revenue (cost sheet)</th><th class="r">Invoiced (before GST)</th><th class="r">Still to invoice</th></tr></thead>
    <tbody>
        @forelse ($s['billingByHead'] as $b)
            <tr><td>{{ $b['head'] }}</td><td class="r">{{ $rs($b['sale']) }}</td><td class="r">{{ $rs($b['billed']) }}</td>
                <td class="r {{ $b['difference'] < 0 ? 'st-neg' : '' }}">{{ $rs($b['difference']) }}@if ($b['difference'] < 0) <span class="st-muted">(over-billed)</span>@endif</td></tr>
        @empty
            <tr><td colspan="4" class="st-muted">Nothing to compare yet.</td></tr>
        @endforelse
    </tbody>
</table>

{{-- 6. Units --}}
<h3 class="st-h">6. {{ \App\Support\UnitLabels::title($s['job']->operation_type, true) }}: what happened to each</h3>
<table class="st-table">
    <thead><tr><th>Unit</th><th>Type</th><th>Transporter</th><th>LR</th><th>Status</th><th>First milestone</th><th>Latest milestone</th><th class="r">Done</th><th>Weight</th><th>POD</th><th class="r">Detention payable</th><th class="r">Detention billable</th><th class="r">Parking</th></tr></thead>
    <tbody>
        @forelse ($s['units'] as $u)
            <tr><td class="st-strong">{{ $u['unit'] }}</td><td>{{ $u['type'] ?? '—' }}</td><td>{{ $u['transporter'] ?? '—' }}</td><td>{{ $u['lr_no'] ?? '—' }}</td><td>{{ $u['status'] }}</td>
                <td>{{ $u['first'] ?? '—' }}</td><td>{{ $u['last'] ?? '—' }}</td><td class="r">{{ $u['progress'] }}%</td><td>{{ $u['weight'] ?? '—' }}</td><td>{{ $u['pod'] ?? '—' }}</td>
                <td class="r">{{ $u['detention_payable'] ? $rs($u['detention_payable']) : '—' }}</td><td class="r">{{ $u['detention_billable'] ? $rs($u['detention_billable']) : '—' }}</td>
                <td class="r">{{ $u['parking'] ? $rs($u['parking']) : '—' }}</td></tr>
        @empty
            <tr><td colspan="13" class="st-muted">No units on this job yet.</td></tr>
        @endforelse
    </tbody>
</table>

{{-- 7. Trucks: cost and sell --}}
@if ($s['trucks']->isNotEmpty())
    <h3 class="st-h">7. Trucks: cost and sell</h3>
    <table class="st-table">
        <thead><tr><th>LR</th><th>Vehicle</th><th>Transporter</th><th class="r">Weight (MT)</th><th class="r">Sell</th><th class="r">Freight</th><th class="r">LR charges</th><th class="r">Margin</th><th class="r">Advance</th><th class="r">TDS</th><th class="r">Debit</th><th class="r">Balance</th><th>Balance paid</th><th>Expense</th></tr></thead>
        <tbody>
            @foreach ($s['trucks'] as $t)
                <tr><td>{{ $t['lr']->lr_no }}</td><td>{{ $t['lr']->vehicle_no }}</td><td>{{ $t['transporter'] }}</td><td class="r">{{ $t['weight_mt'] ? $qty($t['weight_mt']) : '—' }}</td>
                    <td class="r">{{ $rs($t['sell']) }}@if ($t['sell_source'] === 'quoted') <span class="st-muted">quoted</span>@endif</td><td class="r">{{ $rs($t['freight']) }}</td>
                    <td class="r">{{ $t['charges'] ? $rs($t['charges']) : '—' }}</td><td class="r {{ ($t['margin'] ?? 0) < 0 ? 'st-neg' : '' }}">{{ $rs($t['margin']) }}</td>
                    <td class="r">{{ $rs($t['advance']) }}</td><td class="r">{{ $rs($t['tds']) }}</td><td class="r">{{ $rs($t['debit']) }}</td><td class="r">{{ $rs($t['balance']) }}</td>
                    <td>{{ $t['balance_paid_on'] ? \App\Support\Format::date($t['balance_paid_on']) : '—' }}</td><td>{{ $t['expense'] }}</td></tr>
            @endforeach
        </tbody>
        <tfoot><tr><th colspan="4" class="r">Total</th><th class="r">{{ $rs($s['trucks']->sum('sell')) }}</th><th class="r">{{ $rs($s['trucks']->sum('freight')) }}</th>
            <th class="r">{{ $rs($s['trucks']->sum('charges')) }}</th><th class="r">{{ $rs($s['trucks']->sum('margin')) }}</th><th class="r">{{ $rs($s['trucks']->sum('advance')) }}</th>
            <th class="r">{{ $rs($s['trucks']->sum('tds')) }}</th><th class="r">{{ $rs($s['trucks']->sum('debit')) }}</th><th class="r">{{ $rs($s['trucks']->sum('balance')) }}</th><th colspan="2"></th></tr></tfoot>
    </table>
@endif

{{-- 8. Every cost --}}
<h3 class="st-h">8. Every cost booked on the job</h3>
<table class="st-table">
    <thead><tr><th>Booked</th><th>Charge</th><th>Details</th><th>Vendor</th><th>Unit / LR</th><th class="r">Amount</th><th class="r">GST</th><th class="r">Total</th><th>Status</th><th>Vendor bill</th></tr></thead>
    <tbody>
        @forelse ($s['expenses']['rows'] as $e)
            <tr class="{{ $e['status'] === 'rejected' ? 'st-muted' : '' }}"><td>{{ \App\Support\Format::date($e['date']) }}</td><td>{{ $e['head'] }}</td><td>{{ $e['narration'] }}</td><td>{{ $e['vendor'] ?? '—' }}</td>
                <td>{{ trim(($e['vehicle'] ?? '') . ($e['lr_no'] ? ' / LR ' . $e['lr_no'] : ''), ' /') ?: '—' }}</td><td class="r">{{ $rs($e['basic']) }}</td><td class="r">{{ $rs($e['gst']) }}</td><td class="r">{{ $rs($e['total']) }}</td>
                <td>{{ ['draft' => 'Draft', 'submitted' => 'Waiting approval', 'approved' => 'Approved', 'rejected' => 'Sent back'][$e['status']] ?? $e['status'] }}</td><td>{{ $e['vendor_bill_no'] ?? '—' }}</td></tr>
        @empty
            <tr><td colspan="10" class="st-muted">No costs booked yet.</td></tr>
        @endforelse
    </tbody>
    <tfoot><tr><th colspan="5" class="r">Approved</th><th class="r">{{ $rs($s['expenses']['rows']->where('status', 'approved')->sum('basic')) }}</th><th class="r">{{ $rs($s['expenses']['rows']->where('status', 'approved')->sum('gst')) }}</th><th class="r">{{ $rs($s['expenses']['rows']->where('status', 'approved')->sum('total')) }}</th><th colspan="2"></th></tr></tfoot>
</table>

{{-- 9 / 10. Detention and parking --}}
<h3 class="st-h">9. Detention</h3>
<table class="st-table">
    <thead><tr><th>Unit</th><th>Clock from</th><th>Clock to</th><th class="r">Days</th><th class="r">Payable (to transporter)</th><th class="r">Billable (to customer)</th><th class="r">Margin</th><th>Approved</th></tr></thead>
    <tbody>
        @forelse ($s['detention'] as $d)
            <tr><td>{{ $d['unit'] }}</td><td>{{ $d['from'] }}</td><td>{{ $d['to'] }}</td><td class="r">{{ $d['days'] }}</td><td class="r">{{ $rs($d['payable']) }}</td><td class="r">{{ $rs($d['billable']) }}</td><td class="r">{{ $rs($d['margin']) }}</td><td>{{ $d['approved'] ? 'Yes' : 'No' }}</td></tr>
        @empty
            <tr><td colspan="8" class="st-muted">No detention on this job.</td></tr>
        @endforelse
    </tbody>
</table>

<h3 class="st-h">10. Parking</h3>
<table class="st-table">
    <thead><tr><th>Unit</th><th>Yard</th><th>Vendor</th><th>Slip</th><th>In</th><th>Out</th><th class="r">Amount</th><th>Billable</th></tr></thead>
    <tbody>
        @forelse ($s['parking'] as $p)
            <tr><td>{{ $p['unit'] }}</td><td>{{ $p['yard'] ?? '—' }}</td><td>{{ $p['vendor'] ?? '—' }}</td><td>{{ $p['slip'] ?? '—' }}</td><td>{{ $p['in'] }}</td><td>{{ $p['out'] ?? '—' }}</td><td class="r">{{ $rs($p['amount']) }}</td><td>{{ $p['billable'] ? 'Yes' : 'No' }}</td></tr>
        @empty
            <tr><td colspan="8" class="st-muted">No parking on this job.</td></tr>
        @endforelse
    </tbody>
</table>

{{-- 11 / 12. Billing --}}
<h3 class="st-h">11. Invoices and notes</h3>
<table class="st-table">
    <thead><tr><th>Number</th><th>Type</th><th>Date</th><th>Status</th><th class="r">Before GST</th><th class="r">GST</th><th class="r">Total</th><th class="r">Received</th><th class="r">TDS</th><th class="r">Outstanding</th></tr></thead>
    <tbody>
        @forelse ($s['invoices']['rows'] as $i)
            <tr><td class="st-strong">{{ $i['invoice']->invoice_no }}</td><td>{{ $i['type'] }}</td><td>{{ \App\Support\Format::date($i['invoice']->invoice_date) }}</td><td>{{ ucfirst(str_replace('_', ' ', $i['invoice']->status)) }}</td>
                <td class="r">{{ $rs($i['signed_basic']) }}</td><td class="r">{{ $rs($i['gst']) }}</td><td class="r">{{ $rs($i['signed_total']) }}</td><td class="r">{{ $rs($i['received']) }}</td><td class="r">{{ $rs($i['tds']) }}</td><td class="r">{{ $rs($i['outstanding']) }}</td></tr>
        @empty
            <tr><td colspan="10" class="st-muted">Nothing invoiced yet.</td></tr>
        @endforelse
    </tbody>
    <tfoot><tr><th colspan="4" class="r">Total</th><th class="r">{{ $rs($m['billed_basic']) }}</th><th></th><th class="r">{{ $rs($m['billed_total']) }}</th><th class="r">{{ $rs($m['received']) }}</th><th class="r">{{ $rs($m['customer_tds']) }}</th><th class="r">{{ $rs($m['to_collect']) }}</th></tr></tfoot>
</table>

<h3 class="st-h">12. What was billed, line by line</h3>
<table class="st-table">
    <thead><tr><th>Invoice</th><th>Charge</th><th>Description</th><th>Unit</th><th>SAC</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Before GST</th><th class="r">GST</th><th class="r">Total</th></tr></thead>
    <tbody>
        @forelse ($s['invoiceLines'] as $l)
            <tr><td>{{ $l['invoice_no'] }}</td><td>{{ $l['head'] }}</td><td>{{ $l['narration'] }}</td><td>{{ $l['unit'] ?? '—' }}</td><td>{{ $l['sac'] ?? '—' }}</td>
                <td class="r">{{ $qty($l['quantity']) }}</td><td class="r">{{ $rs($l['rate']) }}</td><td class="r">{{ $rs($l['basic']) }}</td><td class="r">{{ $rs($l['gst']) }}</td><td class="r">{{ $rs($l['total']) }}</td></tr>
        @empty
            <tr><td colspan="10" class="st-muted">Nothing invoiced yet.</td></tr>
        @endforelse
    </tbody>
</table>

{{-- 13. Receipts --}}
<h3 class="st-h">13. Money received</h3>
<table class="st-table">
    <thead><tr><th>Receipt</th><th>Date</th><th>Mode</th><th>Reference</th><th>Against invoice</th><th class="r">Amount</th><th class="r">TDS deducted</th></tr></thead>
    <tbody>
        @forelse ($s['receipts'] as $r)
            <tr><td>{{ $r['receipt_no'] }}</td><td>{{ $r['date'] }}</td><td>{{ $r['mode'] ?? '—' }}</td><td>{{ $r['reference'] ?? '—' }}</td><td>{{ $r['invoice_no'] }}</td><td class="r">{{ $rs($r['amount']) }}</td><td class="r">{{ $rs($r['tds']) }}</td></tr>
        @empty
            <tr><td colspan="7" class="st-muted">Nothing received yet.</td></tr>
        @endforelse
    </tbody>
</table>

{{-- 14. Vendor bills --}}
<h3 class="st-h">14. Vendor bills</h3>
<table class="st-table">
    <thead><tr><th>Bill no</th><th>Vendor</th><th>Date</th><th>Status</th><th class="r">Total</th><th class="r">TDS</th><th class="r">Payable</th><th class="r">Paid</th><th class="r">Balance</th></tr></thead>
    <tbody>
        @forelse ($s['vendorBills'] as $b)
            <tr><td>{{ $b['bill']->bill_no }}</td><td>{{ $b['vendor'] }}</td><td>{{ \App\Support\Format::date($b['bill']->bill_date) }}</td><td>{{ ucfirst(str_replace('_', ' ', (string) $b['bill']->status)) }}</td>
                <td class="r">{{ $rs($b['total']) }}</td><td class="r">{{ $rs($b['tds']) }}</td><td class="r">{{ $rs($b['payable']) }}</td><td class="r">{{ $rs($b['paid']) }}</td><td class="r">{{ $rs($b['balance']) }}</td></tr>
        @empty
            <tr><td colspan="9" class="st-muted">No vendor bills yet.</td></tr>
        @endforelse
    </tbody>
    <tfoot><tr><th colspan="8" class="r">Still owed to vendors</th><th class="r">{{ $rs($m['vendor_owed']) }}</th></tr></tfoot>
</table>
