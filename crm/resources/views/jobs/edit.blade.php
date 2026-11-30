@extends('layouts.app')

@section('title', 'Edit ' . $job->job_no)

@section('content')
    <div class="page-head">
        <div>
            <h1>Edit {{ $job->job_no }}</h1>
            <p>Booked @shortdate($job->job_date) for {{ $job->customer?->name }}.</p>
        </div>
        <a href="{{ route('jobs.show', $job) }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to job
        </a>
    </div>

    <form method="POST" action="{{ route('jobs.update', $job) }}" novalidate>
        @csrf
        @method('PUT')
        @include('jobs._form')

        <div class="d-flex gap-2 justify-content-end mt-3 no-print">
            <a href="{{ route('jobs.show', $job) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> Save changes
            </button>
        </div>
    </form>
@endsection
