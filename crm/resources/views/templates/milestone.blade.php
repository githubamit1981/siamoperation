@extends('layouts.app')

@section('title', $template->exists ? 'Edit milestone chain' : 'New milestone chain')

@php
    $val = fn ($field, $default = null) => old($field, $template->{$field} ?? $default);
    $used = $usedItemIds ?? [];

    // On a failed save, show the rows exactly as they were typed.
    $rows = old('items') !== null
        ? collect(old('items'))->values()
        : $items->map(fn ($i) => $i->only(['id', 'code', 'name', 'captures_time', 'captures_reference', 'reference_label', 'is_mandatory', 'alert_after_hours', 'planned_offset_days', 'is_detention_start', 'is_detention_end']))->values();

    if ($rows->isEmpty()) {
        $rows = collect([['name' => '', 'is_mandatory' => true, 'captures_time' => true]]);
    }
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $template->exists ? 'Edit milestone chain' : 'New milestone chain' }}</h1>
            <p>The steps a vehicle passes through, in order. One step starts the detention clock and one ends it.</p>
        </div>
        <a href="{{ route('templates.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    @error('items')
        <div class="alert alert-danger" role="alert">{{ $message }}</div>
    @enderror

    <form method="POST" action="{{ $template->exists ? route('templates.milestones.update', $template) : route('templates.milestones.store') }}" novalidate>
        @csrf
        @if ($template->exists) @method('PUT') @endif

        <div class="form-section">
            <h6><i class="bi bi-flag"></i> Chain</h6>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="name">Name <span class="text-danger">*</span></label>
                    <input id="name" type="text" name="name" value="{{ $val('name') }}" class="form-control @error('name') is-invalid @enderror" required>
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="operation_type">Mode <span class="text-danger">*</span></label>
                    <select id="operation_type" name="operation_type" class="form-select">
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
                    <label class="form-label" for="description">Description</label>
                    <input id="description" type="text" name="description" value="{{ $val('description') }}" class="form-control">
                </div>
                <div class="col-12 d-flex gap-4 flex-wrap">
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="is_default" name="is_default" value="1" @checked($val('is_default'))><label class="form-check-label" for="is_default">Default for this mode and direction</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked($val('is_active', true))><label class="form-check-label" for="is_active">Active</label></div>
                </div>
            </div>
        </div>

        <div class="form-section">
            <h6><i class="bi bi-list-ol"></i> Steps</h6>
            <div class="table-wrap">
                <table class="table align-middle" id="items-table">
                    <thead>
                        <tr>
                            <th style="width: 2.5rem;">#</th>
                            <th>Step name</th>
                            <th style="width: 7rem;">Alert after (h)</th>
                            <th style="width: 7rem;">Planned day</th>
                            <th class="text-center">Time</th>
                            <th class="text-center">Reference</th>
                            <th class="text-center">Required</th>
                            <th class="text-center">Starts clock</th>
                            <th class="text-center">Ends clock</th>
                            <th style="width: 5.5rem;"></th>
                        </tr>
                    </thead>
                    <tbody data-rows>
                        @foreach ($rows as $i => $row)
                            @php $locked = ! empty($row['id']) && in_array($row['id'], $used); @endphp
                            <tr data-row>
                                <td class="num text-muted-2" data-seq>{{ $i + 1 }}</td>
                                <td style="min-width: 18rem;">
                                    <input type="hidden" name="items[{{ $i }}][id]" value="{{ $row['id'] ?? '' }}">
                                    <input type="hidden" name="items[{{ $i }}][code]" value="{{ $row['code'] ?? '' }}">
                                    <input type="text" name="items[{{ $i }}][name]" value="{{ $row['name'] ?? '' }}" class="form-control form-control-sm" aria-label="Step name" placeholder="e.g. Kalitala entry">
                                    <input type="text" name="items[{{ $i }}][reference_label]" value="{{ $row['reference_label'] ?? '' }}" class="form-control form-control-sm mt-1" aria-label="Reference label" placeholder="Reference label (optional), e.g. Entry serial no.">
                                    @if ($locked) <div class="text-muted-2 mt-1" style="font-size: .72rem;">Reached by vehicles: can be edited, not removed.</div> @endif
                                </td>
                                <td><input type="number" min="0" name="items[{{ $i }}][alert_after_hours]" value="{{ $row['alert_after_hours'] ?? '' }}" class="form-control form-control-sm" aria-label="Alert after hours"></td>
                                <td><input type="number" min="0" name="items[{{ $i }}][planned_offset_days]" value="{{ $row['planned_offset_days'] ?? '' }}" class="form-control form-control-sm" aria-label="Planned day"></td>
                                @foreach (['captures_time', 'captures_reference', 'is_mandatory'] as $flag)
                                    <td class="text-center"><input class="form-check-input" type="checkbox" name="items[{{ $i }}][{{ $flag }}]" value="1" @checked(! empty($row[$flag])) aria-label="{{ $flag }}"></td>
                                @endforeach
                                @foreach (['is_detention_start', 'is_detention_end'] as $flag)
                                    <td class="text-center"><input class="form-check-input" type="checkbox" name="items[{{ $i }}][{{ $flag }}]" value="1" data-exclusive="{{ $flag }}" @checked(! empty($row[$flag])) aria-label="{{ $flag }}"></td>
                                @endforeach
                                <td class="text-end text-nowrap">
                                    <button type="button" class="icon-btn" data-move="-1" aria-label="Move up"><i class="bi bi-arrow-up"></i></button>
                                    <button type="button" class="icon-btn" data-move="1" aria-label="Move down"><i class="bi bi-arrow-down"></i></button>
                                    <button type="button" class="icon-btn text-danger" data-remove aria-label="Remove step" @disabled($locked)><i class="bi bi-x-lg"></i></button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" id="add-row"><i class="bi bi-plus-lg me-1"></i> Add a step</button>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> {{ $template->exists ? 'Save chain' : 'Create chain' }}</button>
            @if ($template->exists)
                @can('trade_lanes.delete')
                    <button type="submit" form="delete-form" class="btn btn-outline-danger ms-auto"><i class="bi bi-trash me-1"></i> Delete</button>
                @endcan
            @endif
        </div>
    </form>

    @if ($template->exists)
        <form id="delete-form" method="POST" data-confirm="Delete this milestone chain?" action="{{ route('templates.milestones.destroy', $template) }}">@csrf @method('DELETE')</form>
    @endif
@endsection

@push('scripts')
    @include('templates.partials.row-editor')
@endpush
