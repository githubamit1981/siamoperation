@extends('layouts.portal')

@section('title', 'Track a shipment')

@section('content')
    @include('portal.customer._portal-styles')

    <div class="db-hero mb-4">
        <h1><i class="bi bi-geo-alt me-1"></i> Track a shipment</h1>
        <p>Enter any number you have: job no, LR no, truck or container no, your order no, or Shipping Bill / Bill of Entry no.</p>
        <form method="GET" action="{{ route('portal.track') }}" class="db-hero__track">
            <input type="search" name="q" value="{{ $term }}" placeholder="e.g. SLRD2627/0001, 26270000001 or WB29A7948" autofocus aria-label="Number to track">
            <button type="submit"><i class="bi bi-search me-1"></i> Track</button>
        </form>
    </div>

    @if ($term !== '')
        <h2 class="h6 fw-bold mb-3" style="color:#0b2a4a;">{{ $results->count() }} {{ \Illuminate\Support\Str::plural('shipment', $results->count()) }} matching "{{ $term }}"</h2>
        @if ($results->isEmpty())
            <div class="card"><div class="card-body text-center py-5">
                <i class="bi bi-search fs-2 text-muted"></i>
                <p class="mt-2 mb-1 fw-semibold">Nothing found for "{{ $term }}".</p>
                <p class="text-muted-2 mb-0" style="font-size:.88rem;">Check the number, or <a href="{{ route('portal.queries.create') }}">ask us</a> and we will find it for you.</p>
            </div></div>
        @endif
        <div class="row g-3">
            @foreach ($results as $job)
                <div class="col-md-6 col-xl-4">@include('portal.customer._shipment-card', ['job' => $job])</div>
            @endforeach
        </div>
    @else
        <h2 class="h6 fw-bold mb-3" style="color:#0b2a4a;"><i class="bi bi-broadcast me-1" style="color:#0e7c86;"></i> On the move now</h2>
        <div class="row g-3">
            @forelse ($moving as $job)
                <div class="col-md-6 col-xl-4">@include('portal.customer._shipment-card', ['job' => $job])</div>
            @empty
                <div class="col-12"><div class="card"><div class="card-body text-muted-2">Nothing is on the move right now. Search above to see any earlier shipment.</div></div></div>
            @endforelse
        </div>
    @endif
@endsection
