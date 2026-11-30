@extends('layouts.app')

@section('title', 'Backups')

@section('content')
    <div class="page-head">
        <div>
            <h1>Backups</h1>
            <p>The database and every uploaded document, saved into one archive. A backup only counts once a restore has been tested.</p>
        </div>

        @can('backups.create')
            <form method="POST" action="{{ route('backups.store') }}" data-confirm="Take a backup now? It usually takes a few seconds.">
                @csrf
                <button type="submit" class="btn btn-accent">
                    <i class="bi bi-cloud-arrow-up me-1"></i> Back up now
                </button>
            </form>
        @endcan
    </div>

    {{-- Health at a glance --}}
    @if ($overdue)
        <div class="alert alert-danger d-flex gap-2 align-items-start" role="alert">
            <i class="bi bi-exclamation-octagon-fill mt-1"></i>
            <div>
                <strong>{{ $last ? 'The last backup is out of date.' : 'No backup has been taken yet.' }}</strong>
                @if ($last)
                    It finished {{ $last->finished_at->diffForHumans() }}; a backup is expected at least every {{ $overdueHours }} hours.
                @endif
                Take one now, and check that the daily schedule is running.
            </div>
        </div>
    @else
        <div class="alert alert-success d-flex gap-2 align-items-start" role="status">
            <i class="bi bi-shield-check mt-1"></i>
            <div>
                <strong>Backups are up to date.</strong>
                Last good backup {{ $last->finished_at->diffForHumans() }} ({{ $last->file_name }}).
            </div>
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="stat-card tone-blue">
                <div class="stat-label">Last good backup</div>
                <div class="stat-value" style="font-size: 1.15rem;">
                    {{ $last ? \App\Support\Format::dt($last->finished_at, 'd M Y, H:i') : 'Never' }}
                </div>
                <div class="stat-foot">
                    @if ($last)
                        {{ number_format($last->tables_count) }} tables &middot; {{ number_format($last->rows_count) }} rows &middot; {{ $last->files_included }} {{ \Illuminate\Support\Str::plural('file', $last->files_included) }}
                    @else
                        Nothing to restore from yet
                    @endif
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card tone-{{ $lastVerified?->verify_ok ? 'green' : ($lastVerified ? 'red' : 'amber') }}">
                <div class="stat-label">Restore check</div>
                <div class="stat-value" style="font-size: 1.15rem;">
                    @if (! $lastVerified) Never tested
                    @elseif ($lastVerified->verify_ok) Passed
                    @else Failed
                    @endif
                </div>
                <div class="stat-foot">
                    {{ $lastVerified ? $lastVerified->verified_at->diffForHumans() : 'Use "Test restore" on a backup below' }}
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card tone-grey">
                <div class="stat-label">Schedule &amp; retention</div>
                <div class="stat-value" style="font-size: 1.15rem;">Daily, 02:00</div>
                <div class="stat-foot">Kept for {{ $retentionDays }} days &middot; a restore test runs every Sunday</div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>Backup history</h2>
            <span class="text-muted-2" style="font-size: .76rem;">Stored in <code>{{ $directory }}</code></span>
        </div>

        <div class="table-wrap">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Started</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th class="text-end d-none d-md-table-cell">Size</th>
                        <th class="d-none d-lg-table-cell">Contents</th>
                        <th>Restore check</th>
                        <th class="text-end"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($runs as $run)
                        <tr>
                            <td>
                                <div class="fw-650">{{ \App\Support\Format::dt($run->started_at, 'd M Y, H:i') }}</div>
                                <div class="text-muted-2" style="font-size: .74rem;">
                                    {{ $run->user?->name ?? ($run->type === 'scheduled' ? 'Scheduler' : 'Command line') }}
                                    @if ($run->durationSeconds() !== null) &middot; {{ $run->durationSeconds() }}s @endif
                                </div>
                            </td>
                            <td>{{ ucfirst($run->type) }}</td>
                            <td>
                                @if ($run->status === 'success')
                                    <span class="badge-soft badge-green">Saved</span>
                                    @if ($run->file_deleted_at)
                                        <div class="text-muted-2" style="font-size: .72rem;">Removed {{ $run->file_deleted_at->format('d M') }}</div>
                                    @endif
                                @elseif ($run->status === 'failed')
                                    <span class="badge-soft badge-red">Failed</span>
                                    <div class="text-danger" style="font-size: .72rem; max-width: 22rem;">{{ \Illuminate\Support\Str::limit($run->error, 140) }}</div>
                                @else
                                    <span class="badge-soft badge-amber">Running</span>
                                @endif
                            </td>
                            <td class="text-end num d-none d-md-table-cell">
                                {{ $run->file_size ? number_format($run->file_size / 1024, 1) . ' KB' : '—' }}
                            </td>
                            <td class="d-none d-lg-table-cell" style="font-size: .8rem;">
                                @if ($run->isSuccess())
                                    {{ number_format($run->tables_count) }} tables, {{ number_format($run->rows_count) }} rows, {{ $run->files_included }} {{ \Illuminate\Support\Str::plural('file', $run->files_included) }}
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @if ($run->verified_at)
                                    <span class="badge-soft badge-{{ $run->verify_ok ? 'green' : 'red' }}">{{ $run->verify_ok ? 'Passed' : 'Failed' }}</span>
                                    <div class="text-muted-2" style="font-size: .72rem; max-width: 18rem;">
                                        {{ \App\Support\Format::dt($run->verified_at, 'd M, H:i') }}
                                    </div>
                                @elseif ($run->hasFile())
                                    <span class="text-muted-2" style="font-size: .8rem;">Not tested</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="text-end">
                                @if ($run->hasFile() || $run->status !== 'running')
                                    <div class="d-inline-flex gap-1">
                                        @if ($run->hasFile())
                                        @can('backups.create')
                                            <form method="POST" action="{{ route('backups.verify', $run) }}"
                                                  data-confirm="Restore this backup into a scratch database to test it? Your live data is not touched.">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-secondary" type="submit" title="Restore into a scratch database and compare every table">
                                                    <i class="bi bi-patch-check me-1"></i> Test restore
                                                </button>
                                            </form>
                                        @endcan
                                        @can('backups.export')
                                            <a data-download data-share class="btn btn-sm btn-outline-secondary" href="{{ route('backups.download', $run) }}" title="Download this archive">
                                                <i class="bi bi-download"></i>
                                            </a>
                                        @endcan
                                        @endif
                                        @can('backups.delete')
                                            <form method="POST" action="{{ route('backups.destroy', $run) }}"
                                                  data-confirm="{{ $run->hasFile() ? ($run->id === $newestGoodId ? 'This is your newest good backup. Delete it and its archive from the server? It cannot be recovered.' : 'Delete this backup and its archive from the server? It cannot be recovered.') : 'Remove this entry from the list?' }}">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger" type="submit" title="{{ $run->hasFile() ? 'Delete this backup and its archive' : 'Remove this entry from the list' }}">
                                                    <i class="bi bi-trash"></i>@unless ($run->hasFile()) <span class="d-none d-md-inline ms-1">Remove</span>@endunless
                                                </button>
                                            </form>
                                        @endcan
                                    </div>
                                @endif
                            </td>
                        </tr>
                        @if ($run->verified_at && ! $run->verify_ok)
                            <tr>
                                <td colspan="7" class="text-danger" style="font-size: .8rem;">{{ $run->verify_note }}</td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted-2 py-5">No backups yet. Use "Back up now" to take the first one.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($runs->total() > 0)
            <div class="card-body pt-3">{{ $runs->links() }}</div>
        @endif
    </div>
@endsection
