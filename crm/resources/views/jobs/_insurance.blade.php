{{-- Marine cargo insurance policies covering this job. --}}
<div class="card mb-3">
    <div class="card-header">
        <h2><i class="bi bi-shield-check me-1"></i> Cargo insurance</h2>
        @can('jobs.edit')
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#insurance-modal"><i class="bi bi-plus-lg me-1"></i> Add a policy</button>
        @endcan
    </div>
    <div class="card-body">
        @forelse ($insurances as $policy)
            <div class="d-flex flex-wrap align-items-start gap-2 py-1 {{ ! $loop->last ? 'border-bottom' : '' }}">
                <div class="flex-grow-1">
                    <strong class="num">{{ $policy->policy_no }}</strong> &middot; {{ $policy->insurer }}@if ($policy->clauses) <span class="text-muted-2">({{ $policy->clauses }})</span>@endif
                    <div class="text-muted-2" style="font-size: .8rem;">
                        Sum insured {{ $policy->currency?->code }} {{ number_format((float) $policy->sum_insured, 2) }}@if ($policy->premium !== null) &middot; premium {{ number_format((float) $policy->premium, 2) }}@endif
                        @if ($policy->covered_from || $policy->covered_to) &middot; cover {{ $policy->covered_from ? \App\Support\Format::date($policy->covered_from) : '?' }} to {{ $policy->covered_to ? \App\Support\Format::date($policy->covered_to) : '?' }}@endif
                    </div>
                    @if ($policy->endsBeforeArrival())<div class="text-danger" style="font-size: .8rem;"><i class="bi bi-exclamation-triangle me-1"></i> Cover ends before the expected arrival ({{ \App\Support\Format::date($job->eta) }}).</div>@endif
                </div>
                @can('jobs.edit')
                    <form method="POST" action="{{ route('insurance.destroy', [$job, $policy]) }}" data-confirm="Remove this policy?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-secondary" type="submit">Remove</button></form>
                @endcan
            </div>
        @empty
            <div class="text-muted-2" style="font-size: .86rem;">No policy recorded for this job.</div>
        @endforelse
    </div>
</div>

@can('jobs.edit')
    <div class="modal fade" id="insurance-modal" tabindex="-1" aria-labelledby="insurance-title" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="POST" action="{{ route('insurance.store', $job) }}" class="modal-content">
                @csrf
                <div class="modal-header"><h2 class="modal-title fs-5" id="insurance-title">Cargo insurance policy</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label" for="in-insurer">Insurer</label><input id="in-insurer" name="insurer" class="form-control" maxlength="191" required></div>
                        <div class="col-md-6"><label class="form-label" for="in-policy">Policy number</label><input id="in-policy" name="policy_no" class="form-control" maxlength="80" required></div>
                        <div class="col-md-6"><label class="form-label" for="in-clauses">Clauses</label><input id="in-clauses" name="clauses" class="form-control" maxlength="191" placeholder="e.g. Institute Cargo Clauses (A)"></div>
                        <div class="col-md-3"><label class="form-label" for="in-sum">Sum insured</label><input id="in-sum" type="number" step="0.01" min="0.01" name="sum_insured" class="form-control" required></div>
                        <div class="col-md-3"><label class="form-label" for="in-cur">Currency</label>
                            <select id="in-cur" name="currency_id" class="form-select"><option value="">-</option>@foreach ($currencies as $c)<option value="{{ $c->id }}" @selected($job->currency_id === $c->id)>{{ $c->code }}</option>@endforeach</select></div>
                        <div class="col-md-4"><label class="form-label" for="in-prem">Premium</label><input id="in-prem" type="number" step="0.01" min="0" name="premium" class="form-control"></div>
                        <div class="col-md-4"><label class="form-label" for="in-from">Cover from</label><input id="in-from" type="date" name="covered_from" class="form-control"></div>
                        <div class="col-md-4"><label class="form-label" for="in-to">Cover to</label><input id="in-to" type="date" name="covered_to" class="form-control"></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save policy</button></div>
            </form>
        </div>
    </div>
@endcan
