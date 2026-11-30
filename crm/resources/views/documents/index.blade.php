@extends('layouts.app')

@section('title', 'Documents — ' . $job->job_no)

@section('content')
    <div class="page-head">
        <div>
            <h1>Documents</h1>
            <p>Job {{ $job->job_no }} for {{ $job->customer?->name }}.</p>
        </div>
        <a href="{{ route('jobs.show', $job) }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to job
        </a>
    </div>

    @if (! empty($certificates))
        @php $outstanding = collect($certificates)->where('received', false); @endphp
        <div class="alert alert-{{ $outstanding->isEmpty() ? 'success' : 'danger' }} d-flex gap-2 align-items-start" role="alert">
            <i class="bi bi-{{ $outstanding->isEmpty() ? 'patch-check' : 'exclamation-octagon' }} mt-1"></i>
            <div>
                <strong>{{ $outstanding->isEmpty() ? 'Destination-country certificates are in hand.' : 'Customs filing is blocked until these certificates are in hand:' }}</strong>
                <div class="mt-1">
                    @foreach ($certificates as $cert)
                        <span class="badge-soft badge-{{ $cert['received'] ? 'green' : 'red' }} me-1"><i class="bi bi-{{ $cert['received'] ? 'check' : 'x' }}"></i> {{ $cert['name'] }}</span>
                    @endforeach
                </div>
                @if ($outstanding->isNotEmpty())
                    <div class="mt-1" style="font-size: .85rem;">Mark each received below, or upload the file, and the block lifts.</div>
                @endif
            </div>
        </div>
    @endif

    @if ($countryRules)
        <div class="alert alert-info d-flex gap-2 align-items-start" role="note">
            <i class="bi bi-globe2 mt-1"></i>
            <div>
                <strong>{{ $destination->name }} requires:</strong>
                {{ collect([
                    $countryRules->requires_certificate_of_origin ? 'certificate of origin' : null,
                    $countryRules->requires_fumigation ? 'fumigation' : null,
                    $countryRules->requires_phyto ? 'phytosanitary certificate' : null,
                    $countryRules->requires_preshipment_inspection ? 'pre-shipment inspection' : null,
                    $countryRules->requires_import_licence ? 'an import licence' : null,
                ])->filter()->implode(', ') ?: 'no special certificates' }}.
                @if ($countryRules->packaging_rules) <span class="d-block mt-1">Packaging: {{ $countryRules->packaging_rules }}</span> @endif
                @if ($countryRules->notes) <span class="d-block mt-1 text-muted-2">{{ $countryRules->notes }}</span> @endif
            </div>
        </div>
    @endif

    {{-- Checklist for this lane, and documents the system can produce --}}
    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <div class="card h-100" id="checklist">
                <div class="card-header">
                    <h2>Document checklist</h2>
                    @if ($checklist['template'])
                        <span class="badge-soft badge-{{ $checklist['percent'] === 100 ? 'green' : 'amber' }}">{{ $checklist['percent'] }}% complete</span>
                    @endif
                </div>
                @if ($checklist['template'])
                    <div class="card-body">
                        <div class="text-muted-2 mb-2" style="font-size: .8rem;">{{ $checklist['template']->name }} &middot; {{ $checklist['done'] }} of {{ $checklist['total'] }} required documents in hand</div>
                        <div class="progress progress-slim mb-3"><div class="progress-bar" style="width: {{ $checklist['percent'] }}%; background: {{ $checklist['percent'] === 100 ? '#1f9d63' : 'var(--siam-red)' }};"></div></div>
                        <div class="row g-1">
                            @foreach ($checklist['items'] as $item)
                                <div class="col-md-6 d-flex align-items-center gap-2 py-1">
                                    @if ($item['done'])
                                        <i class="bi bi-check-circle-fill text-success"></i>
                                    @else
                                        <i class="bi bi-circle {{ $item['mandatory'] ? 'text-danger' : 'text-muted-2' }}"></i>
                                    @endif
                                    <span style="font-size: .87rem;">{{ $item['type']->name }}</span>
                                    @if (! $item['mandatory']) <span class="badge-soft badge-grey">Optional</span> @endif
                                    @if ($item['blocks_billing']) <span class="badge-soft badge-blue" title="Must be in hand before billing">Billing</span> @endif
                                    @if ($item['state'] === 'uploaded') <span class="text-muted-2" style="font-size: .72rem;">file only</span> @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @else
                    <div class="card-body text-muted-2">No checklist applies to this job's lane, mode and direction. Add one under Templates.</div>
                @endif
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header"><h2>Generate</h2></div>
                <div class="card-body d-grid gap-2">
                    @foreach (\App\Http\Controllers\GeneratedDocumentController::KINDS as $key => $meta)
                        <div class="btn-group">
                            <a href="{{ route('documents.generate', [$job, $key]) }}" target="_blank" class="btn btn-outline-secondary text-start">
                                <i class="bi bi-{{ $meta['icon'] }} me-1"></i> {{ $meta['title'] }}
                            </a>
                            <a data-download href="{{ route('documents.generate.pdf', [$job, $key]) }}" class="btn btn-outline-secondary" aria-label="Download {{ $meta['title'] }} as PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                        </div>
                    @endforeach
                    <a href="{{ route('jobs.cover-sheet', $job) }}" target="_blank" class="btn btn-outline-secondary text-start"><i class="bi bi-folder2-open me-1"></i> Job cover sheet</a>
                    <div class="text-muted-2" style="font-size: .78rem;">Printed from the job and vehicle records. Anything not yet entered shows as blank.</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Documents asked of the customer: they show on the customer's portal until sent. --}}
    @if ($job->customer_id && auth()->user()->can('customer_portal.view'))
        <div class="card mb-3" id="ask-customer">
            <div class="card-header">
                <h2><i class="bi bi-person-up me-1"></i> Asked from the customer</h2>
                <span class="text-muted-2" style="font-size:.76rem;">{{ $customerHasLogin ? 'Shows on ' . $job->customer?->name . '\'s portal dashboard until they send it' : $job->customer?->name . ' has no portal login yet' }}</span>
            </div>
            <div class="row g-0">
                <div class="col-lg-7 border-end">
                    <div class="table-wrap">
                        <table class="table mb-0">
                            <thead><tr><th>Document</th><th>Due</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                                @forelse ($customerRequests as $asked)
                                    <tr>
                                        <td>{{ $asked->title }}@if ($asked->note)<div class="text-muted-2" style="font-size:.74rem;">{{ $asked->note }}</div>@endif
                                            <div class="text-muted-2" style="font-size:.72rem;">{{ $asked->requester?->name }}, {{ $asked->created_at->format('d M Y') }}</div></td>
                                        <td class="num {{ $asked->isOverdue() ? 'text-danger fw-650' : '' }}">{{ $asked->due_on?->format('d M Y') ?? '—' }}</td>
                                        <td><span class="badge-soft badge-{{ ['open' => 'amber', 'received' => 'green', 'cancelled' => 'grey'][$asked->status] }}">{{ \App\Models\CustomerDocumentRequest::STATUSES[$asked->status] }}</span>
                                            @if ($asked->upload)<div style="font-size:.74rem;"><a href="{{ route('customer-portal.uploads', ['status' => 'all']) }}">{{ $asked->upload->original_name }}</a> ({{ strtolower($asked->upload->statusLabel()) }})</div>@endif</td>
                                        <td class="text-end">
                                            @if ($asked->status === 'open')
                                                @can('customer_portal.edit')
                                                    <form method="POST" action="{{ route('customer-portal.document-requests.cancel', $asked) }}" data-confirm="Stop asking the customer for this?">@csrf<button class="btn btn-sm btn-link text-danger p-0">Cancel</button></form>
                                                @endcan
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center text-muted-2 py-4">Nothing asked of the customer yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="col-lg-5">
                    @can('customer_portal.edit')
                        <form method="POST" action="{{ route('customer-portal.document-requests.store', $job) }}" class="card-body">
                            @csrf
                            <div class="mb-2">
                                <label class="form-label" for="ask-type">Document <span class="text-danger">*</span></label>
                                <select id="ask-type" name="document_type_id" class="form-select form-select-sm" required>
                                    <option value="">Other (type a title below)</option>
                                    @foreach ($documentTypes as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach
                                </select>
                            </div>
                            <div class="mb-2"><input name="title" class="form-control form-control-sm" maxlength="191" placeholder="Title (optional when a document is chosen)"></div>
                            <div class="row g-2 mb-2">
                                <div class="col-5"><input type="date" name="due_on" min="{{ now()->toDateString() }}" class="form-control form-control-sm" aria-label="Needed by"></div>
                                <div class="col-7"><input name="note" class="form-control form-control-sm" maxlength="500" placeholder="Note to the customer (optional)"></div>
                            </div>
                            @error('document_type_id')<div class="text-danger mb-2" style="font-size:.8rem;">Choose a document or type a title.</div>@enderror
                            <button class="btn btn-sm btn-primary"><i class="bi bi-send me-1"></i> Ask the customer</button>
                        </form>
                    @endcan
                </div>
            </div>
        </div>
    @endif

    {{-- The SOP Part 3 gate --}}
    <div class="card mb-3">
        <div class="card-header">
            <h2>Required before billing</h2>
            <span class="badge-soft badge-{{ $gate['passed'] ? 'green' : 'red' }}">
                {{ count($gate['received']) }} of {{ count($gate['received']) + count($gate['missing']) }} received
            </span>
        </div>
        <div class="card-body">
            @php
                $total = count($gate['received']) + count($gate['missing']);
                $pct = $total > 0 ? (int) round(count($gate['received']) / $total * 100) : 0;
            @endphp
            <div class="progress progress-slim mb-3">
                <div class="progress-bar" style="width: {{ $pct }}%; background: {{ $gate['passed'] ? '#1f9d63' : 'var(--siam-red)' }};"></div>
            </div>

            <div class="row g-2">
                @foreach ($gate['received'] as $type)
                    <div class="col-md-6 d-flex align-items-center gap-2 py-1">
                        <i class="bi bi-check-circle-fill text-success"></i>
                        <span style="font-size: .87rem;">{{ $type->name }}</span>
                    </div>
                @endforeach
                @foreach ($gate['missing'] as $type)
                    <div class="col-md-6 d-flex align-items-center gap-2 py-1">
                        <i class="bi bi-circle text-danger"></i>
                        <span style="font-size: .87rem;">{{ $type->name }}</span>
                        @can('documents.edit')
                            <form method="POST" action="{{ route('documents.received', [$job, $type]) }}" class="ms-auto">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Received</button>
                            </form>
                        @endcan
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Stored files, separate from the received/sent register above. --}}
    <div class="card mb-3">
        <div class="card-header">
            <h2>Stored files</h2>
            @if ($job->documents->isNotEmpty())
                @can('documents.export')
                    <a data-download data-share href="{{ route('documents.download-all', $job) }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-file-zip me-1"></i> Download all as ZIP
                    </a>
                @endcan
            @endif
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>File</th>
                        <th class="d-none d-md-table-cell">Type</th>
                        <th class="d-none d-lg-table-cell">Uploaded</th>
                        <th>Expires</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($job->documents as $document)
                        <tr>
                            <td>
                                <span class="fw-650">{{ $document->title }}</span>
                                <div class="text-muted-2" style="font-size: .74rem;">
                                    {{ $document->original_name }} &middot; {{ $document->humanSize() }}
                                    @if ($document->version > 1) &middot; v{{ $document->version }} @endif
                                </div>
                            </td>
                            <td class="d-none d-md-table-cell text-muted-2" style="font-size: .82rem;">
                                {{ $document->documentType?->name ?? '—' }}
                            </td>
                            <td class="d-none d-lg-table-cell text-muted-2" style="font-size: .8rem;">
                                @shortdate($document->created_at)
                            </td>
                            <td>
                                @if (! $document->expires_on)
                                    <span class="text-muted-2">—</span>
                                @elseif ($document->isExpired())
                                    <span class="badge-soft badge-red">Expired</span>
                                @elseif ($document->isExpiringSoon())
                                    <span class="badge-soft badge-amber">@shortdate($document->expires_on)</span>
                                @else
                                    <span class="num">@shortdate($document->expires_on)</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-flex gap-1 justify-content-end">
                                    <a data-download href="{{ route('documents.download', $document) }}" class="icon-btn" aria-label="Download">
                                        <i class="bi bi-download"></i>
                                    </a>
                                    @can('documents.delete')
                                        <form method="POST" action="{{ route('documents.file.destroy', $document) }}"
                                              data-confirm="Delete this file? The audit entry is kept.">
                                            @csrf @method('DELETE')
                                            <button class="icon-btn text-danger" type="submit" aria-label="Delete">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty-state py-4">
                                    <i class="bi bi-cloud-arrow-up"></i>
                                    <p>No files uploaded for this job yet.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @can('documents.create')
            <div class="card-body pt-3">
                <form method="POST" action="{{ route('documents.upload', $job) }}"
                      enctype="multipart/form-data" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-3">
                        <label class="form-label" for="up-type">Document type <span class="text-danger">*</span></label>
                        <select id="up-type" name="document_type_id" class="form-select form-select-sm" required>
                            <option value="">Select</option>
                            @foreach ($documentTypes as $type)
                                <option value="{{ $type->id }}">{{ $type->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="up-title">Title</label>
                        <input id="up-title" type="text" name="title" class="form-control form-control-sm"
                               placeholder="Defaults to the type name">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="up-file">File <span class="text-danger">*</span></label>
                        <input id="up-file" type="file" name="file" class="form-control form-control-sm" required
                               accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx">
                        <div class="form-text" style="font-size: .74rem;">Up to 200 KB.</div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="up-expiry">Expires on</label>
                        <input id="up-expiry" type="date" name="expires_on" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-1 d-grid">
                        <button type="submit" class="btn btn-sm btn-primary">
                            <i class="bi bi-upload"></i>
                        </button>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_customer_visible" value="1" id="up-share">
                            <label class="form-check-label" for="up-share">Share with the customer in their portal</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_original_received" value="1" id="up-orig">
                            <label class="form-check-label" for="up-orig" style="font-size: .82rem;">
                                This is the original, received in hand (counts towards the billing gate)
                            </label>
                        </div>
                    </div>
                </form>
            </div>
        @endcan
    </div>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header"><h2>Document register</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Document</th>
                                <th class="d-none d-md-table-cell">Vehicle</th>
                                <th>State</th>
                                <th class="d-none d-lg-table-cell">Received</th>
                                <th class="d-none d-lg-table-cell">Sent</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($job->documentSubmissions as $submission)
                                <tr>
                                    <td class="fw-650">{{ $submission->documentType?->name ?? '—' }}</td>
                                    <td class="d-none d-md-table-cell num" style="font-size: .8rem;">
                                        {{ $submission->jobVehicle?->vehicle_no ?? 'Whole job' }}
                                    </td>
                                    <td>
                                        <span class="badge-soft badge-{{ match ($submission->state) {
                                            'received' => 'green', 'sent' => 'blue', 'acknowledged' => 'purple', default => 'grey',
                                        } }}">{{ ucfirst($submission->state) }}</span>
                                    </td>
                                    <td class="d-none d-lg-table-cell num" style="font-size: .8rem;">
                                        @shortdate($submission->received_on)
                                    </td>
                                    <td class="d-none d-lg-table-cell num" style="font-size: .8rem;">
                                        @shortdate($submission->sent_on)
                                        @if ($submission->sent_mode)
                                            <div class="text-muted-2" style="font-size: .72rem;">{{ $submission->sent_mode }}</div>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @can('documents.delete')
                                            <form method="POST" action="{{ route('documents.destroy', $submission) }}"
                                                  data-confirm="Remove this entry?">
                                                @csrf @method('DELETE')
                                                <button class="icon-btn text-danger" type="submit" aria-label="Remove">
                                                    <i class="bi bi-x-lg"></i>
                                                </button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6">
                                        <div class="empty-state">
                                            <i class="bi bi-file-earmark"></i>
                                            <p>Nothing recorded yet.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            @can('documents.create')
                <div class="card">
                    <div class="card-header"><h2>Record a document</h2></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('documents.store', $job) }}" class="row g-3">
                            @csrf
                            <div class="col-12">
                                <label class="form-label" for="document_type_id">Document <span class="text-danger">*</span></label>
                                <select id="document_type_id" name="document_type_id" class="form-select" required>
                                    <option value="">Select</option>
                                    @foreach ($documentTypes->groupBy('category') as $category => $types)
                                        <optgroup label="{{ $category ?: 'Other' }}">
                                            @foreach ($types as $type)
                                                <option value="{{ $type->id }}">
                                                    {{ $type->name }}{{ $type->required_for_billing ? ' *' : '' }}
                                                </option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                                <div class="form-text" style="font-size: .74rem;">* required before billing</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="job_vehicle_id">Vehicle</label>
                                <select id="job_vehicle_id" name="job_vehicle_id" class="form-select">
                                    <option value="">Whole job</option>
                                    @foreach ($job->vehicles as $vehicle)
                                        <option value="{{ $vehicle->id }}">{{ $vehicle->vehicle_no }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="state">State <span class="text-danger">*</span></label>
                                <select id="state" name="state" class="form-select" required>
                                    @foreach (['pending' => 'Pending', 'received' => 'Original received', 'sent' => 'Sent on', 'acknowledged' => 'Acknowledged'] as $value => $label)
                                        <option value="{{ $value }}" @selected($value === 'received')>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="received_on">Received on</label>
                                <input id="received_on" type="date" name="received_on" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="sent_on">Sent on</label>
                                <input id="sent_on" type="date" name="sent_on" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="sent_mode">Sent by</label>
                                <select id="sent_mode" name="sent_mode" class="form-select">
                                    <option value="">—</option>
                                    @foreach (['EMAIL', 'COURIER', 'HAND', 'POST'] as $mode)
                                        <option value="{{ $mode }}">{{ $mode }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="ho_received_on">HO received on</label>
                                <input id="ho_received_on" type="date" name="ho_received_on" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="reference_no">Reference no</label>
                                <input id="reference_no" type="text" name="reference_no" class="form-control">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-check-lg me-1"></i> Record
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            @endcan
        </div>
    </div>
@endsection
