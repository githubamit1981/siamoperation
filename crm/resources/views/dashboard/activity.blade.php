{{-- The latest job status changes, and where the fleet is sitting --}}
<div class="card h-100">
    <div class="card-header"><h2>Latest movement</h2><span class="text-muted-2" style="font-size: .76rem;">Job status changes</span></div>
    @forelse ($activity as $entry)
        <a href="{{ route('jobs.show', $entry->job_id) }}" class="dash-row">
            <span class="dash-row__main">
                <strong class="num">{{ $entry->job?->job_no }}</strong>
                <small>
                    {{ \App\Models\Job::STATUSES[$entry->from_status] ?? ucfirst((string) $entry->from_status) }}
                    <i class="bi bi-arrow-right"></i>
                    {{ \App\Models\Job::STATUSES[$entry->to_status] ?? ucfirst($entry->to_status) }}
                    &middot; {{ $entry->changedBy?->name ?? 'System' }}
                </small>
            </span>
            <small class="text-muted-2 text-end">{{ $entry->created_at->diffForHumans(short: true) }}</small>
        </a>
    @empty
        <div class="card-body text-muted-2">No status changes recorded yet.</div>
    @endforelse

    @if ($borderPositions->isNotEmpty())
        <div class="dash-sub">Fleet position</div>
        <div class="card-body pt-2">
            @php $max = $borderPositions->max('vehicles') ?: 1; @endphp
            @foreach ($borderPositions as $position)
                <div class="mb-2">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-650" style="font-size: .8rem;">{{ $position->name }}</span>
                        <span class="num text-muted-2" style="font-size: .78rem;">{{ $position->vehicles }}</span>
                    </div>
                    <div class="progress progress-slim"><div class="progress-bar" style="width: {{ (int) round($position->vehicles / $max * 100) }}%"></div></div>
                </div>
            @endforeach
        </div>
    @endif
</div>
