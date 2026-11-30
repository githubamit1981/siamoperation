@extends('layouts.app')

@section('title', $template->exists ? 'Edit checklist' : 'New checklist')

@php
    $val = fn ($field, $default = null) => old($field, $template->{$field} ?? $default);

    $rows = old('items') !== null
        ? collect(old('items'))->values()
        : $items->map(fn ($i) => ['document_type_id' => $i->document_type_id, 'is_mandatory' => $i->is_mandatory, 'blocks_billing' => $i->blocks_billing])->values();

    if ($rows->isEmpty()) {
        $rows = collect([['document_type_id' => '', 'is_mandatory' => true]]);
    }
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $template->exists ? 'Edit checklist' : 'New checklist' }}</h1>
            <p>The documents a job of this kind must collect. A document that blocks billing has to be received before an invoice can be issued.</p>
        </div>
        <a href="{{ route('templates.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    @error('items')
        <div class="alert alert-danger" role="alert">{{ $message }}</div>
    @enderror

    <form method="POST" action="{{ $template->exists ? route('templates.checklists.update', $template) : route('templates.checklists.store') }}" novalidate>
        @csrf
        @if ($template->exists) @method('PUT') @endif

        <div class="form-section">
            <h6><i class="bi bi-ui-checks"></i> Checklist</h6>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="name">Name <span class="text-danger">*</span></label>
                    <input id="name" type="text" name="name" value="{{ $val('name') }}" class="form-control @error('name') is-invalid @enderror" required>
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="operation_type">Mode</label>
                    <select id="operation_type" name="operation_type" class="form-select">
                        <option value="">Any mode</option>
                        @foreach ($modes as $value => $label)
                            <option value="{{ $value }}" @selected($val('operation_type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="shipment_type">Direction <span class="text-danger">*</span></label>
                    <select id="shipment_type" name="shipment_type" class="form-select">
                        @foreach (['export' => 'Export', 'import' => 'Import', 'both' => 'Export and import', 'domestic' => 'Domestic'] as $value => $label)
                            <option value="{{ $value }}" @selected($val('shipment_type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked($val('is_active', true))><label class="form-check-label" for="is_active">Active</label></div>
                </div>
            </div>
        </div>

        <div class="form-section">
            <h6><i class="bi bi-files"></i> Documents</h6>
            <div class="table-wrap">
                <table class="table align-middle">
                    <thead><tr><th style="width: 2.5rem;">#</th><th>Document</th><th class="text-center">Required</th><th class="text-center">Blocks billing</th><th style="width: 5.5rem;"></th></tr></thead>
                    <tbody data-rows>
                        @foreach ($rows as $i => $row)
                            <tr data-row>
                                <td class="num text-muted-2" data-seq>{{ $i + 1 }}</td>
                                <td>
                                    <select name="items[{{ $i }}][document_type_id]" class="form-select form-select-sm" aria-label="Document">
                                        <option value="">Select a document</option>
                                        @foreach ($documentTypes as $type)
                                            <option value="{{ $type->id }}" @selected((int) ($row['document_type_id'] ?? 0) === $type->id)>{{ $type->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="text-center"><input class="form-check-input" type="checkbox" name="items[{{ $i }}][is_mandatory]" value="1" @checked(! empty($row['is_mandatory'])) aria-label="Required"></td>
                                <td class="text-center"><input class="form-check-input" type="checkbox" name="items[{{ $i }}][blocks_billing]" value="1" @checked(! empty($row['blocks_billing'])) aria-label="Blocks billing"></td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="icon-btn" data-move="-1" aria-label="Move up"><i class="bi bi-arrow-up"></i></button>
                                    <button type="button" class="icon-btn" data-move="1" aria-label="Move down"><i class="bi bi-arrow-down"></i></button>
                                    <button type="button" class="icon-btn text-danger" data-remove aria-label="Remove document"><i class="bi bi-x-lg"></i></button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" id="add-row"><i class="bi bi-plus-lg me-1"></i> Add a document</button>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> {{ $template->exists ? 'Save checklist' : 'Create checklist' }}</button>
            @if ($template->exists)
                @can('trade_lanes.delete')
                    <button type="submit" form="delete-form" class="btn btn-outline-danger ms-auto"><i class="bi bi-trash me-1"></i> Delete</button>
                @endcan
            @endif
        </div>
    </form>

    @if ($template->exists)
        <form id="delete-form" method="POST" data-confirm="Delete this checklist?" action="{{ route('templates.checklists.destroy', $template) }}">@csrf @method('DELETE')</form>
    @endif
@endsection

@push('scripts')
    @include('templates.partials.row-editor')
@endpush
