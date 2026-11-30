@extends('layouts.portal')

@section('title', 'Shipment ' . $job->job_no)

@php
    use App\Support\CustomerView;
    $labels = \App\Support\UnitLabels::for($job->operation_type);
    $units = $job->vehicles->where('status', '!=', 'cancelled');
@endphp

@section('content')
    <div class="page-head">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h1 class="mb-0 num">{{ $job->job_no }}</h1>
                <span class="badge-soft badge-{{ CustomerView::stageTone($job) }}">{{ CustomerView::stageLabel($job) }}</span>
            </div>
            <p>{{ ucfirst($job->shipment_type) }} &middot; {{ $job->modeLabel() }} &middot; {{ $job->loadingPoint?->name ?? '—' }} → {{ $job->deliveryPoint?->name ?? '—' }}</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('portal.queries.create', ['job' => $job->id]) }}" class="btn btn-outline-primary"><i class="bi bi-chat-dots me-1"></i> Raise a query</a>
            <a href="{{ route('portal.jobs') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> My shipments</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header"><h2>Details</h2></div>
                <div class="card-body">
                    <dl class="row mb-0" style="font-size:.9rem;">
                        <dt class="col-sm-4 fw-normal text-muted-2">Booked</dt><dd class="col-sm-8">@shortdate($job->job_date)</dd>
                        <dt class="col-sm-4 fw-normal text-muted-2">Consignee</dt><dd class="col-sm-8">{{ $job->consignee?->name ?? '—' }}</dd>
                        <dt class="col-sm-4 fw-normal text-muted-2">Goods</dt><dd class="col-sm-8">{{ $job->item_details ?: '—' }}</dd>
                        <dt class="col-sm-4 fw-normal text-muted-2">{{ ucfirst($labels['plural']) }}</dt>
                        <dd class="col-sm-8">{{ $units->count() }}
                            @if ($job->gross_weight) &middot; {{ rtrim(rtrim(number_format((float) $job->gross_weight, 3), '0'), '.') }} {{ $job->weight_type }}@endif
                            @if ($job->no_of_packages) &middot; {{ $job->no_of_packages }} {{ strtolower($job->packing_type ?: 'packages') }}@endif
                        </dd>
                        @if ($job->customer_order_no)<dt class="col-sm-4 fw-normal text-muted-2">Your order no</dt><dd class="col-sm-8">{{ $job->customer_order_no }}</dd>@endif
                        @if ($job->etd)<dt class="col-sm-4 fw-normal text-muted-2">Due to leave</dt><dd class="col-sm-8">@shortdate($job->etd)</dd>@endif
                        @if ($job->eta)<dt class="col-sm-4 fw-normal text-muted-2">Expected arrival</dt><dd class="col-sm-8">@shortdate($job->eta)</dd>@endif
                        {{-- Customs numbers are the customer's own filing references. --}}
                        @if ($job->sb_no)<dt class="col-sm-4 fw-normal text-muted-2">Shipping Bill</dt><dd class="col-sm-8 num">{{ $job->sb_no }}@if ($job->sb_date) &middot; @shortdate($job->sb_date)@endif</dd>@endif
                        @if ($job->be_no)<dt class="col-sm-4 fw-normal text-muted-2">Bill of Entry</dt><dd class="col-sm-8 num">{{ $job->be_no }}@if ($job->be_date) &middot; @shortdate($job->be_date)@endif</dd>@endif
                        @if ($job->leo_date)<dt class="col-sm-4 fw-normal text-muted-2">LEO</dt><dd class="col-sm-8">@shortdate($job->leo_date)</dd>@endif
                        @if ($job->incoterm)<dt class="col-sm-4 fw-normal text-muted-2">Incoterm</dt><dd class="col-sm-8">{{ $job->incoterm->code }}</dd>@endif
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header"><h2>Invoices</h2></div>
                <div class="list-group list-group-flush">
                    @forelse ($invoices as $invoice)
                        <a data-download class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" href="{{ route('portal.invoices.pdf', $invoice->id) }}">
                            <span><span class="num fw-650">{{ $invoice->invoice_no }}</span>
                                <span class="d-block text-muted-2" style="font-size: .74rem;">₹ {{ \App\Support\Format::money($invoice->grand_total_inr) }} &middot; {{ ucfirst(str_replace('_', ' ', $invoice->status)) }}@if ($invoice->isDisputed()) &middot; <span class="text-danger">disputed</span>@endif</span></span>
                            <i class="bi bi-file-earmark-pdf"></i>
                        </a>
                    @empty
                        <div class="list-group-item text-muted-2">Not invoiced yet.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- Every truck, container or wagon: its own milestones (planned against actual), its LR and its delivery proof. --}}
    <div class="card mb-3">
        <div class="card-header"><h2>{{ ucfirst($labels['plural']) }}</h2><span class="text-muted-2" style="font-size:.8rem;">{{ $units->count() }}</span></div>
        <div class="card-body">
            @forelse ($units as $unit)
                @php
                    $late = CustomerView::overdueSteps($unit);
                    $lr = $lrs[$unit->id] ?? null;
                @endphp
                <div class="portal-vehicle mb-3 pb-3" style="border-bottom: 1px solid var(--border);">
                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                        <div>
                            <span class="fw-650 num">{{ $unit->displayVehicleNo() }}</span>
                            @if ($unit->vehicleType)<span class="text-muted-2 ms-2" style="font-size:.8rem;">{{ $unit->vehicleType->name }}</span>@endif
                            @if ($late->isNotEmpty())
                                <span class="badge-soft badge-red ms-2"><i class="bi bi-hourglass-split"></i> Behind schedule: {{ $late->first()->name }} was due {{ $late->first()->planned_date->format('d M') }}</span>
                            @endif
                        </div>
                        <span class="badge-soft badge-{{ \App\Support\Format::statusTone($unit->status) }}">{{ ucfirst(str_replace('_', ' ', $unit->status)) }}</span>
                    </div>

                    @if ($lr)
                        <div class="p-2 mb-2 rounded" style="background: var(--surface-2); font-size:.82rem;">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <div><strong>LR {{ $lr['lr_no'] }}</strong> &middot; @shortdate($lr['lr_date'])
                                    @if ($lr['eway_bill_no']) &middot; E-way bill {{ $lr['eway_bill_no'] }}@if ($lr['eway_bill_date']) dated @shortdate($lr['eway_bill_date'])@endif @if ($lr['eway_bill_valid_until']) (valid to @shortdate($lr['eway_bill_valid_until']))@endif @endif
                                </div>
                                <a data-download href="{{ route('portal.lr.pdf', $lr['id']) }}"><i class="bi bi-file-earmark-pdf"></i> Download LR</a>
                            </div>
                            <div class="text-muted-2 mt-1">
                                {{ $lr['packages_count'] }} @if ($lr['actual_weight']) &middot; {{ rtrim(rtrim(number_format((float) $lr['actual_weight'], 3), '0'), '.') }} {{ $lr['weight_unit'] }}@endif
                                @foreach (['trip_no' => 'Trip', 'so_sto_no' => 'SO/STO', 'delivery_number' => 'Delivery no', 'shipment_no' => 'Shipment no', 'billing_document_no' => 'Billing doc', 'customer_invoice_no' => 'Your invoice', 'sb_no' => 'SB'] as $f => $label)
                                    @if ($lr[$f]) &middot; {{ $label }} {{ $lr[$f] }}@endif
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($unit->milestones->isNotEmpty())
                        <ol class="portal-steps">
                            @foreach ($unit->milestones->sortBy('sequence') as $step)
                                @php $overdue = $late->contains('id', $step->id); @endphp
                                <li class="{{ $step->actual_date ? 'is-done' : '' }}">
                                    <span class="portal-steps__dot"><i class="bi bi-{{ $step->actual_date ? 'check-lg' : ($overdue ? 'exclamation' : 'circle') }} {{ $overdue ? 'text-danger' : '' }}"></i></span>
                                    <span class="portal-steps__name">{{ $step->name }}</span>
                                    <span class="portal-steps__date {{ $overdue ? 'text-danger' : '' }}">
                                        @if ($step->actual_date){{ $step->actual_date->format('d M') }}@elseif ($step->planned_date)<span class="text-muted-2">due {{ $step->planned_date->format('d M') }}</span>@endif
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                    @endif

                    @if ($unit->pod_received_at)
                        <div class="mt-2" style="font-size: .8rem;">
                            <i class="bi bi-patch-check text-success"></i> Delivered and received by {{ $unit->pod_received_by }}, {{ \App\Support\Format::dt($unit->pod_received_at, 'd M Y, H:i') }}
                            &middot; {{ ['ok' => 'in good order', 'shortage' => 'shortage noted', 'damage' => 'damage noted'][$unit->pod_condition] ?? '' }}
                            @if ($unit->pod_condition !== 'ok' && $unit->pod_note) ({{ $unit->pod_note }})@endif
                            @if (in_array($unit->pod_condition, ['shortage', 'damage'], true))
                                &middot; <a href="{{ route('portal.queries.create', ['job' => $job->id, 'unit' => $unit->id, 'type' => $unit->pod_condition]) }}">Raise a claim</a>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <div class="text-muted-2">No {{ $labels['noun'] }} has been placed on this shipment yet.</div>
            @endforelse
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h2>Documents</h2>
                    @if ($documents->isNotEmpty() || $job->vehicles->isNotEmpty())
                        <a data-download data-share href="{{ route('portal.job.zip', $job->id) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-zip me-1"></i> Download all</a>
                    @endif
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($documents as $document)
                        <a data-download class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" href="{{ route('portal.documents.download', $document->id) }}">
                            <span>{{ $document->title }}<span class="d-block text-muted-2" style="font-size: .74rem;">{{ $document->documentType?->name }} &middot; @shortdate($document->created_at)</span></span>
                            <i class="bi bi-download"></i>
                        </a>
                    @empty
                        <div class="list-group-item text-muted-2">No documents have been shared yet.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card h-100" id="send-document">
                <div class="card-header"><h2>Send us a document</h2></div>
                <div class="card-body">
                    @foreach ($requests as $asked)
                        <div class="alert {{ $asked->isOverdue() ? 'alert-danger' : 'alert-warning' }} py-2 mb-3" style="font-size:.84rem;">
                            <div class="fw-semibold"><i class="bi bi-file-earmark-arrow-up me-1"></i> We need: {{ $asked->title }}@if ($asked->due_on) <span class="fw-normal">by {{ $asked->due_on->format('d M Y') }}</span>@endif</div>
                            @if ($asked->note)<div class="mt-1">{{ $asked->note }}</div>@endif
                            <form method="POST" action="{{ route('portal.uploads.store', $job->id) }}" enctype="multipart/form-data" class="d-flex gap-2 mt-2 flex-wrap">
                                @csrf
                                <input type="hidden" name="request_id" value="{{ $asked->id }}">
                                <input type="hidden" name="title" value="{{ $asked->title }}">
                                <input type="file" name="file" class="form-control form-control-sm" style="max-width: 260px;" required aria-label="File for {{ $asked->title }}">
                                <button class="btn btn-sm btn-primary text-nowrap"><i class="bi bi-upload me-1"></i> Send</button>
                            </form>
                        </div>
                    @endforeach
                    <form method="POST" action="{{ route('portal.uploads.store', $job->id) }}" enctype="multipart/form-data" class="mb-3">
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-6">
                                <select name="document_type_id" class="form-select form-select-sm" aria-label="Document type">
                                    <option value="">Type of document</option>
                                    @foreach ($documentTypes as $type)
                                        <option value="{{ $type->id }}" @selected(old('document_type_id') == $type->id)>{{ $type->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <input name="title" value="{{ old('title') }}" class="form-control form-control-sm @error('title') is-invalid @enderror" placeholder="Title, e.g. Commercial invoice 1182" required>
                            </div>
                            <div class="col-12">
                                <input type="file" name="file" class="form-control form-control-sm @error('file') is-invalid @enderror" required>
                                @error('file') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                <div class="form-text" style="font-size:.72rem;">PDF, picture, Excel or Word, up to 10 MB. Our team reviews it before it is filed on the shipment.</div>
                            </div>
                            <div class="col-12 d-flex gap-2">
                                <input name="note" value="{{ old('note') }}" class="form-control form-control-sm" placeholder="Note (optional)">
                                <button class="btn btn-sm btn-primary text-nowrap"><i class="bi bi-upload me-1"></i> Send</button>
                            </div>
                        </div>
                    </form>

                    @if ($uploads->isNotEmpty())
                        <div class="list-group list-group-flush" style="font-size:.84rem;">
                            @foreach ($uploads as $upload)
                                <div class="list-group-item px-0 d-flex justify-content-between gap-2">
                                    <span><a data-download href="{{ route('portal.uploads.file', $upload->id) }}">{{ $upload->title }}</a>
                                        @if ($upload->rejection_reason)<span class="d-block text-danger" style="font-size:.74rem;">{{ $upload->rejection_reason }}</span>@endif
                                    </span>
                                    <span class="badge-soft badge-{{ ['submitted' => 'amber', 'accepted' => 'green', 'rejected' => 'red'][$upload->status] }} align-self-start">{{ $upload->statusLabel() }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if ($queries->isNotEmpty())
        <div class="card mt-3">
            <div class="card-header"><h2>Your queries on this shipment</h2></div>
            <div class="list-group list-group-flush">
                @foreach ($queries as $query)
                    <a href="{{ route('portal.queries.show', $query->id) }}" class="list-group-item list-group-item-action d-flex justify-content-between">
                        <span><span class="num text-muted-2">{{ $query->reference() }}</span> {{ $query->subject }} <span class="text-muted-2" style="font-size:.76rem;">({{ $query->typeLabel() }})</span></span>
                        <span class="badge-soft badge-{{ ['open' => 'amber', 'answered' => 'blue', 'closed' => 'grey'][$query->status] }}">{{ $query->status === 'answered' ? 'Replied' : $query->statusLabel() }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif
@endsection
