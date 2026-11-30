@extends('layouts.portal')

@section('title', 'Quotations')

@php use App\Http\Controllers\Portal\CustomerQuotationController as Q; @endphp

@section('content')
    <div class="page-head">
        <div><h1>Quotations</h1><p>Every quotation we have sent you. Accept one here and we will confirm the booking; decline it with a reason and we will come back to you.</p></div>
        <a href="{{ route('portal.requests') }}" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i> Ask for a quotation</a>
    </div>

    <ul class="nav nav-pills mb-3" style="font-size:.88rem;">
        @foreach (['all' => 'All', 'waiting' => 'Waiting for your answer', 'decided' => 'Answered'] as $key => $label)
            <li class="nav-item"><a class="nav-link {{ $show === $key ? 'active' : '' }}" href="{{ route('portal.quotations', ['show' => $key]) }}">{{ $label }}</a></li>
        @endforeach
    </ul>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Quotation</th><th>Date</th><th class="d-none d-md-table-cell">Valid until</th><th class="d-none d-lg-table-cell">Route</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($quotations as $quotation)
                        @php
                            $open = Q::answerable($quotation);
                            $lapsed = $quotation->status === 'sent' && ! $open;
                            [$label, $tone] = match (true) {
                                $open => ['Waiting for your answer', 'amber'],
                                $lapsed, $quotation->status === 'expired' => ['Expired', 'grey'],
                                $quotation->status === 'approved' => ['Accepted', 'green'],
                                $quotation->status === 'converted' => ['Booked', 'green'],
                                $quotation->status === 'rejected' => ['Declined', 'red'],
                                default => [$quotation->statusLabel(), 'grey'],
                            };
                        @endphp
                        <tr>
                            <td>
                                <span class="num fw-650">{{ $quotation->quotation_no }}</span>
                                <div class="text-muted-2" style="font-size:.74rem;">{{ ucfirst($quotation->operation_type) }}{{ $quotation->shipment_type ? ' · ' . ucfirst($quotation->shipment_type) : '' }}
                                    @foreach ($quotation->jobs as $job) &middot; <a href="{{ route('portal.job', $job->id) }}">{{ $job->job_no }}</a>@endforeach</div>
                            </td>
                            <td class="num">@shortdate($quotation->quotation_date)</td>
                            <td class="d-none d-md-table-cell num {{ $open && $quotation->valid_until && $quotation->valid_until->diffInDays(today(), true) <= 3 ? 'text-danger fw-650' : '' }}">@shortdate($quotation->valid_until)</td>
                            <td class="d-none d-lg-table-cell" style="font-size:.84rem;">{{ $quotation->tradeLane?->name ?? trim(($quotation->loading_point ?? '') . ' → ' . ($quotation->delivery_point ?? ''), ' →') ?: '-' }}</td>
                            <td class="text-end num">{{ $quotation->currency?->code ?? 'INR' }} {{ \App\Support\Format::money($quotation->grand_total) }}</td>
                            <td><span class="badge-soft badge-{{ $tone }}">{{ $label }}</span>
                                @if ($quotation->status === 'rejected' && $quotation->rejection_reason)<div class="text-muted-2" style="font-size:.72rem; max-width:220px;">{{ $quotation->rejection_reason }}</div>@endif</td>
                            <td class="text-end text-nowrap">
                                <a data-download href="{{ route('portal.quotations.pdf', $quotation->id) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1"></i> PDF</a>
                                @if ($open)
                                    <form method="POST" action="{{ route('portal.quotations.respond', $quotation->id) }}" class="d-inline" onsubmit="return confirm('Accept quotation {{ $quotation->quotation_no }}?');">
                                        @csrf<input type="hidden" name="decision" value="accept">
                                        <button class="btn btn-sm btn-success"><i class="bi bi-check-lg me-1"></i> Accept</button>
                                    </form>
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#decline-{{ $quotation->id }}">Decline</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted-2 py-5">No quotations {{ $show === 'waiting' ? 'are waiting for your answer' : 'yet' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body pt-3">{{ $quotations->links() }}</div>
    </div>

    @foreach ($quotations as $quotation)
        @if (Q::answerable($quotation))
            <div class="modal fade" id="decline-{{ $quotation->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" method="POST" action="{{ route('portal.quotations.respond', $quotation->id) }}">
                        @csrf<input type="hidden" name="decision" value="decline">
                        <div class="modal-header"><h5 class="modal-title">Decline quotation {{ $quotation->quotation_no }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                        <div class="modal-body">
                            <label class="form-label" for="reason-{{ $quotation->id }}">Why are you declining it?</label>
                            <textarea id="reason-{{ $quotation->id }}" name="reason" rows="3" class="form-control" required maxlength="500" placeholder="For example: rate is higher than our budget of ₹ 52,000 per truck"></textarea>
                            <div class="form-text">Your reason goes to our team, who may send you a revised quotation.</div>
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger">Decline</button></div>
                    </form>
                </div>
            </div>
        @endif
    @endforeach
@endsection
