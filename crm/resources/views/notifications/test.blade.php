@extends('layouts.app')

@section('title', 'Test email')

@section('content')
    <div class="page-head">
        <div>
            <h1>Test email</h1>
            <p>Send yourself a test message to prove that email works on this server, before real customers depend on it.</p>
        </div>
        <a href="{{ route('notifications.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Email log</a>
    </div>

    @unless ($settings['delivers'])
        <div class="alert alert-danger"><strong>Mail is not connected.</strong> The mailer is "{{ $settings['mailer'] }}", so emails are written to a file and never delivered. Set <code>MAIL_MAILER=smtp</code> and the mail account in the server's <code>.env</code>, then run <code>php artisan config:clear</code>.</div>
    @endunless

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <form method="POST" action="{{ route('notifications.test.send') }}" class="card h-100">
                @csrf
                <div class="card-header"><h2><i class="bi bi-envelope-check me-1"></i> Send a test</h2></div>
                <div class="card-body">
                    <label class="form-label" for="t-to">Send to</label>
                    <input id="t-to" type="email" name="to" class="form-control @error('to') is-invalid @enderror" value="{{ old('to', $defaultTo) }}" maxlength="191" required>
                    @error('to')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text mb-3">Use an address you can open. Another provider's inbox (Gmail, for example) is a good check that mail leaves the server.</div>

                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="method" id="m-direct" value="direct" @checked(old('method', 'direct') === 'direct')>
                        <label class="form-check-label" for="m-direct"><strong>Send now, directly.</strong> Tests the mail account: server name, port, user name and password. If it fails, the mail server's own message is shown here.</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="method" id="m-queued" value="queued" @checked(old('method') === 'queued')>
                        <label class="form-check-label" for="m-queued"><strong>Send through the queue.</strong> Exactly how real emails go. Also tests the scheduler and the queue: it should arrive within about a minute.</label>
                    </div>
                </div>
                <div class="card-footer text-end">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i> Send test email</button>
                </div>
            </form>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><h2>What is set up</h2></div>
                <dl class="mb-0 p-3" style="font-size: .86rem;">
                    <dt>Mailer</dt><dd>{{ $settings['mailer'] }}</dd>
                    @if ($settings['host'])
                        <dt>Server</dt><dd class="num">{{ $settings['host'] }}:{{ $settings['port'] }}@if ($settings['encryption']) ({{ $settings['encryption'] }})@endif</dd>
                        <dt>Account</dt><dd>{{ $settings['username'] ?: 'none' }}</dd>
                    @endif
                    <dt>Emails come from</dt><dd>{{ $settings['from_name'] }} &lt;{{ $settings['from'] }}&gt;</dd>
                    <dt>Queue</dt><dd>{{ $settings['queue'] }}</dd>
                    <dt>Site address</dt><dd class="num">{{ $settings['app_url'] }}</dd>
                </dl>
                <div class="px-3 pb-3 text-muted-2" style="font-size: .76rem;">The password is never shown. Change these in the server's <code>.env</code>, then run <code>php artisan config:clear</code>.</div>
            </div>
        </div>
    </div>

    @if (count($issues))
        <div class="card mb-3">
            <div class="card-header"><h2><i class="bi bi-exclamation-triangle me-1"></i> Things that will stop mail</h2></div>
            <div class="list-group list-group-flush">
                @foreach ($issues as $issue)
                    <div class="list-group-item"><strong>{{ $issue['label'] }}</strong><div class="text-muted-2" style="font-size: .82rem;">{{ $issue['detail'] }}</div></div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h2>Recent tests</h2>
            <a href="{{ route('notifications.test') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-clockwise me-1"></i> Refresh</a>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>When</th><th>To</th><th>How</th><th>Result</th></tr></thead>
                <tbody>
                    @forelse ($recent as $log)
                        <tr>
                            <td class="num">{{ \App\Support\Format::dt($log->created_at, 'd M Y, H:i') }}</td>
                            <td>{{ $log->to_email }}</td>
                            <td>{{ $log->template_key === \App\Services\Mail\MailTester::DIRECT ? 'Direct' : 'Queue' }}</td>
                            <td>
                                @if ($log->status === 'sent')<span class="badge-soft badge-green">Sent</span> <span class="text-muted-2" style="font-size: .76rem;">{{ $log->sent_at ? \App\Support\Format::dt($log->sent_at, 'H:i:s') : '' }}</span>
                                @elseif ($log->status === 'failed')<span class="badge-soft badge-red">Failed</span><div class="text-danger" style="font-size: .76rem; max-width: 34rem;">{{ $log->error }}</div>
                                @else<span class="badge-soft badge-amber">Waiting</span> <span class="text-muted-2" style="font-size: .76rem;">{{ $log->created_at->diffForHumans() }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted-2 py-4">No test sent yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer text-muted-2" style="font-size: .78rem;">A queued test still "Waiting" after two minutes means the scheduler cron line (or the queue worker) is not running. See <em>Email health</em> on the Email log.</div>
    </div>
@endsection
