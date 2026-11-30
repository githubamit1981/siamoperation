@extends('layouts.app')

@section('title', 'Import result')

@section('content')
    <div class="page-head">
        <div>
            <h1>Import result</h1>
            <p>{{ $config['label'] ?? $batch->master }} &middot; {{ $batch->file_name }} &middot; {{ \App\Support\Format::dt($batch->created_at, 'd M Y, H:i') }} by {{ $batch->user?->name }}</p>
        </div>
        <a href="{{ route('imports.index', ['master' => $batch->master]) }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Import again</a>
    </div>

    @if ($batch->check_only)
        <div class="alert alert-info d-flex gap-2"><i class="bi bi-info-circle mt-1"></i><div><strong>Check only.</strong> Nothing was saved. Fix the problems below, then upload again with &ldquo;Check only&rdquo; switched off.</div></div>
    @elseif ($batch->imported_rows > 0)
        <div class="alert alert-success d-flex gap-2"><i class="bi bi-check-circle mt-1"></i><div><strong>{{ $batch->imported_rows }} {{ \Illuminate\Support\Str::plural('row', $batch->imported_rows) }} saved.</strong> @if ($batch->failed_rows) The {{ $batch->failed_rows }} with problems were left out. @endif</div></div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-4"><div class="stat-card tone-blue"><div class="stat-label">Rows read</div><div class="stat-value num">{{ $batch->total_rows }}</div></div></div>
        <div class="col-4"><div class="stat-card tone-green"><div class="stat-label">{{ $batch->check_only ? 'Would be saved' : 'Saved' }}</div><div class="stat-value num">{{ $batch->check_only ? $batch->total_rows - $batch->failed_rows : $batch->imported_rows }}</div></div></div>
        <div class="col-4"><div class="stat-card tone-{{ $batch->failed_rows ? 'red' : 'grey' }}"><div class="stat-label">Problems</div><div class="stat-value num">{{ $batch->failed_rows }}</div></div></div>
    </div>

    @if ($batch->notes)
        <div class="alert alert-warning"><ul class="mb-0">@foreach ($batch->notes as $note) <li>{{ $note }}</li> @endforeach</ul></div>
    @endif

    @if ($batch->errors)
        <div class="card">
            <div class="card-header"><h2>Rows with problems</h2>@if ($batch->failed_rows > count($batch->errors)) <span class="text-muted-2" style="font-size: .8rem;">First {{ count($batch->errors) }} shown</span> @endif</div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th style="width: 6rem;">Line</th><th>Problem</th></tr></thead>
                    <tbody>
                        @foreach ($batch->errors as $error)
                            <tr><td class="num fw-650">{{ $error['row'] }}</td><td>@foreach ($error['messages'] as $message) <div>{{ $message }}</div> @endforeach</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
