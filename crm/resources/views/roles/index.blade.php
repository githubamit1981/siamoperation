@extends('layouts.app')

@section('title', 'Roles & permissions')

@section('content')
    <div class="page-head">
        <div>
            <h1>Roles &amp; permissions</h1>
            <p>Each role grants a set of module &times; action rights. Individual users can be given overrides on top.</p>
        </div>
        @can('roles.create')
            <a href="{{ route('roles.create') }}" class="btn btn-accent">
                <i class="bi bi-plus-lg me-1"></i> New role
            </a>
        @endcan
    </div>

    <div class="row g-3">
        @foreach ($roles as $role)
            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header">
                        <div>
                            <h2>{{ $role->name }}</h2>
                            @if ($role->is_system)
                                <span class="badge-soft badge-grey mt-1">Baseline role</span>
                            @endif
                        </div>
                        <span class="badge-soft badge-{{ $role->is_active ? 'green' : 'grey' }}">
                            {{ $role->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>
                    <div class="card-body">
                        <p class="text-muted-2" style="font-size: .84rem;">{{ $role->description }}</p>
                        <div class="d-flex gap-3">
                            <div>
                                <div class="stat-label">Users</div>
                                <div class="num fw-650">{{ $role->users_count }}</div>
                            </div>
                            <div>
                                <div class="stat-label">Permissions</div>
                                <div class="num fw-650">{{ $role->permissions_count }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="card-body pt-0 d-flex gap-2">
                        @can('roles.edit')
                            <a href="{{ route('roles.edit', $role) }}" class="btn btn-sm btn-outline-secondary flex-fill">
                                <i class="bi bi-pencil me-1"></i> Edit rights
                            </a>
                        @endcan
                        @can('roles.delete')
                            @unless ($role->is_system)
                                <form method="POST" action="{{ route('roles.destroy', $role) }}"
                                      data-confirm="Delete the role {{ $role->name }}?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            @endunless
                        @endcan
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
