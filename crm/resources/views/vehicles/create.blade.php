@extends('layouts.app')

@php $unit = \App\Support\UnitLabels::for($job->operation_type); @endphp
@section('title', 'Add ' . $unit['noun'])

@section('content')
    <div class="page-head">
        <div>
            <h1>Add {{ $unit['noun'] }} to {{ $job->job_no }}</h1>
            <p>The milestone chain for this job's lane is applied as soon as the {{ $unit['noun'] }} is saved.</p>
        </div>
        <a href="{{ route('jobs.show', $job) }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to job
        </a>
    </div>

    <form method="POST" action="{{ route('vehicles.store', $job) }}" novalidate>
        @csrf
        @include('vehicles._form')

        <div class="d-flex gap-2 justify-content-end mt-3">
            <a href="{{ route('jobs.show', $job) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> Add {{ $unit['noun'] }}
            </button>
        </div>
    </form>
@endsection

{{-- The "+" add dialogs, outside the page form. --}}
@push('scripts')
    @include('jobs._quick-add', ['quickOnly' => ['vehicle-type', 'transporter', 'location']])
@endpush
