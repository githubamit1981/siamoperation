@extends('layouts.app')

@section('title', $query->reference() . ' ' . $query->subject)

@section('content')
    @include('customer-portal._tabs')

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card mb-3">
                <div class="card-header">
                    <h2><span class="num text-muted-2">{{ $query->reference() }}</span> {{ $query->subject }}</h2>
                    <span class="badge-soft badge-{{ ['open' => 'amber', 'answered' => 'blue', 'closed' => 'grey'][$query->status] }}">{{ $query->statusLabel() }}</span>
                </div>
                <div class="card-body">
                    @include('portal.customer._thread', ['messages' => $query->messages, 'staffSide' => true])
                </div>
            </div>

            @can('customer_portal.edit')
                @if ($query->status !== 'closed')
                    <form method="POST" action="{{ route('customer-portal.queries.reply', $query) }}" enctype="multipart/form-data" class="card">
                        @csrf
                        <div class="card-body">
                            <label class="form-label" for="body">Reply to the customer</label>
                            <textarea id="body" name="body" rows="4" class="form-control mb-2 @error('body') is-invalid @enderror" required>{{ old('body') }}</textarea>
                            @error('body') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <input type="file" name="attachment" class="form-control form-control-sm mb-2">
                            <div class="d-flex gap-2 justify-content-end">
                                <button name="close" value="1" class="btn btn-outline-secondary btn-sm">Reply and close</button>
                                <button class="btn btn-primary btn-sm"><i class="bi bi-send me-1"></i> Send reply</button>
                            </div>
                        </div>
                    </form>
                @endif
            @endcan
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h2>About</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            <tr><td class="text-muted-2">Customer</td><td>{{ $query->customer?->name }}</td></tr>
                            <tr><td class="text-muted-2">Type</td><td>{{ $query->typeLabel() }}</td></tr>
                            <tr><td class="text-muted-2">Shipment</td><td>@if ($query->job)<a href="{{ route('jobs.show', $query->job) }}" class="num">{{ $query->job->job_no }}</a>@else - @endif</td></tr>
                            @if ($query->unit)<tr><td class="text-muted-2">Unit</td><td class="num">{{ $query->unit->vehicle_no }}</td></tr>@endif
                            @if ($query->invoice)<tr><td class="text-muted-2">Invoice</td><td><a href="{{ route('invoices.show', $query->invoice) }}" class="num">{{ $query->invoice->invoice_no }}</a></td></tr>@endif
                            <tr><td class="text-muted-2">Raised by</td><td>{{ $query->raisedBy?->name }}<div class="text-muted-2" style="font-size:.74rem;">{{ $query->created_at->format('d M Y H:i') }}</div></td></tr>
                        </tbody>
                    </table>
                </div>
                @can('customer_portal.edit')
                    @if ($query->status !== 'closed')
                        <div class="card-body pt-0">
                            <form method="POST" action="{{ route('customer-portal.queries.close', $query) }}">@csrf<button class="btn btn-outline-secondary btn-sm w-100">Close without reply</button></form>
                        </div>
                    @endif
                @endcan
            </div>
        </div>
    </div>
@endsection
