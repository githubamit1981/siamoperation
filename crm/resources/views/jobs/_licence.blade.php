{{-- The duty-exemption licence (Advance Authorisation / EPCG) this import or export is used against. --}}
<div class="card mb-3">
    <div class="card-header"><h2><i class="bi bi-patch-check me-1"></i> Licence</h2></div>
    <div class="card-body">
        <form method="POST" action="{{ route('licences.link', $job) }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-8">
                <label class="form-label" for="job-licence">{{ $job->licence ? 'Used against ' . $job->licence->licence_no : 'Used against a licence?' }}</label>
                <select id="job-licence" name="licence_id" class="form-select" @cannot('licences.edit') disabled @endcannot>
                    <option value="">None</option>
                    @foreach ($licenceOptions as $option)<option value="{{ $option->id }}" @selected($job->licence_id === $option->id)>{{ $option->licence_no }} &middot; {{ $option->typeLabel() }}</option>@endforeach
                </select>
            </div>
            @can('licences.edit')<div class="col-md-4 text-md-end"><button class="btn btn-outline-secondary" type="submit">Save</button></div>@endcan
        </form>
        @if ($job->licence)<div class="mt-2" style="font-size: .84rem;"><a href="{{ route('licences.show', $job->licence) }}">Open the licence</a> to see what has been imported and exported against it.</div>@endif
    </div>
</div>
