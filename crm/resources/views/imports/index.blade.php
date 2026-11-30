@extends('layouts.app')

@section('title', 'Import from Excel')

@section('content')
    <div class="page-head">
        <div>
            <h1>Import from Excel</h1>
            <p>Load a master from a spreadsheet. Every row is checked with the same rules as the form, and each problem is reported by line number.</p>
        </div>
        <a href="{{ route('masters.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Master data</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <form method="POST" action="{{ route('imports.store') }}" enctype="multipart/form-data" class="card">
                @csrf
                <div class="card-header"><h2>Upload a sheet</h2></div>
                <div class="card-body d-grid gap-3">
                    <div>
                        <label class="form-label" for="master">Master</label>
                        <select id="master" name="master" class="form-select @error('master') is-invalid @enderror" required>
                            <option value="">Choose what you are loading</option>
                            @foreach ($masters as $group => $items)
                                <optgroup label="{{ $group }}">
                                    @foreach ($items as $item)
                                        <option value="{{ $item['key'] }}" @selected(old('master', request('master')) === $item['key'])>{{ $item['label'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @error('master') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="form-label" for="file">Excel or CSV file <span class="text-danger">*</span></label>
                        <input id="file" type="file" name="file" accept=".xlsx,.csv" class="form-control @error('file') is-invalid @enderror" required>
                        @error('file') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div class="form-text">File up to 200 KB. First sheet only, up to {{ number_format(\App\Services\Imports\MasterImporter::MAX_ROWS) }} rows. Row 1 holds the column headings.</div>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="check_only" name="check_only" value="1" @checked(old('check_only', true))>
                        <label class="form-check-label" for="check_only">Check only &mdash; report problems but save nothing</label>
                    </div>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-upload me-1"></i> Upload</button>
                </div>
            </form>

            <div class="card mt-3">
                <div class="card-header"><h2>Get a template</h2></div>
                <div class="card-body">
                    <p class="text-muted-2 mb-2" style="font-size: .85rem;">A workbook with the right column headings and a guide sheet.</p>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($masters->flatten(1)->take(60) as $item)
                            <a data-download data-share href="{{ route('imports.template', $item['key']) }}" class="badge-soft badge-grey text-decoration-none">{{ $item['label'] }}</a>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h2>Recent imports</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>When</th><th>Master</th><th>File</th><th class="text-center">Rows</th><th class="text-center">Saved</th><th class="text-center">Problems</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($batches as $batch)
                                <tr>
                                    <td class="num" style="font-size: .8rem;">{{ \App\Support\Format::dt($batch->created_at, 'd M, H:i') }}<div class="text-muted-2">{{ $batch->user?->name }}</div></td>
                                    <td>{{ \App\Support\MasterRegistry::find($batch->master)['label'] ?? $batch->master }} @if ($batch->check_only) <span class="badge-soft badge-blue">Check only</span> @endif</td>
                                    <td class="text-muted-2" style="font-size: .8rem;">{{ $batch->file_name }}</td>
                                    <td class="text-center num">{{ $batch->total_rows }}</td>
                                    <td class="text-center num">{{ $batch->imported_rows }}</td>
                                    <td class="text-center num {{ $batch->failed_rows ? 'text-danger fw-650' : '' }}">{{ $batch->failed_rows }}</td>
                                    <td class="text-end"><a href="{{ route('imports.show', $batch) }}" class="icon-btn" aria-label="View"><i class="bi bi-eye"></i></a></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted-2 py-4">Nothing has been imported yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
