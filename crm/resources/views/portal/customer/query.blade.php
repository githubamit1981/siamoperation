@extends('layouts.portal')

@section('title', $query->reference() . ' ' . $query->subject)

@section('content')
    <div class="page-head">
        <div>
            <h1><span class="num text-muted-2">{{ $query->reference() }}</span> {{ $query->subject }}</h1>
            <p>{{ $query->typeLabel() }}@if ($query->job) &middot; <a href="{{ route('portal.job', $query->job_id) }}">{{ $query->job->job_no }}</a>@endif @if ($query->unit) &middot; {{ $query->unit->vehicle_no }}@endif
                @if ($query->invoice) &middot; invoice {{ $query->invoice->invoice_no }}@endif</p>
        </div>
        <a href="{{ route('portal.queries') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Queries</a>
    </div>

    <div class="card mb-3" style="max-width: 860px;">
        <div class="card-header"><h2>Conversation</h2><span class="badge-soft badge-{{ ['open' => 'amber', 'answered' => 'blue', 'closed' => 'grey'][$query->status] }}">{{ ['open' => 'With us', 'answered' => 'We replied', 'closed' => 'Closed'][$query->status] }}</span></div>
        <div class="card-body">
            @include('portal.customer._thread', ['messages' => $query->messages, 'staffSide' => false])
        </div>
    </div>

    <form method="POST" action="{{ route('portal.queries.reply', $query->id) }}" enctype="multipart/form-data" class="card" style="max-width: 860px;">
        @csrf
        <div class="card-body">
            <label class="form-label" for="body">{{ $query->status === 'closed' ? 'Write again to reopen this query' : 'Reply' }}</label>
            <textarea id="body" name="body" rows="3" class="form-control mb-2 @error('body') is-invalid @enderror" required>{{ old('body') }}</textarea>
            @error('body') <div class="invalid-feedback">{{ $message }}</div> @enderror
            <div class="d-flex gap-2">
                <input type="file" name="attachment" class="form-control form-control-sm">
                <button class="btn btn-primary btn-sm text-nowrap"><i class="bi bi-send me-1"></i> Send</button>
            </div>
        </div>
    </form>
@endsection
