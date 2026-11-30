@extends('layouts.app')

@section('title', $role->exists ? 'Edit ' . $role->name : 'New role')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $role->exists ? $role->name : 'New role' }}</h1>
            <p>Tick the actions this role may perform in each module.</p>
        </div>
        <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    @php
        $isAdminRole = $role->slug === \App\Models\Role::ADMIN;
        $userCount = $role->exists ? $role->users()->count() : 0;
    @endphp

    @if ($isAdminRole)
        <div class="alert alert-info">
            <i class="bi bi-shield-lock me-1"></i> <strong>Admin always has full access.</strong>
            Every box is ticked and cannot be cleared. To limit what someone can do, give them a different role.
        </div>
    @endif

    <form method="POST" action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}" novalidate
          id="role-form" data-users="{{ $userCount }}" data-was-active="{{ $role->is_active ? 1 : 0 }}">
        @csrf
        @if ($role->exists) @method('PUT') @endif

        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="name">Role name <span class="text-danger">*</span></label>
                        <input id="name" type="text" name="name" value="{{ old('name', $role->name) }}"
                               class="form-control @error('name') is-invalid @enderror"
                               required @disabled($role->is_system)>
                        @if ($role->is_system)
                            <input type="hidden" name="name" value="{{ $role->name }}">
                            <div class="form-text" style="font-size: .74rem;">Baseline roles keep their name.</div>
                        @endif
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="description">Description</label>
                        <input id="description" type="text" name="description"
                               value="{{ old('description', $role->description) }}" class="form-control">
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1"
                                   id="is_active" @checked(old('is_active', $role->is_active ?? true)) @disabled($role->is_system)>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-text" style="font-size: .74rem;">
                            @if ($role->is_system)
                                Baseline roles are always active.
                            @else
                                A role that is not active gives its users none of these permissions. They can still sign in.
                            @endif
                            @if ($role->exists)
                                {{ $userCount }} {{ \Illuminate\Support\Str::plural('user', $userCount) }} {{ $userCount === 1 ? 'has' : 'have' }} this role.
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @foreach ($moduleGroups as $group => $modules)
            <div class="card mb-3">
                <div class="card-header"><h2>{{ $group }}</h2></div>
                <div class="table-wrap">
                    <table class="table role-matrix">
                        <thead>
                            <tr>
                                <th style="min-width: 180px;">Module</th>
                                @foreach ($actionLabels as $action => $label)
                                    <th class="text-center">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($modules as $key => $meta)
                                <tr>
                                    <td class="fw-650">{{ $meta['label'] }}</td>
                                    @foreach ($actionLabels as $action => $label)
                                        <td class="text-center">
                                            @if (in_array($action, $meta['actions'], true))
                                                @php $name = "{$key}.{$action}"; @endphp
                                                <input class="form-check-input" type="checkbox" name="permissions[]"
                                                       value="{{ $name }}" id="p-{{ $name }}"
                                                       aria-label="{{ $label }} {{ $meta['label'] }}"
                                                       @checked($isAdminRole || in_array($name, old('permissions', $granted), true))
                                                       @disabled($isAdminRole)>
                                            @else
                                                <span class="text-muted-2">—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach

        <div class="d-flex gap-2 justify-content-end">
            <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> {{ $role->exists ? 'Save permissions' : 'Create role' }}
            </button>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        // Switching off a role that people use takes their permissions away at once: ask first.
        document.getElementById('role-form').addEventListener('submit', (e) => {
            const form = e.currentTarget;
            const active = document.getElementById('is_active');
            const users = Number(form.dataset.users);

            if (users > 0 && form.dataset.wasActive === '1' && active && !active.disabled && !active.checked
                && !window.confirm(`${users} ${users === 1 ? 'user has' : 'users have'} this role. Switching it off removes all its permissions from them straight away. Continue?`)) {
                e.preventDefault();
            }
        });
    </script>
@endpush
