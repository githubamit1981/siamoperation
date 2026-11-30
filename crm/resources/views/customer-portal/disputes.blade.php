@extends('layouts.app')

@section('title', 'Invoice disputes')

@section('content')
    @include('customer-portal._tabs')

    @include('customer-portal._filter', ['route' => 'customer-portal.disputes', 'options' => ['open' => 'Open', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'all' => 'All']])

    <div class="alert alert-info py-2" style="font-size:.84rem;">Payment reminders for a disputed invoice are paused until the dispute is resolved. If you accept a dispute and the amount changes, raise a credit note from the invoice.</div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Invoice</th><th>Customer</th><th>Reason</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td><a href="{{ route('invoices.show', $invoice) }}" class="table-link num">{{ $invoice->invoice_no }}</a><div class="text-muted-2 num" style="font-size:.74rem;">₹ @money($invoice->grand_total_inr) &middot; {{ $invoice->job?->job_no }}</div></td>
                            <td>{{ $invoice->customer?->name }}<div class="text-muted-2" style="font-size:.72rem;">{{ $invoice->disputed_at?->format('d M Y H:i') }}</div></td>
                            <td style="font-size:.86rem; max-width: 320px;">{{ $invoice->dispute_reason }}@if ($invoice->dispute_resolution)<div class="text-muted-2 mt-1" style="font-size:.78rem;"><strong>Resolution:</strong> {{ $invoice->dispute_resolution }}</div>@endif</td>
                            <td><span class="badge-soft badge-{{ ['open' => 'amber', 'accepted' => 'green', 'rejected' => 'red'][$invoice->dispute_status] }}">{{ \App\Models\Invoice::DISPUTE_STATUSES[$invoice->dispute_status] }}</span></td>
                            <td style="min-width: 260px;">
                                @if ($invoice->isDisputed())
                                    @can('customer_portal.edit')
                                        <form method="POST" action="{{ route('customer-portal.disputes.resolve', $invoice) }}">
                                            @csrf
                                            <textarea name="resolution" rows="2" class="form-control form-control-sm mb-1" placeholder="What was decided (the customer sees this)" required></textarea>
                                            <div class="d-flex gap-1">
                                                <button name="decision" value="accepted" class="btn btn-sm btn-success">Accept</button>
                                                <button name="decision" value="rejected" class="btn btn-sm btn-outline-danger">Reject</button>
                                            </div>
                                        </form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty-state"><i class="bi bi-exclamation-diamond"></i><p>No disputes here.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $invoices->links() }}</div>
@endsection
