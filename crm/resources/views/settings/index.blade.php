@extends('layouts.app')

@section('title', 'Settings')

@section('content')
    <div class="page-head">
        <div>
            <h1>Settings</h1>
            <p>System-wide switches. Every change is recorded in the audit log.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('settings.update') }}" novalidate>
        @csrf
        @method('PUT')

        @foreach ($definitions as $group => $items)
            <div class="form-section">
                <h6><i class="bi bi-{{ ['Jobs' => 'briefcase', 'Compliance' => 'shield-check', 'Security' => 'shield-lock', 'Accounts export' => 'journal-arrow-up', 'Credit control' => 'cash-coin', 'Email' => 'envelope', 'Customer portal' => 'people'][$group] ?? 'sliders' }}"></i> {{ $group }}</h6>

                @foreach ($items as $key => $meta)
                    @php $field = str_replace('.', '_', $key); @endphp
                    <div class="row g-3 align-items-center py-2 {{ ! $loop->first ? 'border-top' : '' }}">
                        <div class="col-md-8">
                            <label class="fw-650" for="{{ $field }}">{{ $meta['label'] }}@if ($meta['type'] === 'int') <span class="text-danger">*</span>@endif</label>
                            <div class="text-muted-2" style="font-size: .82rem;">{{ $meta['help'] }}</div>
                        </div>
                        <div class="col-md-4">
                            @if ($meta['type'] === 'bool')
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="{{ $field }}" name="{{ $field }}" value="1"
                                           @checked(old($field, $values[$key])) @cannot('settings.edit') disabled @endcannot>
                                    <label class="form-check-label" for="{{ $field }}">On</label>
                                </div>
                            @elseif ($meta['type'] === 'month')
                                <input id="{{ $field }}" type="month" name="{{ $field }}" value="{{ old($field, $values[$key]) }}"
                                       class="form-control @error($field) is-invalid @enderror" @cannot('settings.edit') disabled @endcannot>
                                @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                            @elseif ($meta['type'] === 'list')
                                <textarea id="{{ $field }}" name="{{ $field }}" rows="8" maxlength="{{ $meta['max'] }}"
                                          class="form-control @error($field) is-invalid @enderror" @cannot('settings.edit') disabled @endcannot>{{ old($field, $values[$key]) }}</textarea>
                                <div class="form-text">One per line.</div>
                                @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                            @elseif ($meta['type'] === 'emails')
                                <input id="{{ $field }}" type="text" name="{{ $field }}" value="{{ old($field, $values[$key]) }}" maxlength="{{ $meta['max'] }}"
                                       placeholder="owner@example.com, accounts@example.com" inputmode="email"
                                       class="form-control @error($field) is-invalid @enderror" @cannot('settings.edit') disabled @endcannot>
                                <div class="form-text">Separate addresses with commas.</div>
                                @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                            @elseif ($meta['type'] === 'text')
                                <input id="{{ $field }}" type="text" name="{{ $field }}" value="{{ old($field, $values[$key]) }}" maxlength="{{ $meta['max'] }}"
                                       class="form-control @error($field) is-invalid @enderror" @cannot('settings.edit') disabled @endcannot>
                                @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                            @else
                                <input id="{{ $field }}" type="number" name="{{ $field }}" value="{{ old($field, $values[$key]) }}"
                                       min="{{ $meta['min'] }}" max="{{ $meta['max'] }}"
                                       class="form-control @error($field) is-invalid @enderror" @cannot('settings.edit') disabled @endcannot>
                                @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach

        @can('settings.edit')
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Save settings</button>
        @endcan
    </form>
@endsection
