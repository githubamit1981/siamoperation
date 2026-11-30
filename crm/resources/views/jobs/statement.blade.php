@extends('layouts.app')

@section('title', 'Financial statement ' . $s['job']->job_no)

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>Financial statement <span class="num">{{ $s['job']->job_no }}</span></h1>
            <p>The whole money picture of this job: the agreed price, revenue and cost line by line, every cost, each unit, what was billed and received, and what is owed to vendors.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('cost_sheets.export')
                <a data-download data-share href="{{ route('jobs.statement.download', [$s['job'], 'xlsx']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1"></i> Excel</a>
                <a data-download href="{{ route('jobs.statement.download', [$s['job'], 'pdf']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1"></i> PDF</a>
            @endcan
            <a href="{{ route('jobs.show', $s['job']) }}#tab-money" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Job</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body st-screen">
            @include('jobs._statement-body')
        </div>
    </div>
@endsection

@push('styles')
<style>
    .st-screen { font-size: .84rem; }
    .st-screen .st-h { font-size: 1rem; font-weight: 650; margin: 1.6rem 0 .5rem; }
    .st-screen .st-h:first-child { margin-top: 0; }
    .st-screen .st-table { width: 100%; border-collapse: collapse; margin-bottom: .4rem; display: block; overflow-x: auto; }
    .st-screen .st-table th, .st-screen .st-table td { padding: .35rem .55rem; border-bottom: 1px solid var(--bs-border-color); white-space: nowrap; vertical-align: top; }
    .st-screen .st-table thead th { font-size: .7rem; text-transform: uppercase; letter-spacing: .03em; color: var(--bs-secondary-color); }
    .st-screen .st-table tfoot th { background: var(--surface-3, rgba(0,0,0,.03)); }
    .st-screen .st-kv th, .st-screen .st-summary th { font-weight: 500; color: var(--bs-secondary-color); width: 1%; }
    .st-screen .st-kv td { white-space: normal; min-width: 180px; }
    .st-screen .r { text-align: right; font-variant-numeric: tabular-nums; }
    .st-screen .st-strong { font-weight: 650; }
    .st-screen .st-neg { color: var(--bs-danger); }
    .st-screen .st-muted { color: var(--bs-secondary-color); font-weight: 400; font-size: .8em; }
    .st-screen .st-warn { background: rgba(255, 193, 7, .15); border: 1px solid rgba(255, 193, 7, .5); border-radius: .5rem; padding: .6rem .8rem; margin: .6rem 0; }
    .st-screen .st-warn div + div { margin-top: .25rem; }
</style>
@endpush
