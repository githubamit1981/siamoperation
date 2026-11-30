{{-- Export stages: shown on sea, air and rail export jobs. --}}
@php $cutDays = $exportStages['cutOffDays']; @endphp
<div class="card mb-3">
    <div class="card-header">
        <h2><i class="bi bi-box-arrow-up me-1"></i> Export stages</h2>
        @can('jobs.edit')
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#export-stages-modal"><i class="bi bi-pencil me-1"></i> Update stages</button>
        @endcan
    </div>
    <div class="card-body">
        <div class="pipeline mb-2">
            @foreach ($exportStages['stages'] as $stage)
                <div class="pipeline__step pipeline__step--{{ $stage['done'] ? 'green' : 'grey' }} {{ $stage['done'] ? '' : 'is-empty' }}">
                    <span class="pipeline__label">{{ $stage['label'] }}</span>
                    <strong style="font-size: .85rem;">{{ $stage['on'] ? \App\Support\Format::date($stage['on']) : ($stage['done'] ? 'Done' : 'Waiting') }}</strong>
                    @if ($stage['ref'])<span class="text-muted-2" style="font-size: .72rem;">{{ $stage['ref'] }}</span>@endif
                </div>
            @endforeach
        </div>
        @if ($cutDays !== null && $job->operation_type !== 'sea')
            <div class="alert alert-{{ $cutDays < 0 ? 'danger' : ($cutDays <= 2 ? 'warning' : 'info') }} mb-0" style="font-size: .86rem;">
                <strong>Cut-off {{ \App\Support\Format::date($job->cut_off_on) }}:</strong>
                {{ $cutDays < 0 ? abs($cutDays) . ' day(s) ago and the cargo has not been gated in or shipped' : ($cutDays === 0 ? 'today' : $cutDays . ' day(s) left') }}.
            </div>
        @endif
        <div class="text-muted-2 mt-2" style="font-size: .76rem;">The shipping bill number and date and the let-export date are entered on the job itself (after compliance sign-off).</div>
    </div>
</div>

@can('jobs.edit')
    <div class="modal fade" id="export-stages-modal" tabindex="-1" aria-labelledby="export-stages-title" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="POST" action="{{ route('export-stages.update', $job) }}" class="modal-content">
                @csrf @method('PATCH')
                <div class="modal-header"><h2 class="modal-title fs-5" id="export-stages-title">Export stages</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <div class="row g-3">
                        @if ($job->operation_type === 'sea')
                            <div class="col-md-4"><label class="form-label" for="es-fn">Forwarding note</label><input id="es-fn" type="date" name="forwarding_note_on" class="form-control" value="{{ old('forwarding_note_on', $job->forwarding_note_on?->toDateString()) }}"></div>
                            <div class="col-md-4"><label class="form-label" for="es-gate">Gate-in at port / CFS</label><input id="es-gate" type="date" name="gate_in_on" class="form-control" value="{{ old('gate_in_on', $job->gate_in_on?->toDateString()) }}"></div>
                            <div class="col-md-4"><label class="form-label" for="es-stuff">Stuffing</label><input id="es-stuff" type="date" name="stuffing_on" class="form-control" value="{{ old('stuffing_on', $job->stuffing_on?->toDateString()) }}"></div>
                            <div class="col-md-4"><label class="form-label" for="es-cfs">CFS / port name</label><input id="es-cfs" name="cfs_name" class="form-control" maxlength="191" value="{{ old('cfs_name', $job->cfs_name) }}"></div>
                            <div class="col-md-4"><label class="form-label" for="es-vgm">VGM number</label><input id="es-vgm" name="vgm_no" class="form-control" maxlength="60" value="{{ old('vgm_no', $job->vgm_no) }}"></div>
                            <div class="col-md-4"><label class="form-label" for="es-vgmw">VGM weight</label><input id="es-vgmw" type="number" step="0.001" min="0" name="vgm_weight" class="form-control" value="{{ old('vgm_weight', $job->vgm_weight ? round((float) $job->vgm_weight, 3) : '') }}"></div>
                            <div class="col-md-4"><label class="form-label" for="es-vgmd">VGM submitted on</label><input id="es-vgmd" type="date" name="vgm_on" class="form-control" value="{{ old('vgm_on', $job->vgm_on?->toDateString()) }}"></div>
                        @endif
                        <div class="col-md-4"><label class="form-label" for="es-ship">{{ ['sea' => 'Shipped on board', 'air' => 'Flown on', 'rail' => 'Dispatched on'][$job->operation_type] ?? 'Shipped on' }}</label><input id="es-ship" type="date" name="shipped_on_board_on" class="form-control" value="{{ old('shipped_on_board_on', $job->shipped_on_board_on?->toDateString()) }}"></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
            </form>
        </div>
    </div>
@endcan
