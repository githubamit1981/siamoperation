@extends('layouts.app')

@section('title', 'New job')

@section('content')
    <div class="page-head">
        <div>
            <h1>New job</h1>
            <p>The job number is generated on save from the entity and financial year series.</p>
        </div>
        <a href="{{ route('jobs.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    <form method="POST" action="{{ route('jobs.store') }}" novalidate>
        @csrf
        @include('jobs._form')

        <div class="d-flex gap-2 justify-content-end mt-3 no-print">
            <a href="{{ route('jobs.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> Create job
            </button>
        </div>
    </form>
@endsection
