@extends('layouts.app')

@section('title', 'Payments reported by customers')

@section('content')
    @include('customer-portal._tabs')

    @include('customer-portal._filter', ['route' => 'customer-portal.payments', 'options' => ['submitted' => 'To check', 'confirmed' => 'Confirmed', 'rejected' => 'Not matched', 'all' => 'All']])

    <div class="alert alert-info py-2" style="font-size:.84rem;">A payment advice changes nothing in the accounts by itself. Check it against the bank, then <strong>Record receipt</strong>: the receipt form opens filled in, and saving it confirms the advice and tells the customer.</div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Payment</th><th>Customer</th><th>Against</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($advices as $advice)
                        <tr>
                            <td>
                                <span class="num fw-650">{{ $advice->reference_no }}</span>
                                <div class="text-muted-2" style="font-size:.74rem;">{{ $advice->mode ?? 'Transfer' }} &middot; paid {{ $advice->paid_on?->format('d M Y') }}</div>
                                @if ($advice->file_path)<a data-download href="{{ route('customer-portal.payments.file', $advice) }}" style="font-size:.78rem;"><i class="bi bi-paperclip"></i> {{ $advice->original_name }}</a>@endif
                                @if ($advice->note)<div class="text-muted-2" style="font-size:.74rem;">"{{ $advice->note }}"</div>@endif
                            </td>
                            <td>{{ $advice->customer?->name }}<div class="text-muted-2" style="font-size:.72rem;">{{ $advice->submitter?->name }}, {{ $advice->created_at->format('d M H:i') }}</div></td>
                            <td>@if ($advice->invoice)<a href="{{ route('invoices.show', $advice->invoice) }}" class="table-link num">{{ $advice->invoice->invoice_no }}</a>@else<span class="text-muted-2">On account</span>@endif</td>
                            <td class="text-end num fw-650">₹ @money($advice->amount)</td>
                            <td>
                                <span class="badge-soft badge-{{ ['submitted' => 'amber', 'confirmed' => 'green', 'rejected' => 'red'][$advice->status] }}">{{ \App\Models\PaymentAdvice::STATUSES[$advice->status] }}</span>
                                @if ($advice->receipt)<div style="font-size:.74rem;"><a href="{{ route('receipts.show', $advice->receipt) }}">{{ $advice->receipt->receipt_no }}</a></div>@endif
                                @if ($advice->rejection_reason)<div class="text-danger" style="font-size:.72rem;">{{ $advice->rejection_reason }}</div>@endif
                            </td>
                            <td class="text-end" style="min-width: 230px;">
                                @if ($advice->status === 'submitted')
                                    @can('receipts.create')
                                        <a href="{{ route('receipts.create', ['customer_id' => $advice->customer_id, 'payment_advice_id' => $advice->id]) }}" class="btn btn-sm btn-success mb-1"><i class="bi bi-check2-circle me-1"></i> Record receipt</a>
                                        <form method="POST" action="{{ route('customer-portal.payments.reject', $advice) }}" class="d-flex gap-1">
                                            @csrf
                                            <input name="reason" class="form-control form-control-sm" placeholder="Why it does not match" required maxlength="500">
                                            <button class="btn btn-sm btn-outline-danger">Not matched</button>
                                        </form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty-state"><i class="bi bi-cash-coin"></i><p>No payments here.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body pt-3">{{ $advices->links() }}</div>
    </div>
@endsection
