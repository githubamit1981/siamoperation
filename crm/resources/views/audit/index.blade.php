@extends('layouts.app')

@section('title', 'Audit log')

@section('content')
    <div class="page-head">
        <div>
            <h1>Audit log</h1>
            <p>Every create, update and delete on a financial or status record, with its before and after values.</p>
        </div>
        <a href="{{ route('audit.logins') }}" class="btn btn-outline-secondary">
            <i class="bi bi-box-arrow-in-right me-1"></i> Sign-in log
        </a>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-6 col-md-3">
                    <label class="form-label" for="user_id">User</label>
                    <select id="user_id" name="user_id" class="form-select" data-autosubmit>
                        <option value="">Everyone</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected(request('user_id') == $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="event">Event</label>
                    <select id="event" name="event" class="form-select" data-autosubmit>
                        <option value="">All events</option>
                        @foreach (['created', 'updated', 'deleted', 'downloaded'] as $event)
                            <option value="{{ $event }}" @selected(request('event') === $event)>{{ ucfirst($event) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="from">From</label>
                    <input id="from" type="date" name="from" value="{{ request('from') }}" class="form-control">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="to">To</label>
                    <input id="to" type="date" name="to" value="{{ request('to') }}" class="form-control">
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
                        <th>When</th>
                        <th>User</th>
                        <th>Event</th>
                        <th>Record</th>
                        <th class="d-none d-lg-table-cell">Changes</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($activity as $entry)
                        <tr>
                            <td class="text-muted-2" style="font-size: .8rem;">{{ \App\Support\Format::dt($entry->created_at, 'd M Y H:i') }}</td>
                            <td>{{ $entry->user?->name ?? 'System' }}</td>
                            <td>
                                <span class="badge-soft badge-{{ match ($entry->event) {
                                    'created' => 'green', 'updated' => 'blue', 'deleted' => 'red', 'downloaded' => 'purple', default => 'grey',
                                } }}">{{ ucfirst($entry->event) }}</span>
                            </td>
                            <td class="num" style="font-size: .8rem;">
                                {{ class_basename($entry->auditable_type) }} #{{ $entry->auditable_id }}
                                @if ($entry->description)
                                    <div class="text-muted-2">{{ $entry->description }}</div>
                                @endif
                            </td>
                            <td class="d-none d-lg-table-cell" style="font-size: .78rem;">
                                @php $changes = \App\Support\AuditFormat::changes($entry); @endphp
                                @forelse (array_slice($changes, 0, 3) as $change)
                                    <div>
                                        <span class="text-muted-2">{{ $change['label'] }}:</span>
                                        @if ($change['old'] !== null && $entry->event === 'updated')
                                            <span class="text-muted-2 text-decoration-line-through">{{ $change['old'] }}</span> <i class="bi bi-arrow-right" style="font-size: .65rem;"></i>
                                        @endif
                                        <strong>{{ $change['new'] }}</strong>
                                    </div>
                                @empty
                                    <span class="text-muted-2">—</span>
                                @endforelse
                                @if (count($changes) > 3)
                                    <details class="mt-1">
                                        <summary class="text-muted-2" style="cursor: pointer;">{{ count($changes) - 3 }} more</summary>
                                        @foreach (array_slice($changes, 3) as $change)
                                            <div>
                                                <span class="text-muted-2">{{ $change['label'] }}:</span>
                                                @if ($change['old'] !== null && $entry->event === 'updated')
                                                    <span class="text-muted-2 text-decoration-line-through">{{ $change['old'] }}</span> <i class="bi bi-arrow-right" style="font-size: .65rem;"></i>
                                                @endif
                                                <strong>{{ $change['new'] }}</strong>
                                            </div>
                                        @endforeach
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty-state">
                                    <i class="bi bi-clock-history"></i>
                                    <p>No audit entries recorded yet.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($activity->hasPages())
            <div class="card-body pt-3">{{ $activity->links() }}</div>
        @endif
    </div>
@endsection
