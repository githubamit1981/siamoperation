@extends('layouts.app')

@section('title', 'Compliance — ' . $job->job_no)

@section('content')
    <div class="page-head">
        <div>
            <h1>Compliance screen</h1>
            <p>Job {{ $job->job_no }} for {{ $job->customer?->name }}, screened just now.</p>
        </div>
        <a href="{{ route('jobs.show', $job) }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to job
        </a>
    </div>

    @if ($findings->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5">
                <i class="bi bi-shield-check text-success" style="font-size: 2.6rem;"></i>
                <h2 class="mt-3" style="font-size: 1.05rem; font-weight: 650;">Nothing flagged</h2>
                <p class="text-muted-2 mb-0">
                    No party, country or cargo on this job carries a restricted or blocked flag.
                </p>
            </div>
        </div>
    @else
        @if ($blocked)
            <div class="alert alert-danger d-flex gap-2 align-items-start">
                <i class="bi bi-x-octagon-fill mt-1"></i>
                <div>
                    <strong>This job cannot be confirmed.</strong>
                    A blocked party or cargo is on the movement. Change the flag on the master record if
                    it is wrong &mdash; a hard block is never overridden from here.
                </div>
            </div>
        @else
            <div class="alert alert-warning d-flex gap-2 align-items-start">
                <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                <div>
                    Restricted findings only. The job may be confirmed, but each finding needs an Admin
                    override with a reason before it clears the register.
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header"><h2>Findings</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>Rule</th><th>Finding</th><th>Severity</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($findings as $finding)
                            <tr>
                                <td class="num text-muted-2" style="font-size: .78rem;">{{ $finding['rule_code'] }}</td>
                                <td>{{ $finding['message'] }}</td>
                                <td>
                                    <span class="badge-soft badge-{{ $finding['severity'] === 'block' ? 'red' : 'amber' }}">
                                        {{ $finding['severity'] === 'block' ? 'Blocked' : 'Restricted' }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card mt-3" id="sign-off">
        <div class="card-header">
            <h2>Sign-off before customs filing</h2>
            @if ($job->compliance_signed_off_at)
                <span class="badge-soft badge-green">Signed off</span>
            @elseif ($signoff['ready'])
                <span class="badge-soft badge-blue">Ready to sign off</span>
            @else
                <span class="badge-soft badge-amber">Not ready</span>
            @endif
        </div>
        <div class="card-body">
            @if ($job->compliance_signed_off_at)
                <p class="mb-2">
                    Signed off {{ \App\Support\Format::dt($job->compliance_signed_off_at, 'd M Y, H:i') }} by <strong>{{ $signedBy?->name ?? 'a compliance approver' }}</strong>.
                    @if ($job->compliance_signoff_note) <span class="text-muted-2">&ldquo;{{ $job->compliance_signoff_note }}&rdquo;</span> @endif
                </p>
                @can('compliance.approve')
                    <form method="POST" action="{{ route('compliance.sign-off', $job) }}" data-confirm="Withdraw the sign-off? Customs details stay locked until it is given again.">
                        @csrf
                        <input type="hidden" name="withdraw" value="1">
                        <button class="btn btn-sm btn-outline-danger" type="submit">Withdraw sign-off</button>
                    </form>
                @endcan
            @else
                <p class="text-muted-2">
                    {{ $signoffRequired ? 'The Shipping Bill or Bill of Entry number cannot be entered until this is signed off.' : 'Sign-off is optional at the moment (see Settings).' }}
                    A blocked finding can never be signed off, and a restricted one needs an Admin override first.
                </p>
                @if (! $signoff['ready'])
                    <div class="alert alert-warning mb-0">
                        @if ($signoff['blocks']->isNotEmpty()) A blocked party or cargo is on this job. @endif
                        @if ($signoff['open']->isNotEmpty()) {{ $signoff['open']->count() }} restricted finding(s) still need an override with a reason. @endif
                        @if ($signoff['missing_certificates']) Certificates the destination country requires are missing: {{ implode(', ', $signoff['missing_certificates']) }}. <a href="{{ route('documents.index', $job) }}">Open documents</a>. @endif
                    </div>
                @else
                    @can('compliance.approve')
                        <form method="POST" action="{{ route('compliance.sign-off', $job) }}" class="row g-2 align-items-end">
                            @csrf
                            <div class="col-md-8">
                                <label class="form-label" for="signoff-note">Note (optional)</label>
                                <input id="signoff-note" type="text" name="note" maxlength="500" class="form-control" placeholder="e.g. Checked against the DGFT list on the filing date">
                            </div>
                            <div class="col-md-4 d-grid"><button class="btn btn-primary" type="submit"><i class="bi bi-patch-check me-1"></i> Sign off compliance</button></div>
                        </form>
                    @else
                        <div class="text-muted-2">A compliance approver has to give the sign-off.</div>
                    @endcan
                @endif
            @endif
        </div>
    </div>

    @if ($exceptions->isNotEmpty())
        <div class="card mt-3">
            <div class="card-header">
                <h2>Register entries for this job</h2>
                <a href="{{ route('compliance.index') }}" class="btn btn-sm btn-outline-secondary">Full register</a>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <tbody>
                        @foreach ($exceptions as $exception)
                            <tr>
                                <td>
                                    {{ $exception->message }}
                                    @if ($exception->was_overridden)
                                        <div class="text-muted-2 mt-1" style="font-size: .76rem;">
                                            Overridden: {{ $exception->override_reason }}
                                            &mdash; {{ $exception->approver?->name }}
                                        </div>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <span class="badge-soft badge-{{ $exception->was_overridden ? 'green' : ($exception->severity === 'block' ? 'red' : 'amber') }}">
                                        {{ $exception->was_overridden ? 'Overridden' : ucfirst($exception->severity) }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
