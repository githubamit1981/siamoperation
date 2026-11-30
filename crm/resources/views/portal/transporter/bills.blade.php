@extends('layouts.portal')

@section('title', 'Bills & payments')

@section('content')
    <div class="page-head"><div><h1>Bills &amp; payments</h1><p>Your bills to the company, and how much of each has been paid.</p></div></div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Bill</th><th>Date</th><th class="d-none d-md-table-cell">Job</th><th class="text-end">Payable</th><th class="text-end">Paid</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($bills as $bill)
                        <tr>
                            <td class="num fw-650">{{ $bill->bill_no }}</td>
                            <td class="num">@shortdate($bill->bill_date)</td>
                            <td class="d-none d-md-table-cell num">{{ $bill->job?->job_no ?? '—' }}</td>
                            <td class="text-end num">@money($bill->payable_amount)</td>
                            <td class="text-end num">@money($bill->paid_amount)</td>
                            <td><span class="badge-soft badge-{{ \App\Support\Format::statusTone($bill->status) }}">{{ ucfirst(str_replace('_', ' ', $bill->status)) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted-2 py-5">No bills yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body pt-3">{{ $bills->links() }}</div>
    </div>
@endsection
