{{-- Container (equipment) detention: the shipping line's charge for containers kept outside the port. Shown on sea jobs. --}}
@php $terms = $containerDetention['terms']; @endphp
<div class="card mb-3">
    <div class="card-header">
        <h2><i class="bi bi-box-seam me-1"></i> Container detention</h2>
        @can('jobs.edit')
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#equipment-modal"><i class="bi bi-pencil me-1"></i> Terms</button>
        @endcan
    </div>
    <div class="card-body">
        @if (! $terms)
            <div class="text-muted-2" style="font-size: .86rem;">No free days known. Choose the shipping line (its detention rule is then used) or type the free days under <em>Terms</em>. Then enter each container's out and in dates when you edit it.</div>
        @else
            <div class="text-muted-2 mb-2" style="font-size: .84rem;">{{ $terms['free_days'] }} free days, then {{ \App\Support\Format::money($terms['rate']) }} per container per day{{ $terms['from_rule'] ? ' (from the shipping line\'s rule)' : '' }}. Day one is the day the container leaves.</div>
            <div class="table-wrap">
                <table class="table mb-0">
                    <thead><tr><th>Container</th><th>Out</th><th>In</th><th class="text-end">Held</th><th class="text-end">Charge</th></tr></thead>
                    <tbody>
                        @foreach ($containerDetention['units'] as $row)
                            @php $u = $row['unit']; $st = $row['status']; @endphp
                            <tr>
                                <td class="num">{{ $u->displayVehicleNo() }}@if ($u->depot_name)<div class="text-muted-2" style="font-size: .72rem;">{{ $u->depot_name }}</div>@endif</td>
                                <td class="num">{{ ($o = $u->equipmentOutDate()) ? \App\Support\Format::date($o) : '-' }}</td>
                                <td class="num">{{ ($i = $u->equipmentInDate()) ? \App\Support\Format::date($i) : '-' }}</td>
                                <td class="text-end num">
                                    @if ($st)
                                        {{ $st['held_days'] }} d
                                        @if ($st['running'])<span class="badge-soft badge-red ms-1">running</span>
                                        @elseif ($st['ended'])<span class="badge-soft badge-grey ms-1">back</span>
                                        @elseif ($st['days_left'] <= 2)<span class="badge-soft badge-amber ms-1">{{ $st['days_left'] }} left</span>@endif
                                    @else - @endif
                                </td>
                                <td class="text-end num">{{ $st && $st['chargeable_days'] > 0 ? \App\Support\Format::money($st['amount']) . ' (' . $st['chargeable_days'] . ' d)' : '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    @if ($containerDetention['amount'] > 0)
                        <tfoot><tr><th colspan="4" class="text-end">Detention so far</th><th class="text-end num">{{ \App\Support\Format::money($containerDetention['amount']) }}</th></tr></tfoot>
                    @endif
                </table>
            </div>
        @endif
    </div>
</div>

@can('jobs.edit')
    <div class="modal fade" id="equipment-modal" tabindex="-1" aria-labelledby="equipment-title" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('equipment-terms.update', $job) }}" class="modal-content">
                @csrf @method('PATCH')
                <div class="modal-header"><h2 class="modal-title fs-5" id="equipment-title">Container detention terms</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12"><label class="form-label" for="eq-line">Shipping line</label>
                            <select id="eq-line" name="shipping_line_id" class="form-select"><option value="">-</option>@foreach ($containerDetention['lines'] as $line)<option value="{{ $line->id }}" @selected($job->shipping_line_id == $line->id)>{{ $line->name }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label" for="eq-free">Free days</label><input id="eq-free" type="number" min="0" max="365" name="equipment_free_days" class="form-control" value="{{ $job->equipment_free_days }}" placeholder="from the line's rule"></div>
                        <div class="col-6"><label class="form-label" for="eq-rate">Rate per container per day</label><input id="eq-rate" type="number" step="0.01" min="0" name="equipment_rate_per_day" class="form-control" value="{{ $job->equipment_rate_per_day ? round((float) $job->equipment_rate_per_day, 2) : '' }}" placeholder="from the line's rule"></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
            </form>
        </div>
    </div>
@endcan
