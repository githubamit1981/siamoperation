{{-- Bill of lading / airway bill: issued, released, surrendered. Shown on sea, air and rail jobs. --}}
@php
    $order = array_keys(\App\Services\Jobs\BlRelease::STATES);
    $at = array_search($job->bl_status ?: 'not_issued', $order, true);
    $dates = ['issued' => $job->bl_issued_on, 'released' => $job->bl_released_on, 'surrendered' => $job->bl_surrendered_on];
    $next = $bl['next'];
@endphp
<div class="card mb-3">
    <div class="card-header">
        <h2><i class="bi bi-file-earmark-check me-1"></i> Bill of lading / airway bill</h2>
        @if ($next && auth()->user()->can('jobs.edit'))
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#bl-modal"><i class="bi bi-arrow-right-circle me-1"></i> {{ ['issue' => 'Mark issued', 'release' => 'Release', 'surrender' => 'Mark surrendered'][$next] }}</button>
        @endif
    </div>
    <div class="card-body">
        <div class="pipeline mb-2">
            @foreach (\App\Services\Jobs\BlRelease::STATES as $key => $label)
                @continue($key === 'not_issued' || ($key === 'surrendered' && $job->bl_type && $job->bl_type !== 'original'))
                @php $index = array_search($key, $order, true); @endphp
                <div class="pipeline__step pipeline__step--{{ $index <= $at ? 'green' : 'grey' }} {{ $index <= $at ? '' : 'is-empty' }}">
                    <span class="pipeline__label">{{ $label }}</span>
                    <strong style="font-size: .85rem;">{{ $dates[$key] ? \App\Support\Format::date($dates[$key]) : ($index <= $at ? 'Done' : 'Waiting') }}</strong>
                </div>
            @endforeach
        </div>
        <div class="text-muted-2" style="font-size: .82rem;">
            {{ $job->hbl_awb_cn_no ? 'Bill no ' . $job->hbl_awb_cn_no : 'No bill number on the job yet' }}
            @if ($job->bl_type) &middot; {{ \App\Services\Jobs\BlRelease::TYPES[$job->bl_type] }} @endif
            @if ($job->bl_released_by) &middot; released by {{ $job->releasedBy?->name }} @endif
        </div>
        @if ($job->bl_status === 'not_issued' && \App\Support\MilestoneFacts::date($job, ['awb_issued']))
            <div class="alert alert-info mt-2 mb-0" style="font-size: .84rem;">The milestone <em>AWB issued</em> is complete, but the bill is not marked issued here yet.</div>
        @endif
        @if ($job->bl_hold_override_reason)
            <div class="alert alert-warning mt-2 mb-0" style="font-size: .84rem;"><strong>Released while held for payment:</strong> {{ $job->bl_hold_override_reason }}</div>
        @elseif ($bl['held'] > 0)
            <div class="alert alert-warning mt-2 mb-0" style="font-size: .84rem;"><i class="bi bi-lock me-1"></i> Held for payment: {{ \App\Support\Format::money($bl['held']) }} is unpaid on this job's invoices.</div>
        @endif
    </div>
</div>

@if ($next && auth()->user()->can('jobs.edit'))
    <div class="modal fade" id="bl-modal" tabindex="-1" aria-labelledby="bl-modal-title" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('bl.step', [$job, $next]) }}" class="modal-content">
                @csrf
                <div class="modal-header"><h2 class="modal-title fs-5" id="bl-modal-title">{{ ['issue' => 'Mark the bill issued', 'release' => 'Release the bill', 'surrender' => 'Mark the bill surrendered'][$next] }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <div class="row g-3">
                        @if ($next === 'issue')
                            <div class="col-12"><label class="form-label" for="bl-type">Type of bill</label>
                                <select id="bl-type" name="type" class="form-select" required><option value="">Select</option>@foreach (\App\Services\Jobs\BlRelease::TYPES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                        @endif
                        <div class="col-12"><label class="form-label" for="bl-on">Date</label><input id="bl-on" type="date" name="on" class="form-control" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}"></div>
                        @if ($next === 'release' && $bl['held'] > 0)
                            <div class="col-12">
                                <div class="alert alert-warning mb-2" style="font-size: .84rem;">{{ \App\Support\Format::money($bl['held']) }} is unpaid on this job. @if ($bl['canOverride'])Give a reason to release it anyway.@else Someone who can finalise billing must release it.@endif</div>
                                @if ($bl['canOverride'])
                                    <label class="form-label" for="bl-why">Reason for releasing a held bill</label>
                                    <textarea id="bl-why" name="override_reason" rows="2" class="form-control" minlength="10" maxlength="1000"></textarea>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
            </form>
        </div>
    </div>
@endif
