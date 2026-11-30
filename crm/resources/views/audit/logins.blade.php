@extends('layouts.app')

@section('title', 'Sign-in log')

@section('content')
    <div class="page-head">
        <div>
            <h1>Sign-in log</h1>
            <p>Every attempt, successful or not, with IP address and browser.</p>
        </div>
        <a href="{{ route('audit.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-clock-history me-1"></i> Activity log
        </a>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="q">Email</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control">
                </div>
                <div class="col-8 col-md-4">
                    <label class="form-label" for="result">Result</label>
                    <select id="result" name="result" class="form-select" data-autosubmit>
                        <option value="">All attempts</option>
                        <option value="success" @selected(request('result') === 'success')>Successful</option>
                        <option value="failed" @selected(request('result') === 'failed')>Failed</option>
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
                        <th>When</th>
                        <th>Email</th>
                        <th>Result</th>
                        <th class="d-none d-md-table-cell">IP</th>
                        <th class="d-none d-xl-table-cell">Browser</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logins as $log)
                        <tr>
                            <td class="text-muted-2" style="font-size: .8rem;">{{ \App\Support\Format::dt($log->created_at, 'd M Y H:i:s') }}</td>
                            <td>{{ $log->email }}</td>
                            <td>
                                <span class="badge-soft badge-{{ $log->successful ? 'green' : 'red' }}">
                                    {{ $log->successful ? 'Success' : 'Failed' }}
                                </span>
                                @if ($log->failure_reason)
                                    <div class="text-muted-2" style="font-size: .72rem;">{{ $log->failure_reason }}</div>
                                @endif
                            </td>
                            <td class="d-none d-md-table-cell num" style="font-size: .8rem;">{{ $log->ip_address }}</td>
                            <td class="d-none d-xl-table-cell text-muted-2" style="font-size: .72rem;">
                                {{ \Illuminate\Support\Str::limit($log->user_agent, 60) }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty-state"><i class="bi bi-box-arrow-in-right"></i><p>No sign-ins recorded.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($logins->hasPages())
            <div class="card-body pt-3">{{ $logins->links() }}</div>
        @endif
    </div>
@endsection
