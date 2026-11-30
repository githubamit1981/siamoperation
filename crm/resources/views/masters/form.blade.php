@extends('layouts.app')

@section('title', ($record->exists ? 'Edit ' : 'New ') . $config['singular'])

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $record->exists ? 'Edit' : 'New' }} {{ strtolower($config['singular']) }}</h1>
            <p>{{ $config['label'] }}</p>
        </div>
        <a href="{{ route('masters.list', $master) }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    @if ($master === 'notification-templates' && $record->exists)
        <div class="alert alert-info">
            <div><strong>{{ $record->name }}</strong> &mdash; for {{ strtolower($record->audienceLabel()) }}. <em>{{ $record->trigger }}</em></div>
            <div class="mt-1">Placeholders you can use: <code>{{ $record->placeholders }}</code>. They are filled in from the record when the email is sent. Put a table placeholder on a line of its own.</div>
        </div>
    @endif

    @if (! empty($config['approvable']))
        @if ($record->exists && ! $record->isApproved())
            <div class="alert alert-{{ $record->isRejected() ? 'danger' : 'warning' }} d-flex justify-content-between align-items-start flex-wrap gap-3">
                <div>
                    <strong>{{ $record->isRejected() ? 'Rejected' : 'Waiting for approval' }}.</strong>
                    It cannot be picked on a job, quotation, invoice or LR until an admin approves it.
                    @if ($record->isRejected() && $record->rejection_reason)
                        <div class="mt-1">Reason: {{ $record->rejection_reason }}</div>
                    @endif
                </div>
                @can($config['permission'] . '.approve')
                    <div class="d-flex gap-2">
                        <form method="POST" action="{{ route('party-approval.approve', [$master, $record->id]) }}">
                            @csrf
                            <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-check-lg me-1"></i> Approve</button>
                        </form>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#reject-modal">
                            <i class="bi bi-x-lg me-1"></i> Reject
                        </button>
                    </div>
                @endcan
            </div>
        @elseif ($record->exists && $record->isApproved())
            <div class="alert alert-success py-2" style="font-size: .85rem;">
                <i class="bi bi-check-circle me-1"></i> Approved{{ $record->approvedBy ? ' by ' . $record->approvedBy->name : '' }}{{ $record->approved_at ? ' on ' . \App\Support\Format::dt($record->approved_at, 'd M Y') : '' }}.
            </div>
        @elseif (! $record->exists && ! auth()->user()->hasPermission($config['permission'] . '.approve'))
            <div class="alert alert-info py-2" style="font-size: .85rem;">
                <i class="bi bi-info-circle me-1"></i> This will wait for an admin to approve it before it can be used on a job, quotation, invoice or LR.
            </div>
        @endif

        @if ($record->exists && ! $record->isApproved())
            @can($config['permission'] . '.approve')
                <div class="modal fade" id="reject-modal" tabindex="-1" aria-labelledby="reject-title" aria-hidden="true">
                    <div class="modal-dialog">
                        <form class="modal-content" method="POST" action="{{ route('party-approval.reject', [$master, $record->id]) }}">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title" id="reject-title">Reject {{ strtolower($config['singular']) }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <label class="form-label" for="reject-reason">Reason <span class="text-danger">*</span></label>
                                <textarea id="reject-reason" name="reason" rows="3" class="form-control" required maxlength="1000"></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-danger">Reject</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endcan
        @endif
    @endif

    <form method="POST"
          action="{{ $record->exists ? route('masters.update', [$master, $record->id]) : route('masters.store', $master) }}"
          novalidate>
        @csrf
        @if ($record->exists) @method('PUT') @endif

        <div class="card">
            <div class="card-body">
                <div class="row g-3">
                    @foreach ($config['fields'] as $field => $meta)
                        @continue($field === 'is_active' && ! empty($config['approvable'])
                            && ! auth()->user()->hasPermission($config['permission'] . '.approve')
                            && ! ($record->exists && $record->isApproved()))
                        @php
                            $type = $meta['type'] ?? 'text';
                            // A geo-state field is a state's NAME on screen (typed or picked from a suggestion), even
                            // though the column behind it is a foreign key; show the linked state's name, not its id.
                            $value = $type === 'geo-state'
                                ? old($field, $record->state->name ?? null)
                                : old($field, $record->{$field} ?? null);
                            $required = (bool) preg_match('/(^|\|)required(\||$)/', $meta['rules']);
                            $width = match ($type) {
                                'textarea' => 'col-12',
                                'checkbox' => 'col-12 col-md-4',
                                default => 'col-12 col-md-4',
                            };
                        @endphp

                        <div class="{{ $width }}">
                            @if ($type === 'checkbox')
                                <div class="form-check mt-md-4 pt-md-2">
                                    <input class="form-check-input" type="checkbox" name="{{ $field }}" value="1"
                                           id="f-{{ $field }}" @checked($value)>
                                    <label class="form-check-label" for="f-{{ $field }}">{{ $meta['label'] }}</label>
                                </div>
                            @else
                                <label class="form-label" for="f-{{ $field }}">
                                    {{ $meta['label'] }}
                                    @if ($required) <span class="text-danger">*</span> @endif
                                </label>

                                @if ($type === 'textarea')
                                    <textarea id="f-{{ $field }}" name="{{ $field }}" rows="3"
                                              class="form-control @error($field) is-invalid @enderror">{{ $value }}</textarea>

                                @elseif ($type === 'select')
                                    <select id="f-{{ $field }}" name="{{ $field }}"
                                            class="form-select @error($field) is-invalid @enderror" @required($required)>
                                        <option value="">Select</option>
                                        @foreach ($options[$field] ?? [] as $id => $label)
                                            <option value="{{ $id }}" @selected((string) $value === (string) $id)
                                                    @if ($field === 'country_id') data-iso2="{{ ($countryIso ?? collect())[$id] ?? '' }}" @endif
                                            >{{ $label }}</option>
                                        @endforeach
                                    </select>

                                @elseif ($type === 'enum')
                                    <select id="f-{{ $field }}" name="{{ $field }}"
                                            class="form-select @error($field) is-invalid @enderror" @required($required)>
                                        {{-- An optional choice (e.g. MSME category) starts blank, so leaving it is a real "none". --}}
                                        @isset($meta['placeholder'])
                                            <option value="" @selected((string) $value === '')>{{ $meta['placeholder'] }}</option>
                                        @endisset
                                        @foreach ($meta['options'] as $optionValue => $label)
                                            <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $label }}</option>
                                        @endforeach
                                    </select>

                                @elseif ($type === 'auto-code')
                                    <input id="f-{{ $field }}" type="text" name="{{ $field }}" value="{{ $value }}" readonly
                                           placeholder="{{ $record->exists ? '' : 'Assigned automatically when saved' }}"
                                           class="form-control @error($field) is-invalid @enderror">
                                    <div class="form-text" style="font-size: .74rem;">
                                        {{ $record->exists ? "Set once, when the record was created; it doesn't change." : 'Next in its own series - you do not need to type one.' }}
                                    </div>

                                @elseif ($type === 'geo-state' || $type === 'geo-city')
                                    <input id="f-{{ $field }}" type="text" name="{{ $field }}" value="{{ $value }}"
                                           data-geo="{{ $type === 'geo-state' ? 'state' : 'city' }}"
                                           data-geo-country-field="f-{{ $meta['country_field'] ?? 'country_id' }}"
                                           @if ($type === 'geo-city') data-geo-state-field="f-{{ $meta['state_field'] ?? 'country_state_id' }}" @endif
                                           autocomplete="off"
                                           class="form-control @error($field) is-invalid @enderror" @required($required)>
                                    @if ($type === 'geo-state')
                                        <input type="hidden" name="{{ $field }}_geocode" data-geo-code-for="f-{{ $field }}"
                                               value="{{ old($field . '_geocode', $record->state->code ?? '') }}">
                                    @endif
                                    <div class="form-text" style="font-size: .74rem;">Click to choose from the list, or type it by hand — you can still edit it after picking.</div>

                                @else
                                    <input id="f-{{ $field }}" type="{{ $type }}" name="{{ $field }}"
                                           value="{{ $value instanceof \Illuminate\Support\Carbon ? $value->format('Y-m-d') : $value }}"
                                           @if (isset($meta['step'])) step="{{ $meta['step'] }}" @endif
                                           class="form-control @error($field) is-invalid @enderror" @required($required)>
                                @endif

                                @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 justify-content-end mt-3">
            <a href="{{ route('masters.list', $master) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> {{ $record->exists ? 'Save changes' : 'Create' }}
            </button>
        </div>
    </form>

    @push('scripts')
        @include('partials.geo-lookup')
    @endpush

    @if ($record->exists && ! empty($config['documents']))
        <div class="card mt-3">
            <div class="card-header"><h2>Documents</h2></div>
            <div class="card-body">
                @if (($partyDocuments ?? collect())->isEmpty())
                    <p class="text-muted-2 mb-3">No documents uploaded yet.</p>
                @else
                    <div class="table-wrap mb-3">
                        <table class="table">
                            <thead><tr><th>Type</th><th>Title</th><th>Size</th><th>Uploaded</th><th>Expires</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($partyDocuments as $document)
                                    <tr>
                                        <td>{{ $document->documentType->name ?? '—' }}</td>
                                        <td>{{ $document->title }}</td>
                                        <td class="text-muted-2" style="font-size: .8rem;">{{ number_format($document->size_bytes / 1048576, 2) }} MB</td>
                                        <td class="text-muted-2" style="font-size: .8rem;">
                                            {{ \App\Support\Format::dt($document->created_at, 'd M Y') }}
                                            @if ($document->uploader) &middot; {{ $document->uploader->name }} @endif
                                        </td>
                                        <td class="text-muted-2" style="font-size: .8rem;">
                                            @if ($document->expires_on)
                                                {{ \App\Support\Format::dt($document->expires_on, 'd M Y') }}
                                                @if ($document->expires_on->isPast()) <span class="badge-soft badge-red">Expired</span> @endif
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            @can($config['permission'] . '.view')
                                                <button type="button" class="icon-btn" aria-label="Preview" data-doc-preview
                                                        data-src="{{ route('party-documents.download', [$master, $record->id, $document->id]) }}?inline=1"
                                                        data-title="{{ $document->title }}"
                                                        data-is-image="{{ str_starts_with((string) $document->mime_type, 'image/') ? '1' : '0' }}">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                                <a data-download href="{{ route('party-documents.download', [$master, $record->id, $document->id]) }}" class="icon-btn" aria-label="Download"><i class="bi bi-download"></i></a>
                                            @endcan
                                            @can($config['permission'] . '.edit')
                                                <form method="POST" action="{{ route('party-documents.destroy', [$master, $record->id, $document->id]) }}" class="d-inline" onsubmit="return confirm('Remove this document?');">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="icon-btn text-danger" aria-label="Remove"><i class="bi bi-trash"></i></button>
                                                </form>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @can($config['permission'] . '.edit')
                    <form method="POST" action="{{ route('party-documents.store', [$master, $record->id]) }}" enctype="multipart/form-data" class="row g-3 pt-3 border-top">
                        @csrf
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="doc-type">Document type <span class="text-danger">*</span></label>
                            <select id="doc-type" name="document_type_id" class="form-select @error('document_type_id') is-invalid @enderror" required>
                                <option value="">Select</option>
                                @foreach ($partyDocumentTypes ?? [] as $id => $name)
                                    <option value="{{ $id }}" @selected(old('document_type_id') == $id)>{{ $name }}</option>
                                @endforeach
                            </select>
                            @error('document_type_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="doc-title">Title (optional)</label>
                            <input id="doc-title" type="text" name="title" value="{{ old('title') }}" maxlength="191" class="form-control @error('title') is-invalid @enderror">
                            @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="doc-expires">Expires on (optional)</label>
                            <input id="doc-expires" type="date" name="expires_on" value="{{ old('expires_on') }}" class="form-control @error('expires_on') is-invalid @enderror">
                            @error('expires_on') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label" for="doc-file">File <span class="text-danger">*</span></label>
                            <input id="doc-file" type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" class="form-control @error('file') is-invalid @enderror" required>
                            <div class="form-text">PDF or image (JPG, PNG), up to 200 KB.</div>
                            @error('file') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-12 col-md-4 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary"><i class="bi bi-upload me-1"></i> Upload</button>
                        </div>
                    </form>
                @endcan
            </div>
        </div>

        <div class="modal fade" id="doc-preview-modal" tabindex="-1" aria-labelledby="doc-preview-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-scrollable modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="doc-preview-title">Preview</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-0" style="height: 75vh;" data-doc-preview-body></div>
                </div>
            </div>
        </div>

        @push('scripts')
            <script>
                (() => {
                    const modal = document.getElementById('doc-preview-modal');
                    if (!modal) return;
                    const body = modal.querySelector('[data-doc-preview-body]');
                    const title = modal.querySelector('#doc-preview-title');

                    document.querySelectorAll('[data-doc-preview]').forEach((button) => {
                        button.addEventListener('click', () => {
                            const docTitle = button.dataset.title || 'Preview';
                            title.textContent = docTitle;

                            // Built as real elements, not an HTML string, so a document title cannot inject markup.
                            body.replaceChildren();
                            const frame = document.createElement(button.dataset.isImage === '1' ? 'img' : 'iframe');
                            frame.src = button.dataset.src;
                            frame[button.dataset.isImage === '1' ? 'alt' : 'title'] = docTitle;
                            frame.style.cssText = button.dataset.isImage === '1'
                                ? 'max-width: 100%; max-height: 100%; display: block; margin: auto; object-fit: contain;'
                                : 'width: 100%; height: 100%; border: 0;';
                            body.appendChild(frame);

                            new bootstrap.Modal(modal).show();
                        });
                    });

                    // The iframe/image is dropped once the modal closes, so a large PDF is not kept loaded in the background.
                    modal.addEventListener('hidden.bs.modal', () => { body.replaceChildren(); });
                })();
            </script>
        @endpush
    @endif
@endsection
