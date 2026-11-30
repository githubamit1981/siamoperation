{{-- Import clearance: the stages, the demurrage clock and the duty. Shown on import jobs only. --}}
@php $clock = $importClearance['demurrage']; @endphp
<div class="card mb-3">
    <div class="card-header">
        <h2><i class="bi bi-box-arrow-in-down me-1"></i> Import clearance</h2>
        <div class="d-flex gap-2">
            @can('expenses.create')
                @if ((float) $job->duty_amount > 0 && ! $importClearance['dutyBooked'])
                    <form method="POST" action="{{ route('clearance.book-duty', $job) }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit"><i class="bi bi-cash-stack me-1"></i> Book duty as expense</button></form>
                @endif
            @endcan
            @can('jobs.edit')
                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#clearance-modal"><i class="bi bi-pencil me-1"></i> Update stages</button>
            @endcan
        </div>
    </div>
    <div class="card-body">
        <div class="pipeline mb-3">
            @foreach ($importClearance['stages'] as $stage)
                <div class="pipeline__step pipeline__step--{{ $stage['done'] ? 'green' : 'grey' }} {{ $stage['done'] ? '' : 'is-empty' }}">
                    <span class="pipeline__label">{{ $stage['label'] }}</span>
                    <strong style="font-size: .85rem;">{{ $stage['on'] ? \App\Support\Format::date($stage['on']) : ($stage['done'] ? 'Done' : 'Waiting') }}</strong>
                    @if ($stage['ref'])<span class="text-muted-2" style="font-size: .72rem;">{{ $stage['ref'] }}</span>@endif
                </div>
            @endforeach
        </div>

        @if ($clock)
            <div class="alert alert-{{ $clock['running'] ? 'danger' : ($clock['days_left'] <= 2 && ! $clock['ended'] ? 'warning' : 'info') }} mb-0">
                <strong>Port free time:</strong> {{ $clock['free_days'] }} days from discharge on {{ \App\Support\Format::date($job->discharge_on) }}; the last free day is <strong>{{ \App\Support\Format::date($clock['last_free_day']) }}</strong>.
                @if ($clock['ended'])
                    The cargo left on {{ \App\Support\Format::date($job->cfs_out_on) }}
                    @if ($clock['chargeable_days'] > 0): <strong>{{ $clock['chargeable_days'] }} chargeable day(s), demurrage {{ \App\Support\Format::money($clock['amount']) }}</strong> ({{ $clock['units'] }} {{ \Illuminate\Support\Str::plural('unit', $clock['units']) }} at {{ \App\Support\Format::money($clock['rate']) }} a day).@else, inside the free time.@endif
                @elseif ($clock['running'])
                    <strong>Demurrage is running: {{ $clock['chargeable_days'] }} day(s), {{ \App\Support\Format::money($clock['amount']) }} so far</strong> ({{ $clock['units'] }} {{ \Illuminate\Support\Str::plural('unit', $clock['units']) }} at {{ \App\Support\Format::money($clock['rate']) }} a day). Move the cargo out to stop it.
                @else
                    {{ $clock['days_left'] }} day(s) of free time left.
                @endif
            </div>
        @else
            <div class="text-muted-2" style="font-size: .85rem;">Enter the discharge date and the free days (or pick the shipping line, whose rule fills them in) to start the demurrage clock.</div>
        @endif
    </div>
</div>

@can('jobs.edit')
    <div class="modal fade" id="clearance-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <form class="modal-content" method="POST" action="{{ route('clearance.update', $job) }}">
                @csrf @method('PATCH')
                <div class="modal-header"><h5 class="modal-title">Import clearance: {{ $job->job_no }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="row g-3">
                        @php
                            $dates = ['igm_date' => 'IGM date', 'discharge_on' => 'Discharged on', 'duty_paid_on' => 'Duty paid on', 'examination_on' => 'Examination on', 'out_of_charge_on' => 'Out of charge on', 'do_date' => 'Delivery order date', 'cfs_in_on' => 'Into CFS / ICD on', 'cfs_out_on' => 'Out of port / CFS on'];
                        @endphp
                        <div class="col-md-6"><label class="form-label" for="c-line">Shipping line</label>
                            <select id="c-line" name="shipping_line_id" class="form-select"><option value="">None</option>@foreach ($importClearance['lines'] as $line)<option value="{{ $line->id }}" @selected($job->shipping_line_id == $line->id)>{{ $line->name }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label" for="c-igm">IGM number</label><input id="c-igm" name="igm_no" class="form-control" value="{{ $job->igm_no }}" maxlength="60"></div>
                        @foreach ($dates as $field => $label)
                            <div class="col-6 col-md-3"><label class="form-label" for="c-{{ $field }}">{{ $label }}</label><input id="c-{{ $field }}" type="date" name="{{ $field }}" class="form-control" value="{{ $job->{$field}?->format('Y-m-d') }}"></div>
                        @endforeach
                        <div class="col-md-4"><label class="form-label" for="c-duty">Duty amount</label><input id="c-duty" type="number" step="0.01" min="0" name="duty_amount" class="form-control" value="{{ $job->duty_amount }}"></div>
                        <div class="col-md-4"><label class="form-label" for="c-do">Delivery order number</label><input id="c-do" name="do_no" class="form-control" value="{{ $job->do_no }}" maxlength="60"></div>
                        <div class="col-md-4"><label class="form-label" for="c-cfs">CFS / ICD name</label><input id="c-cfs" name="cfs_name" class="form-control" value="{{ $job->cfs_name }}" maxlength="191"></div>
                        <div class="col-md-6"><label class="form-label" for="c-free">Free days at the port</label><input id="c-free" type="number" min="0" max="365" name="port_free_days" class="form-control" value="{{ $job->port_free_days }}"><div class="form-text">Leave empty to take it from the shipping line's rule.</div></div>
                        <div class="col-md-6"><label class="form-label" for="c-rate">Demurrage per unit per day</label><input id="c-rate" type="number" step="0.01" min="0" name="demurrage_per_day" class="form-control" value="{{ $job->demurrage_per_day }}"></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
            </form>
        </div>
    </div>
@endcan
