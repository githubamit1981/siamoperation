{{-- Documents tab on the job: the originals the bill needs (received or not, one click to mark one received), the proof of
     delivery per unit, and what has been uploaded. The full documents page keeps everything else (checklist, sending to
     the customer, generated documents). --}}
@php
    $gate = $overview['gate'];
    $job->loadMissing(['documentSubmissions.documentType', 'documents.documentType']);
    $units = $job->vehicles->where('status', '!=', 'cancelled');
@endphp
<div class="row g-3">
    <div class="col-xxl-6">
        <div class="card mb-3">
            <div class="card-header">
                <h2>Originals needed for billing</h2>
                <span class="badge-soft {{ $gate['passed'] ? 'badge-green' : 'badge-amber' }}">{{ count($gate['received']) }} of {{ count($gate['received']) + count($gate['missing']) }} in hand</span>
            </div>
            <ul class="list-unstyled mb-0">
                @forelse (collect($gate['received'])->map(fn ($t) => [$t, true])->merge(collect($gate['missing'])->map(fn ($t) => [$t, false])) as [$type, $in])
                    <li class="d-flex align-items-center gap-2 px-3 py-2 border-bottom" style="font-size: .88rem;">
                        @if ($in)
                            <i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i><span class="visually-hidden">Received:</span>
                        @else
                            <i class="bi bi-circle text-wait" aria-hidden="true"></i><span class="visually-hidden">Missing:</span>
                        @endif
                        <span>{{ $type->name }}</span>
                        @if (! $in)
                            @can('documents.edit')
                                <form method="POST" action="{{ route('documents.received', [$job, $type]) }}" class="ms-auto">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Mark received</button>
                                </form>
                            @endcan
                        @else
                            <span class="ms-auto text-muted-2" style="font-size: .78rem;">received</span>
                        @endif
                    </li>
                @empty
                    <li class="px-3 py-3 text-muted-2" style="font-size: .86rem;">No originals are required before billing this job.</li>
                @endforelse
            </ul>
        </div>

        @if ($units->isNotEmpty())
            <div class="card mb-3">
                <div class="card-header"><h2>Proof of delivery</h2></div>
                <ul class="list-unstyled mb-0">
                    @foreach ($units as $unit)
                        <li class="d-flex align-items-center gap-2 px-3 py-2 border-bottom" style="font-size: .88rem;">
                            <span class="num fw-650">{{ $unit->displayVehicleNo() }}</span>
                            @if ($unit->pod_received_at)
                                <span class="badge-soft badge-{{ $unit->pod_condition === 'ok' ? 'green' : 'red' }}">{{ ['ok' => 'Received in good order', 'shortage' => 'Shortage', 'damage' => 'Damage'][$unit->pod_condition] ?? 'Received' }}</span>
                                <span class="text-muted-2">{{ $unit->pod_received_by }}, {{ \App\Support\Format::dt($unit->pod_received_at, 'd M Y, H:i') }}</span>
                            @elseif ($unit->status === 'delivered')
                                <span class="badge-soft badge-amber">Delivered: proof not recorded</span>
                                @can('vehicles.edit')
                                    <button type="button" class="btn btn-sm btn-outline-primary ms-auto" data-bs-toggle="modal" data-bs-target="#pod-{{ $unit->id }}">Record proof</button>
                                @endcan
                            @else
                                <span class="text-muted-2">not delivered yet</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    <div class="col-xxl-6">
        <div class="card mb-3">
            <div class="card-header">
                <h2>Documents on this job</h2>
                <a href="{{ route('documents.index', $job) }}" class="btn btn-sm btn-primary"><i class="bi bi-folder2-open me-1" aria-hidden="true"></i> Open all documents</a>
            </div>
            <div class="table-wrap">
                <table class="table table-stack mb-0">
                    <caption class="visually-hidden">Documents recorded and uploaded on this job</caption>
                    <thead><tr><th scope="col">Document</th><th scope="col">State</th></tr></thead>
                    <tbody>
                        @forelse ($job->documentSubmissions->sortByDesc('id') as $sub)
                            <tr>
                                <td class="stack-full">{{ $sub->documentType?->name ?? '—' }}<span class="sub-line">{{ $sub->reference_no ? 'Ref ' . $sub->reference_no . ' · ' : '' }}{{ $sub->received_on ? 'received ' . \App\Support\Format::date($sub->received_on) : '' }}</span></td>
                                <td data-label="State"><span class="badge-soft badge-{{ in_array($sub->state, ['received', 'sent', 'acknowledged'], true) ? 'green' : 'grey' }}">{{ ucfirst($sub->state) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="stack-full text-muted-2 py-3">Nothing recorded yet.</td></tr>
                        @endforelse
                        @foreach ($job->documents->sortByDesc('id') as $file)
                            <tr>
                                <td class="stack-full"><i class="bi bi-paperclip me-1" aria-hidden="true"></i>{{ $file->title ?: ($file->documentType?->name ?? $file->original_name) }}<span class="sub-line">{{ $file->original_name }} · uploaded {{ \App\Support\Format::date($file->created_at) }}</span></td>
                                <td data-label="State"><span class="badge-soft badge-blue">Uploaded</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body py-2 text-muted-2" style="font-size: .8rem;">The full page also has the job checklist, sending documents to the customer, and printing the job's own documents.</div>
        </div>
    </div>
</div>
