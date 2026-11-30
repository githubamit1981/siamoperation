@extends('layouts.app')

@section('title', 'Edit ' . $quotation->quotation_no)

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $quotation->quotation_no }}</h1>
            <p>
                Version {{ $quotation->version }} &middot; {{ $quotation->statusLabel() }}.
                Once sent, a quotation is revised rather than edited.
            </p>
        </div>
        <a href="{{ route('quotations.show', $quotation) }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    <form method="POST" action="{{ route('quotations.update', $quotation) }}" novalidate>
        @csrf
        @method('PUT')
        @include('quotations._form')

        <div class="d-flex gap-2 justify-content-end mt-3">
            <a href="{{ route('quotations.show', $quotation) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> Save changes
            </button>
        </div>
    </form>
@endsection
