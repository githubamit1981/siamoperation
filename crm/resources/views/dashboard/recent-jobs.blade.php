<div class="card h-100">
    <div class="card-header">
        <h2>Recent jobs</h2>
        <a href="{{ route('jobs.index') }}" class="btn btn-sm btn-outline-secondary">View all</a>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Job no</th>
                    <th>Customer</th>
                    <th class="d-none d-md-table-cell">Lane</th>
                    <th class="text-center d-none d-sm-table-cell">Veh</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recentJobs as $job)
                    <tr>
                        <td>
                            <a href="{{ route('jobs.show', $job) }}" class="table-link num">{{ $job->job_no }}</a>
                            <div class="text-muted-2" style="font-size: .74rem;">
                                @include('partials.mode-tag')
                                @shortdate($job->job_date)
                            </div>
                        </td>
                        <td>{{ $job->customer?->name ?? '-' }}</td>
                        <td class="d-none d-md-table-cell text-muted-2" style="font-size: .8rem;">{{ $job->tradeLane?->name ?? $job->modeLabel() }}</td>
                        <td class="text-center num d-none d-sm-table-cell">{{ $job->vehicles->count() }}</td>
                        <td><span class="badge-soft badge-{{ \App\Support\Format::statusTone($job->status) }}">{{ $job->statusLabel() }}</span></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <div class="empty-state">
                                <i class="bi bi-briefcase"></i>
                                <p>No jobs booked yet.</p>
                                @can('jobs.create')
                                    <a href="{{ route('jobs.create') }}" class="btn btn-sm btn-primary">Book the first job</a>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

