@extends('layouts.app')

@section('title', $user->exists ? 'Edit user' : 'New user')

@php
    $val = fn ($field, $default = null) => old($field, $user->{$field} ?? $default);
    $scoped = old('operation_types', $user->exists ? $user->allowedOperationTypes() : []);
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $user->exists ? 'Edit user' : 'New user' }}</h1>
            <p>{{ $user->exists ? $user->email : 'A temporary password is generated and must be changed at first sign-in.' }}</p>
        </div>
        <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    <form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" novalidate>
        @csrf
        @if ($user->exists) @method('PUT') @endif

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="form-section">
                    <h6><i class="bi bi-person"></i> Account</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="name">Full name <span class="text-danger">*</span></label>
                            <input id="name" type="text" name="name" value="{{ $val('name') }}"
                                   class="form-control @error('name') is-invalid @enderror" required>
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="email">Email <span class="text-danger">*</span></label>
                            <input id="email" type="email" name="email" value="{{ $val('email') }}"
                                   class="form-control @error('email') is-invalid @enderror" required>
                            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="employee_code">Employee code</label>
                            <input id="employee_code" type="text" name="employee_code" value="{{ $val('employee_code') }}"
                                   class="form-control @error('employee_code') is-invalid @enderror">
                            @error('employee_code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="phone">Phone</label>
                            <input id="phone" type="tel" name="phone" value="{{ $val('phone') }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="designation_id">Designation</label>
                            <select id="designation_id" name="designation_id" class="form-select">
                                <option value="">None</option>
                                @foreach ($designations as $designation)
                                    <option value="{{ $designation->id }}" @selected($val('designation_id') == $designation->id)>
                                        {{ $designation->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="timezone">Time zone</label>
                            <select id="timezone" name="timezone" class="form-select" required>
                                @foreach ($timezones as $tz)
                                    <option value="{{ $tz }}" @selected($val('timezone', 'Asia/Kolkata') === $tz)>{{ $tz }}</option>
                                @endforeach
                            </select>
                            <div class="form-text" style="font-size: .74rem;">
                                Timestamps are stored in UTC and shown in this zone.
                            </div>
                        </div>
                        <div class="col-md-6 d-flex align-items-end">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1"
                                       id="is_active" @checked($val('is_active', true))>
                                <label class="form-check-label" for="is_active">Active — can sign in</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-key"></i> Password</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="password">
                                {{ $user->exists ? 'New password (leave blank to keep)' : 'Password (blank generates one)' }}
                            </label>
                            <input id="password" type="password" name="password" autocomplete="new-password"
                                   class="form-control @error('password') is-invalid @enderror">
                            @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="password_confirmation">Confirm password</label>
                            <input id="password_confirmation" type="password" name="password_confirmation"
                                   autocomplete="new-password" class="form-control">
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="form-section">
                    <h6><i class="bi bi-shield-lock"></i> Role</h6>
                    <select id="role_id" name="role_id" class="form-select @error('role_id') is-invalid @enderror" required>
                        <option value="">Select a role</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}" @selected($val('role_id') == $role->id)>{{ $role->name }}</option>
                        @endforeach
                    </select>
                    @error('role_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text mt-2" style="font-size: .76rem;">
                        @foreach ($roles as $role)
                            <div><strong>{{ $role->name }}:</strong> {{ $role->description }}</div>
                        @endforeach
                    </div>
                </div>

                @if ($user->exists && $user->role)
                    {{-- Where this person's access comes from: their role, then anything added or removed for them alone. --}}
                    @php $overrides = $user->permissionOverrides()->orderBy('group')->orderBy('label')->get(); @endphp
                    <div class="form-section">
                        <h6><i class="bi bi-key"></i> What this user can do</h6>
                        <p class="text-muted-2 mb-2" style="font-size: .8rem;">
                            @if ($user->isAdmin())
                                Admin: full access to everything.
                            @elseif (! $user->role->is_active)
                                <span class="text-danger">The {{ $user->role->name }} role is switched off, so it gives this user nothing.</span>
                            @else
                                Everything ticked on the
                                @can('roles.edit')
                                    <a href="{{ route('roles.edit', $user->role) }}">{{ $user->role->name }} role</a>,
                                @else
                                    {{ $user->role->name }} role,
                                @endcan
                                {{ $overrides->isEmpty() ? 'with no personal changes.' : 'with these personal changes:' }}
                            @endif
                        </p>
                        @if ($overrides->isNotEmpty() && ! $user->isAdmin())
                            <ul class="list-unstyled mb-0" style="font-size: .8rem;">
                                @foreach ($overrides as $permission)
                                    <li>
                                        @if ($permission->pivot->granted)
                                            <span class="badge text-bg-success">+ added</span>
                                        @else
                                            <span class="badge text-bg-danger">&minus; removed</span>
                                        @endif
                                        {{ $permission->label }}
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif

                @if ($user->exists && $user->hasTwoFactor())
                    <div class="form-section">
                        <h6><i class="bi bi-shield-lock"></i> Two-step sign-in</h6>
                        <p class="text-muted-2" style="font-size: .8rem;">This person uses an authenticator app. If they have lost the phone and every recovery code, reset it here; they can set it up again from their profile.</p>
                        <button type="submit" form="reset-2fa-form" class="btn btn-outline-danger btn-sm">Reset two-step sign-in</button>
                    </div>
                @endif

                <div class="form-section">
                    <h6><i class="bi bi-person-badge"></i> Portal link</h6>
                    <p class="text-muted-2" style="font-size: .8rem;">Only for the &ldquo;Customer (portal)&rdquo; and &ldquo;Transporter (portal)&rdquo; roles. The login then sees that one party's records and nothing else.</p>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="customer_id">Customer</label>
                            <select id="customer_id" name="customer_id" class="form-select @error('customer_id') is-invalid @enderror">
                                <option value="">—</option>
                                @foreach ($customers as $customer)
                                    <option value="{{ $customer->id }}" @selected($val('customer_id') == $customer->id)>{{ $customer->name }}</option>
                                @endforeach
                            </select>
                            @error('customer_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="vendor_id">Transporter</label>
                            <select id="vendor_id" name="vendor_id" class="form-select @error('vendor_id') is-invalid @enderror">
                                <option value="">—</option>
                                @foreach ($transporters as $transporter)
                                    <option value="{{ $transporter->id }}" @selected($val('vendor_id') == $transporter->id)>{{ $transporter->name }}</option>
                                @endforeach
                            </select>
                            @error('vendor_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-funnel"></i> Operation-type scope</h6>
                    <p class="text-muted-2" style="font-size: .8rem;">
                        Tick one or more modes to restrict this user to them. Leaving all unticked gives access to every mode.
                        The restriction is enforced on the query, not just the menu.
                    </p>
                    @foreach ($modes as $value => $label)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="operation_types[]"
                                   value="{{ $value }}" id="op-{{ $value }}" @checked(in_array($value, $scoped, true))>
                            <label class="form-check-label" for="op-{{ $value }}">{{ $label }}</label>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 justify-content-end mt-3">
            <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> {{ $user->exists ? 'Save changes' : 'Create user' }}
            </button>
        </div>
    </form>

    @if ($user->exists)
        @php $phones = $user->appDevices()->active()->orderByDesc('last_seen_at')->get(); @endphp
        @if ($phones->isNotEmpty())
            <div class="card mt-3" id="phones">
                <div class="card-header"><h2><i class="bi bi-phone me-1"></i> Phones</h2></div>
                <div class="list-group list-group-flush">
                    @foreach ($phones as $phone)
                        <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <div class="fw-650">{{ $phone->device_name }}</div>
                                <div class="text-muted-2" style="font-size: .8rem;">{{ ucfirst($phone->platform) }} &middot; app {{ $phone->app_version }} &middot; last seen {{ $phone->last_seen_at?->diffForHumans() ?? 'never' }}</div>
                            </div>
                            <form method="POST" action="{{ route('users.devices.destroy', [$user, $phone]) }}" data-confirm="Sign {{ $phone->device_name }} out of the app?">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Sign out</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endif

    @if ($user->exists && $user->hasTwoFactor())
        <form id="reset-2fa-form" method="POST" action="{{ route('users.two-factor-reset', $user) }}" data-confirm="Reset two-step sign-in for {{ $user->name }}?">@csrf @method('PATCH')</form>
    @endif
@endsection
