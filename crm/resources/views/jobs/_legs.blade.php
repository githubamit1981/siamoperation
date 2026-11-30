{{-- Legs of a door-to-door movement: the job this is a leg of, or the legs added to this job. --}}
@if ($job->parent_job_id)
    <div class="alert alert-info mb-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <i class="bi bi-signpost-2"></i>
            <span>{{ $job->leg_label ? $job->leg_label . ': ' : '' }}a {{ $job->modeLabel() }} leg of @if ($legs['parent'])<a href="{{ route('jobs.show', $legs['parent']) }}" class="fw-650 num">{{ $legs['parent']->job_no }}</a> ({{ $legs['parent']->modeLabel() }}, {{ $legs['parent']->statusLabel() }})@else a job you cannot see @endif.</span>
        </div>
        @if ($legs['siblings']->isNotEmpty())
            <div class="mt-1" style="font-size: .84rem;">Other legs:
                @foreach ($legs['siblings'] as $sibling)<a href="{{ route('jobs.show', $sibling) }}" class="num">{{ $sibling->job_no }}</a> ({{ $sibling->modeLabel() }}, {{ $sibling->statusLabel() }})@if (! $loop->last), @endif @endforeach
            </div>
        @endif
    </div>
@else
    {{-- A single-leg job shows no Legs card: "Add a leg" is in the Actions menu. --}}
    @if ($legs['children']->isNotEmpty())
    <div class="card mb-3">
        <div class="card-header">
            <h2><i class="bi bi-signpost-2 me-1"></i> Legs</h2>
            @can('jobs.create')
                @if (! $job->isClosed())
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#leg-modal"><i class="bi bi-plus-lg me-1"></i> Add a leg</button>
                @endif
            @endcan
        </div>
        <div class="card-body">
            @forelse ($legs['children'] as $leg)
                <div class="d-flex flex-wrap align-items-center gap-2 py-1">
                    <a href="{{ route('jobs.show', $leg) }}" class="table-link fw-650 num">{{ $leg->job_no }}</a>
                    <span class="badge-soft badge-grey">{{ $leg->modeLabel() }}</span>
                    <span class="badge-soft badge-{{ \App\Support\Format::statusTone($leg->status) }}">{{ $leg->statusLabel() }}</span>
                    <span class="text-muted-2" style="font-size: .84rem;">{{ $leg->leg_label }}</span>
                </div>
            @empty
                <div class="text-muted-2" style="font-size: .86rem;">This job is a single leg. Add a leg when the cargo continues in another mode (for example a road leg from the port), so each leg keeps its own units, milestones and billing.</div>
            @endforelse
        </div>
    </div>
    @endif

    @can('jobs.create')
        <div class="modal fade" id="leg-modal" tabindex="-1" aria-labelledby="leg-title" aria-hidden="true">
            <div class="modal-dialog">
                <form method="POST" action="{{ route('legs.store', $job) }}" class="modal-content">
                    @csrf
                    <div class="modal-header"><h2 class="modal-title fs-5" id="leg-title">Add a leg to {{ $job->job_no }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-5"><label class="form-label" for="leg-mode">Mode</label>
                                <select id="leg-mode" name="operation_type" class="form-select" required>@foreach ($legs['modes'] as $key => $label)<option value="{{ $key }}" @selected($key === 'road')>{{ $label }}</option>@endforeach</select></div>
                            <div class="col-md-7"><label class="form-label" for="leg-label">What this leg is</label><input id="leg-label" name="leg_label" class="form-control" maxlength="100" placeholder="e.g. Port to factory"></div>
                        </div>
                        <div class="form-text mt-2">The new job copies the customer, parties and cargo. You set its ports, dates and references, and it gets its own job number.</div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Create leg</button></div>
                </form>
            </div>
        </div>
    @endcan
@endif
