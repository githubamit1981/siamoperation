@extends('layouts.app')

@section('title', 'LR Management')

@section('content')
    <div class="page-head">
        <div>
            <h1>LR Management</h1>
            <p>Every LR number is issued automatically when the LR is created: the year and a running number, e.g. 26270000001.</p>
        </div>
        <div class="d-flex gap-2">
            @can('lr.create')
                <a href="{{ route('lr.create') }}" class="btn btn-accent">
                    <i class="bi bi-plus-lg me-1"></i> New LR
                </a>
            @endcan
        </div>
    </div>

    <div class="row g-3 mb-3">
        @foreach (['blank' => ['Unissued', 'grey'], 'issued' => ['Issued to staff', 'blue'], 'used' => ['Used on a vehicle', 'green'], 'cancelled' => ['Cancelled', 'red']] as $status => [$label, $tone])
            <div class="col-6 col-lg-3">
                <div class="stat-card tone-{{ $tone === 'grey' ? 'blue' : ($tone === 'red' ? 'red' : ($tone === 'green' ? 'green' : 'amber')) }}">
                    <div class="stat-label">{{ $label }}</div>
                    <div class="stat-value num">{{ number_format($counts[$status] ?? 0) }}</div>
                </div>
            </div>
        @endforeach
    </div>

    @if (request()->filled('job_id'))
        <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
            <span><i class="bi bi-funnel me-1"></i> Showing the LRs of job <strong class="num">{{ $forJob?->job_no ?? '#' . request('job_id') }}</strong>.</span>
            <span class="d-flex gap-2">
                @if ($forJob)
                    <a href="{{ route('jobs.show', $forJob) }}#tab-lrs" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back to the job</a>
                    @can('lr.create')
                        @unless ($forJob->isClosed())<a href="{{ route('lr.create', ['job_id' => $forJob->id]) }}" class="btn btn-sm btn-accent"><i class="bi bi-plus-lg me-1"></i> Add LR to this job</a>@endunless
                    @endcan
                @endif
                <a href="{{ route('lr.index') }}" class="btn btn-sm btn-outline-secondary">Show all LRs</a>
            </span>
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                @if (request()->filled('job_id'))<input type="hidden" name="job_id" value="{{ request('job_id') }}">@endif
                <div class="col-12 col-md-6">
                    <label class="form-label" for="q">LR number</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control">
                </div>
                <div class="col-8 col-md-4">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach (['blank' => 'Unissued', 'issued' => 'Issued', 'used' => 'Used', 'cancelled' => 'Cancelled'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2 d-grid">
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
                        <th>LR no</th>
                        <th class="d-none d-md-table-cell">Issued to</th>
                        <th class="d-none d-md-table-cell">Issued on</th>
                        <th>Used on</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($entries as $entry)
                        <tr>
                            <td>
                                <a href="{{ route('lr.show', $entry) }}" class="table-link num fw-650">{{ $entry->lr_no }}</a>
                                @if ($entry->vehicle_no)
                                    <div class="text-muted-2 num" style="font-size: .74rem;">{{ $entry->vehicle_no }}</div>
                                @endif
                            </td>
                            <td class="d-none d-md-table-cell">{{ $entry->issuedTo?->name ?? '—' }}</td>
                            <td class="d-none d-md-table-cell text-muted-2" style="font-size: .8rem;">
                                @shortdate($entry->issued_on)
                            </td>
                            <td>
                                @if ($entry->jobVehicle)
                                    <span class="num">{{ $entry->jobVehicle->vehicle_no }}</span>
                                    <div class="text-muted-2" style="font-size: .74rem;">
                                        {{ $entry->jobVehicle->job?->job_no }}
                                    </div>
                                @else
                                    <span class="text-muted-2">—</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($entry->status) }}">
                                    {{ ucfirst($entry->status) }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-flex gap-1 justify-content-end">
                                    @if ($entry->isIssuedAsDocument())
                                        <a data-download href="{{ route('lr.pdf', $entry) }}" class="icon-btn" title="Download PDF">
                                            <i class="bi bi-file-earmark-pdf"></i>
                                        </a>
                                    @else
                                        @can('lr.create')
                                            <a href="{{ route('lr.create') }}?lr_no={{ $entry->lr_no }}"
                                               class="btn btn-sm btn-outline-secondary">Fill in</a>
                                        @endcan
                                    @endif
                                    @can('lr.finalise')
                                        @if ($entry->status !== 'cancelled' && ($entry->status !== 'used' || auth()->user()->isAdmin()))
                                            <button class="icon-btn text-danger" type="button" title="Cancel"
                                                    data-bs-toggle="modal" data-bs-target="#cancel-{{ $entry->id }}">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="bi bi-receipt"></i>
                                    <p>No LR numbers on the register yet.</p>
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

    {{-- Cancel dialogs, kept outside the table so no form is nested in another --}}
    @can('lr.finalise')
        @foreach ($entries as $entry)
            @if ($entry->status !== 'cancelled' && ($entry->status !== 'used' || auth()->user()->isAdmin()))
                <div class="modal fade" id="cancel-{{ $entry->id }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <form class="modal-content" method="POST" action="{{ route('lr.cancel', $entry) }}">
                            @csrf @method('PATCH')
                            <div class="modal-header">
                                <h5 class="modal-title">Cancel LR {{ $entry->lr_no }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                @if ($entry->status === 'used')
                                    <div class="alert alert-warning d-flex gap-2 small" role="alert">
                                        <i class="bi bi-exclamation-triangle-fill"></i>
                                        <span>
                                            <strong>This LR is in use{{ $entry->vehicle_no ? ' on vehicle ' . $entry->vehicle_no : '' }}.</strong>
                                            Cancelling it voids the number for good and takes it off the vehicle and its job.
                                            Issue a new LR for that truck if it still needs one.
                                        </span>
                                    </div>
                                @endif
                                <label class="form-label" for="reason-{{ $entry->id }}">Reason</label>
                                <textarea id="reason-{{ $entry->id }}" name="remarks" rows="3" class="form-control"
                                          required @if ($entry->status === 'used') minlength="10" @endif
                                          placeholder="{{ $entry->status === 'used' ? 'Why is an LR in use being cancelled? (at least 10 characters)' : 'Why is this number being cancelled?' }}"></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                                <button type="submit" class="btn btn-accent">Cancel this LR</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        @endforeach
    @endcan
@endsection
