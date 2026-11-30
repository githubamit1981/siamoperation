@extends('layouts.app')

@section('title', 'Parking register')

@section('content')
    <div class="page-head">
        <div>
            <h1>Parking register</h1>
            <p>Kalitala and CWC entry and exit per vehicle, with the slip number and what the yard charged.</p>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-4">
            <div class="stat-card tone-amber">
                <div class="stat-label">Parking charged</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totalAmount) }}</div>
                <div class="stat-meta">Across all recorded entries</div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label class="form-label" for="q">Slip or vehicle number</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control">
                </div>
                <div class="col-8 col-md-4">
                    <label class="form-label" for="port_id">Yard</label>
                    <select id="port_id" name="port_id" class="form-select" data-autosubmit>
                        <option value="">All yards</option>
                        @foreach ($yards as $yard)
                            <option value="{{ $yard->id }}" @selected(request('port_id') == $yard->id)>{{ $yard->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-3 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Vehicle</th>
                        <th class="d-none d-lg-table-cell">Job</th>
                        <th>Yard</th>
                        <th class="d-none d-md-table-cell">Vendor</th>
                        <th>Slip no</th>
                        <th>Entry</th>
                        <th class="d-none d-md-table-cell">Exit</th>
                        <th class="text-center d-none d-md-table-cell">Days</th>
                        <th class="text-end">Amount</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($entries as $entry)
                        @php
                            $days = $entry->entry_date && $entry->exit_date
                                ? (int) $entry->entry_date->diffInDays($entry->exit_date) + 1
                                : null;
                        @endphp
                        <tr>
                            <td class="num fw-650">{{ $entry->jobVehicle?->vehicle_no }}</td>
                            <td class="d-none d-lg-table-cell">
                                <a href="{{ route('jobs.show', $entry->jobVehicle->job_id) }}" class="table-link num">
                                    {{ $entry->jobVehicle?->job?->job_no }}
                                </a>
                            </td>
                            <td style="font-size: .82rem;">{{ $entry->port?->name ?? '—' }}</td>
                            <td class="d-none d-md-table-cell text-muted-2" style="font-size: .82rem;">
                                {{ $entry->vendor?->name ?? '—' }}
                            </td>
                            <td class="num">{{ $entry->slip_no ?? '—' }}</td>
                            <td class="num">@shortdate($entry->entry_date)</td>
                            <td class="num d-none d-md-table-cell">
                                @if ($entry->exit_date)
                                    @shortdate($entry->exit_date)
                                @else
                                    <span class="badge-soft badge-amber">Still in</span>
                                @endif
                            </td>
                            <td class="text-center num d-none d-md-table-cell">{{ $days ?? '—' }}</td>
                            <td class="text-end num fw-650">
                                ₹ @money($entry->amount)
                                @unless ($entry->is_billable)
                                    <div><span class="badge-soft badge-grey">Not billable</span></div>
                                @endunless
                            </td>
                            <td class="text-end">
                                @can('parking.delete')
                                    <form method="POST" action="{{ route('parking.destroy', $entry) }}"
                                          data-confirm="Remove this parking entry?">
                                        @csrf @method('DELETE')
                                        <button class="icon-btn text-danger" type="submit" aria-label="Remove">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10">
                                <div class="empty-state">
                                    <i class="bi bi-p-square"></i>
                                    <p>No parking recorded. Add entries from a vehicle on its job.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($entries->total() > 0)
            <div class="card-body pt-3">{{ $entries->links() }}</div>
        @endif
    </div>
@endsection
