@extends('layouts.app')

@section('title', 'Email log')

@section('content')
    <div class="page-head">
        <div>
            <h1>Email log</h1>
            <p>Every email the system has sent or tried to send. The wording of each is edited under Master data &rsaquo; Email templates.</p>
        </div>
        <div class="d-flex gap-2">
            @if (auth()->user()->isAdmin())
                <a href="{{ route('notifications.test') }}" class="btn btn-accent"><i class="bi bi-envelope-check me-1"></i> Send a test email</a>
            @endif
            <a href="{{ route('masters.list', 'notification-templates') }}" class="btn btn-outline-secondary"><i class="bi bi-envelope-paper me-1"></i> Email templates</a>
        </div>
    </div>

    {{-- Is email really set up for the jobs and everything around them? Same checks as `php artisan siam:mail-check`. --}}
    <div class="card mb-3">
        <div class="card-header">
            <h2><i class="bi bi-heart-pulse me-1"></i> Email health</h2>
            <span class="badge-soft badge-{{ ['ok' => 'green', 'warn' => 'amber', 'fail' => 'red'][$overall] }}">{{ ['ok' => 'Set up end to end', 'warn' => 'Works, with things to fix', 'fail' => 'Not ready'][$overall] }}</span>
        </div>
        <div class="list-group list-group-flush">
            @foreach ($checks as $check)
                @if ($check['level'] !== 'ok' || request('all'))
                    <div class="list-group-item d-flex gap-2 align-items-start">
                        <i class="bi bi-{{ ['ok' => 'check-circle text-success', 'warn' => 'exclamation-triangle text-warning', 'fail' => 'x-octagon text-danger'][$check['level']] }} mt-1"></i>
                        <div><strong>{{ $check['label'] }}</strong><div class="text-muted-2" style="font-size: .82rem;">{{ $check['detail'] }}</div></div>
                        <span class="ms-auto text-muted-2" style="font-size: .74rem;">{{ $check['area'] }}</span>
                    </div>
                @endif
            @endforeach
            @if ($overall === 'ok' && ! request('all'))
                <div class="list-group-item text-muted-2"><i class="bi bi-check-circle text-success me-1"></i> Everything checks out.</div>
            @endif
            <div class="list-group-item text-end"><a href="{{ request('all') ? route('notifications.index') : route('notifications.index', ['all' => 1]) }}" style="font-size: .8rem;">{{ request('all') ? 'Show only what needs fixing' : 'Show every check' }}</a></div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><h2>Every email, and when it goes</h2><span class="text-muted-2" style="font-size: .76rem;">Edit wording and switches in Master data &rsaquo; Email templates</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Email</th><th>For</th><th>Sent when</th><th class="text-center">On</th><th class="text-center">Automatic</th><th>Last sent</th></tr></thead>
                <tbody>
                    @foreach ($coverage as $row)
                        <tr>
                            <td><strong>{{ $row['name'] }}</strong><div class="text-muted-2 num" style="font-size: .72rem;">{{ $row['key'] }}</div></td>
                            <td>{{ \App\Models\NotificationTemplate::AUDIENCES[$row['audience']] ?? $row['audience'] }}</td>
                            <td class="text-muted-2" style="font-size: .8rem; max-width: 26rem;">{{ $row['trigger'] }}@if ($row['manual']) <span class="badge-soft badge-grey">by hand</span>@endif</td>
                            <td class="text-center">@if (! $row['exists'])<span class="badge-soft badge-red">missing</span>@else<i class="bi bi-{{ $row['active'] ? 'check-circle text-success' : 'dash-circle text-muted-2' }}"></i>@endif</td>
                            <td class="text-center">@if ($row['auto'])<i class="bi bi-{{ $row['automatic'] ? 'check-circle text-success' : 'dash-circle text-muted-2' }}"></i>@else<span class="text-muted-2">&ndash;</span>@endif</td>
                            <td class="text-muted-2" style="font-size: .8rem;">{{ $row['last'] ? \App\Support\Format::dt($row['last'], 'd M Y') . ' (' . $row['count'] . ')' : 'Never' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-4"><div class="stat-card tone-green"><div class="stat-label">Sent</div><div class="stat-value num">{{ $counts['sent'] ?? 0 }}</div></div></div>
        <div class="col-4"><div class="stat-card tone-amber"><div class="stat-label">Waiting</div><div class="stat-value num">{{ $counts['queued'] ?? 0 }}</div></div></div>
        <div class="col-4"><div class="stat-card tone-red"><div class="stat-label">Failed</div><div class="stat-value num">{{ $counts['failed'] ?? 0 }}</div><div class="stat-meta">{{ $counts['skipped'] ?? 0 }} skipped for lack of an address</div></div></div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-6"><label class="form-label" for="q">Search</label><input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Address or subject"></div>
                <div class="col-8 col-md-4">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach (['sent' => 'Sent', 'queued' => 'Waiting', 'failed' => 'Failed', 'skipped' => 'Skipped (no address)'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2 d-grid"><button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button></div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>When</th><th>To</th><th>Subject</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="num" style="font-size: .8rem;">{{ \App\Support\Format::dt($log->created_at, 'd M Y, H:i') }}<div class="text-muted-2">{{ $log->sender?->name ?? 'Scheduled' }}</div></td>
                            <td>{{ $log->to_name }}<div class="text-muted-2" style="font-size: .76rem;">{{ $log->to_email ?? 'no address' }}</div></td>
                            <td>{{ $log->subject }}@if ($log->attachment_name)<div class="text-muted-2" style="font-size: .74rem;"><i class="bi bi-paperclip"></i> {{ $log->attachment_name }}</div>@endif</td>
                            <td>
                                <span class="badge-soft badge-{{ ['sent' => 'green', 'queued' => 'amber', 'failed' => 'red', 'skipped' => 'grey'][$log->status] }}">{{ ucfirst($log->status === 'queued' ? 'waiting' : $log->status) }}</span>
                                @if ($log->error)<div class="text-danger" style="font-size: .74rem; max-width: 22rem;">{{ \Illuminate\Support\Str::limit($log->error, 160) }}</div>@endif
                            </td>
                            <td class="text-end">
                                @if ($log->status === 'failed')
                                    @can('settings.edit')
                                        <form method="POST" action="{{ route('notifications.retry', $log) }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Retry</button></form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted-2 py-5">No email has been sent yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $logs->links() }}</div>
@endsection
