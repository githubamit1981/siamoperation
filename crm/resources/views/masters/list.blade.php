@extends('layouts.app')

@section('title', $config['label'])

@php
    /** Reads "customer.name" style column paths off a record. */
    $resolve = function ($record, string $path) {
        $value = $record;
        foreach (explode('.', $path) as $segment) {
            $value = $value?->{$segment} ?? null;
        }
        return $value;
    };
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $config['label'] }}</h1>
            <p>{{ number_format($records->total()) }} record{{ $records->total() === 1 ? '' : 's' }}.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('masters.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-grid me-1"></i> All masters
            </a>
            @if (\App\Support\MasterRegistry::allows($config, 'create'))
            @can($config['permission'] . '.create')
                <a href="{{ route('masters.create', $master) }}" class="btn btn-accent">
                    <i class="bi bi-plus-lg me-1"></i> New
                </a>
            @endcan
            @endif
        </div>
    </div>

    @if (! empty($config['search']) || ! empty($config['approvable']))
        <div class="card mb-3">
            <div class="card-body py-3 d-flex gap-2 flex-wrap">
                @if (! empty($config['search']))
                    <form method="GET" class="d-flex gap-2 flex-grow-1">
                        <input type="hidden" name="status" value="{{ request('status') }}">
                        <input type="search" name="q" value="{{ request('q') }}" class="form-control"
                               placeholder="Search {{ strtolower($config['label']) }}">
                        <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i></button>
                        @if (request('q'))
                            <a href="{{ route('masters.list', array_merge(request()->except(['q', 'page']), ['master' => $master])) }}" class="btn btn-outline-secondary">Clear</a>
                        @endif
                    </form>
                @endif
                @if (! empty($config['approvable']))
                    <div class="d-flex gap-2">
                        <a href="{{ route('masters.list', array_merge(request()->except(['status', 'page']), ['master' => $master])) }}"
                           class="btn btn-sm {{ request('status') ? 'btn-outline-secondary' : 'btn-primary' }}">All</a>
                        <a href="{{ route('masters.list', array_merge(request()->except('page'), ['master' => $master, 'status' => 'pending'])) }}"
                           class="btn btn-sm {{ request('status') === 'pending' ? 'btn-primary' : 'btn-outline-secondary' }}">Pending</a>
                        <a href="{{ route('masters.list', array_merge(request()->except('page'), ['master' => $master, 'status' => 'rejected'])) }}"
                           class="btn btn-sm {{ request('status') === 'rejected' ? 'btn-primary' : 'btn-outline-secondary' }}">Rejected</a>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        @foreach ($config['columns'] as $path => $label)
                            {{-- A heading sorts the list when it names a stored column; joined columns (a state's country) cannot be sorted here. --}}
                            @if (array_key_exists($path, $config['fields']))
                                @php $isSorted = request('sort') === $path; $nextDir = $isSorted && request('dir') !== 'desc' ? 'desc' : 'asc'; @endphp
                                <th aria-sort="{{ $isSorted ? (request('dir') === 'desc' ? 'descending' : 'ascending') : 'none' }}">
                                    <a href="{{ route('masters.list', array_merge(request()->except('page'), ['master' => $master, 'sort' => $path, 'dir' => $nextDir])) }}" class="th-sort {{ $isSorted ? 'is-active' : '' }}">
                                        {{ $label }}
                                        <i class="bi bi-{{ $isSorted ? (request('dir') === 'desc' ? 'sort-down' : 'sort-up') : 'arrow-down-up' }}"></i>
                                    </a>
                                </th>
                            @else
                                <th>{{ $label }}</th>
                            @endif
                        @endforeach
                        @if (! empty($config['approvable']))
                            <th>Approval</th>
                        @endif
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>
                            @foreach ($config['columns'] as $path => $label)
                                @php $value = $resolve($record, $path); @endphp
                                <td>
                                    @if (is_bool($value))
                                        <span class="badge-soft badge-{{ $value ? 'green' : 'grey' }}">{{ $value ? 'Yes' : 'No' }}</span>
                                    @elseif ($value instanceof \Illuminate\Support\Carbon)
                                        <span class="num {{ $value->isPast() ? 'text-danger' : '' }}">{{ $value->format('d M Y') }}</span>
                                    @elseif (in_array($path, ['sanction_status', 'policy', 'side', 'type', 'status'], true) && filled($value))
                                        <span class="badge-soft badge-{{ match ($value) {
                                            'clear', 'free', 'billable' => 'green',
                                            'restricted', 'payable' => 'amber',
                                            'blocked', 'prohibited' => 'red',
                                            default => 'grey',
                                        } }}">{{ ucfirst(str_replace('_', ' ', $value)) }}</span>
                                    @elseif (is_numeric($value) && ! in_array($path, ['code', 'iso2', 'gstin', 'pan'], true))
                                        <span class="num">{{ \App\Support\Format::money($value, 0) }}</span>
                                    @else
                                        {{ filled($value) ? $value : '—' }}
                                    @endif
                                </td>
                            @endforeach
                            @if (! empty($config['approvable']))
                                <td>
                                    <span class="badge-soft badge-{{ match ($record->approval_status) {
                                        'approved' => 'green',
                                        'rejected' => 'red',
                                        default => 'amber',
                                    } }}">{{ ucfirst($record->approval_status) }}</span>
                                </td>
                            @endif
                            <td class="text-end">
                                <div class="d-flex gap-1 justify-content-end">
                                    @if (\App\Support\MasterRegistry::allows($config, 'edit'))
                                    @can($config['permission'] . '.edit')
                                        <a href="{{ route('masters.edit', [$master, $record->id]) }}"
                                           class="icon-btn" aria-label="Edit"><i class="bi bi-pencil"></i></a>
                                    @endcan
                                    @endif
                                    @if (\App\Support\MasterRegistry::allows($config, 'delete'))
                                    @can($config['permission'] . '.delete')
                                        <form method="POST" action="{{ route('masters.destroy', [$master, $record->id]) }}"
                                              data-confirm="Archive this {{ strtolower($config['singular']) }}?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="icon-btn text-danger" aria-label="Archive">
                                                <i class="bi bi-archive"></i>
                                            </button>
                                        </form>
                                    @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($config['columns']) + 1 + (empty($config['approvable']) ? 0 : 1) }}">
                                <div class="empty-state">
                                    <i class="bi bi-{{ $config['icon'] }}"></i>
                                    <p>No {{ strtolower($config['label']) }} yet.</p>
                                    @if (\App\Support\MasterRegistry::allows($config, 'create'))
                                    @can($config['permission'] . '.create')
                                        <a href="{{ route('masters.create', $master) }}" class="btn btn-sm btn-primary">
                                            Add the first one
                                        </a>
                                    @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($records->total() > 0)
            <div class="card-body pt-3">{{ $records->links() }}</div>
        @endif
    </div>
@endsection
