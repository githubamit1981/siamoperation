@extends('layouts.app')

@section('title', 'Compliance register')

@section('content')
    <div class="page-head">
        <div>
            <h1>Compliance exception register</h1>
            <p>
                Every hit the booking gate raised, and who signed off on the ones that were let through.
                Flags are maintained by staff on the country, customer, consignee and agent records.
            </p>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-red">
                <div class="stat-label">Hard blocks</div>
                <div class="stat-value num">{{ number_format($stats['blocks']) }}</div>
                <div class="stat-meta">Cannot be booked</div>
            </div>
        </div>
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-amber">
                <div class="stat-label">Warnings</div>
                <div class="stat-value num">{{ number_format($stats['warnings']) }}</div>
                <div class="stat-meta">Overridable with a reason</div>
            </div>
        </div>
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-blue">
                <div class="stat-label">Overridden</div>
                <div class="stat-value num">{{ number_format($stats['overridden']) }}</div>
                <div class="stat-meta">With approver on record</div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-6 col-md-4">
                    <label class="form-label" for="severity">Severity</label>
                    <select id="severity" name="severity" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        <option value="block" @selected(request('severity') === 'block')>Blocks only</option>
                        <option value="warning" @selected(request('severity') === 'warning')>Warnings only</option>
                    </select>
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label" for="state">State</label>
                    <select id="state" name="state" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        <option value="open" @selected(request('state') === 'open')>Not overridden</option>
                        <option value="overridden" @selected(request('state') === 'overridden')>Overridden</option>
                    </select>
                </div>
                <div class="col-12 col-md-2 d-grid">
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
                        <th>Job</th>
                        <th>Rule</th>
                        <th>Finding</th>
                        <th>Severity</th>
                        <th>State</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($exceptions as $exception)
                        <tr>
                            <td>
                                <a href="{{ route('jobs.show', $exception->job_id) }}" class="table-link num">
                                    {{ $exception->job?->job_no }}
                                </a>
                                <div class="text-muted-2" style="font-size: .74rem;">{{ $exception->job?->customer?->name }}</div>
                            </td>
                            <td class="num text-muted-2" style="font-size: .78rem;">{{ $exception->rule_code }}</td>
                            <td style="max-width: 420px;">
                                {{ $exception->message }}
                                @if ($exception->was_overridden)
                                    <div class="text-muted-2 mt-1" style="font-size: .76rem;">
                                        <i class="bi bi-shield-check"></i>
                                        {{ $exception->override_reason }}
                                        &mdash; {{ $exception->approver?->name }},
                                        {{ \App\Support\Format::dt($exception->approved_at, 'd M Y H:i') }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <span class="badge-soft badge-{{ $exception->severity === 'block' ? 'red' : 'amber' }}">
                                    {{ $exception->severity === 'block' ? 'Blocked' : 'Restricted' }}
                                </span>
                            </td>
                            <td>
                                <span class="badge-soft badge-{{ $exception->was_overridden ? 'green' : 'grey' }}">
                                    {{ $exception->was_overridden ? 'Overridden' : 'Open' }}
                                </span>
                            </td>
                            <td class="text-end">
                                @can('compliance.approve')
                                    @if (! $exception->was_overridden && $exception->severity === 'warning')
                                        <button class="btn btn-sm btn-outline-secondary" type="button"
                                                data-bs-toggle="modal" data-bs-target="#ovr-{{ $exception->id }}">
                                            Override
                                        </button>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="bi bi-shield-check"></i>
                                    <p>No compliance exceptions raised.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($exceptions->total() > 0)
            <div class="card-body pt-3">{{ $exceptions->links() }}</div>
        @endif
    </div>

    @can('compliance.approve')
        @foreach ($exceptions->where('was_overridden', false)->where('severity', 'warning') as $exception)
            <div class="modal fade" id="ovr-{{ $exception->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" method="POST" action="{{ route('compliance.override', $exception) }}">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">Override this finding</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-warning" style="font-size: .84rem;">{{ $exception->message }}</div>
                            <label class="form-label" for="reason-{{ $exception->id }}">Reason (recorded against your name)</label>
                            <textarea id="reason-{{ $exception->id }}" name="reason" rows="3" class="form-control"
                                      required minlength="10"></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-accent">Record override</button>
                        </div>
                    </form>
                </div>
            </div>
        @endforeach
    @endcan
@endsection
