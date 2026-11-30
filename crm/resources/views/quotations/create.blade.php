@extends('layouts.app')

@section('title', 'New quotation')

@section('content')
    <div class="page-head">
        <div>
            <h1>New quotation</h1>
            <p>The quotation number is taken from the entity's series on save.</p>
        </div>
        <a href="{{ route('quotations.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    <form method="POST" action="{{ route('quotations.store') }}" novalidate>
        @csrf
        {{-- Answering a customer's quotation request from the portal: saving marks it as quoted. --}}
        @php $askedId = old('booking_request_id', ($askedRequest ?? null)?->id); @endphp
        @if ($askedId)
            <input type="hidden" name="booking_request_id" value="{{ $askedId }}">
            @if ($askedRequest ?? null)
                <div class="alert alert-info py-2">
                    <i class="bi bi-envelope-paper me-1"></i> Answering <strong>{{ $askedRequest->customer?->name }}</strong>'s quotation request:
                    {{ $askedRequest->loading_point }} to {{ $askedRequest->delivery_point }}, {{ $askedRequest->cargo_description }}.
                    @foreach ($askedRequest->files as $file)<a data-download href="{{ route('booking-requests.file', $file->id) }}" class="ms-2"><i class="bi bi-paperclip"></i>{{ $file->original_name }}</a>@endforeach
                    Saving marks the request as quoted.
                </div>
            @endif
        @endif
        @include('quotations._form')

        <div class="d-flex gap-2 justify-content-end mt-3">
            <a href="{{ route('quotations.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> Create quotation
            </button>
        </div>
    </form>
@endsection
