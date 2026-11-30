@extends('layouts.app')

@section('title', 'Accounts export')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>Accounts export</h1>
            <p>Vouchers for the accounts package, {{ \App\Support\Format::date($from) }} to {{ \App\Support\Format::date($to) }}. Tally stays the book of record; this saves typing the same figures twice.</p>
        </div>
        <div class="d-flex gap-2">
            @can('reports.export')
            <a data-download data-share href="{{ request()->fullUrlWithQuery(['export' => 'xml']) }}" class="btn btn-primary"><i class="bi bi-file-earmark-code me-1"></i> Tally XML</a>
            <a data-download data-share href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1"></i> Excel check sheet</a>
            @endcan
            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Reports</a>
        </div>
    </div>

    <div class="alert alert-warning no-print">
        <strong>Try it on a practice company in Tally first.</strong> The ledger names must match the ones in your books exactly; set them under
        <a href="{{ route('settings.index') }}">Settings &rsaquo; Accounts export</a>. A voucher whose party has no ledger of that name will be refused by Tally, so create customer and vendor ledgers with the same names as here.
    </div>

    <div class="card mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-6 col-md-2"><label class="form-label" for="from">From</label><input id="from" type="date" name="from" value="{{ $from }}" class="form-control"></div>
                <div class="col-6 col-md-2"><label class="form-label" for="to">To</label><input id="to" type="date" name="to" value="{{ $to }}" class="form-control"></div>
                <div class="col-12 col-md-6 d-flex flex-wrap gap-3 align-items-center">
                    @foreach (['sales' => 'Sales and credit notes', 'purchases' => 'Purchases', 'receipts' => 'Receipts', 'payments' => 'Payments'] as $value => $label)
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="kinds[]" value="{{ $value }}" id="k-{{ $value }}" @checked(in_array($value, $kinds, true))><label class="form-check-label" for="k-{{ $value }}">{{ $label }}</label></div>
                    @endforeach
                </div>
                <div class="col-12 col-md-2 d-grid"><button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Preview</button></div>
            </form>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3">
        @forelse ($counts as $type => $count)<span class="badge-soft badge-blue">{{ $type }} <strong class="num">{{ $count }}</strong></span>@empty<span class="text-muted-2">No vouchers in this period.</span>@endforelse
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Date</th><th>Voucher</th><th>Party</th><th>Ledger</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead>
                <tbody>
                    @foreach ($vouchers as $voucher)
                        @foreach ($voucher['entries'] as $i => $entry)
                            <tr>
                                @if ($i === 0)
                                    <td class="num" rowspan="{{ count($voucher['entries']) }}">@shortdate($voucher['date'])</td>
                                    <td rowspan="{{ count($voucher['entries']) }}"><strong>{{ $voucher['type'] }}</strong><div class="num text-muted-2" style="font-size: .76rem;">{{ $voucher['number'] }}</div></td>
                                    <td rowspan="{{ count($voucher['entries']) }}">{{ $voucher['party'] }}</td>
                                @endif
                                <td>{{ $entry['ledger'] }}</td>
                                <td class="text-end num">{{ $entry['amount'] > 0 ? \App\Support\Format::money($entry['amount']) : '' }}</td>
                                <td class="text-end num">{{ $entry['amount'] < 0 ? \App\Support\Format::money(-$entry['amount']) : '' }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
