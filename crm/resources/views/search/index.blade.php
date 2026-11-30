@extends('layouts.app')

@section('title', $term !== '' ? 'Search: ' . $term : 'Search')

@section('content')
    <div class="page-head">
        <div>
            <h1>Search</h1>
            <p>Jobs, LRs, invoices, quotations, customers and vendor bills. Numbers match from their first characters (job no, LR no, vehicle no, e-way bill, invoice no, GSTIN); customer and vendor names match any part.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('search') }}" class="card mb-3" role="search">
        <div class="card-body py-3 d-flex gap-2">
            <input type="search" name="q" value="{{ $term }}" class="form-control" placeholder="e.g. SLRE2627/0012, WB11, 2627000, Haldia, 19AAACH" aria-label="Search everything" autofocus>
            <button class="btn btn-primary" type="submit"><i class="bi bi-search me-1"></i> Search</button>
        </div>
    </form>

    @if ($term === '')
        <div class="text-muted-2">Type at least two characters to search.</div>
    @elseif (mb_strlen($term) < 2)
        <div class="alert alert-info py-2">Type at least two characters to search.</div>
    @elseif (empty($groups))
        <div class="card"><div class="card-body text-center text-muted-2 py-5">
            <i class="bi bi-search" style="font-size: 1.6rem;"></i>
            <div class="mt-2">Nothing found for <strong>{{ $term }}</strong>.</div>
            <div style="font-size: .84rem;">Check the number, or search with its first few characters.</div>
        </div></div>
    @else
        <div class="row g-3">
            @foreach ($groups as $key => $group)
                <div class="col-lg-6">
                    <div class="card h-100" data-search-group="{{ $key }}">
                        <div class="card-header">
                            <h2><i class="bi bi-{{ $group['icon'] }} me-1"></i> {{ $group['label'] }} <span class="badge-soft badge-grey">{{ $group['items']->count() }}{{ $group['items']->count() >= 10 ? '+' : '' }}</span></h2>
                            <a href="{{ $group['all'] }}" class="btn btn-sm btn-outline-secondary">See all</a>
                        </div>
                        <div class="list-group list-group-flush">
                            @foreach ($group['items'] as $item)
                                <a href="{{ $item['url'] }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-start gap-2">
                                    <div style="min-width: 0;">
                                        <div class="fw-650 num">{{ $item['title'] }}</div>
                                        @if ($item['sub'])<div class="text-muted-2 text-truncate" style="font-size: .8rem;">{{ $item['sub'] }}</div>@endif
                                    </div>
                                    @if ($item['meta'])<span class="text-muted-2 text-nowrap" style="font-size: .78rem;">{{ $item['meta'] }}</span>@endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endsection
