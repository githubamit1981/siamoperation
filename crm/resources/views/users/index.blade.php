@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <div class="page-head">
        <div>
            <h1>Users</h1>
            <p>{{ number_format($users->total()) }} account{{ $users->total() === 1 ? '' : 's' }}.</p>
        </div>
        @can('users.create')
            <a href="{{ route('users.create') }}" class="btn btn-accent">
                <i class="bi bi-person-plus me-1"></i> New user
            </a>
        @endcan
    </div>

    @if ($deletionRequests->isNotEmpty())
        <div class="card mb-3" id="deletion-requests">
            <div class="card-header"><h2>Account deletion requests</h2></div>
            <div class="card-body">
                @foreach ($deletionRequests as $req)
                    <div class="d-flex justify-content-between align-items-start gap-3 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
                        <div>
                            <div class="fw-semibold">{{ $req->user->name }} <span class="text-muted-2" style="font-weight:400;">{{ $req->user->email }}</span></div>
                            <div class="text-muted-2" style="font-size: .8rem;">
                                {{ $req->user->customer?->name ?? $req->user->vendor?->name ?? '-' }} &middot; requested {{ \App\Support\Format::dt($req->created_at, 'd M Y H:i') }}
                            </div>
                            @if ($req->reason)<div style="font-size: .85rem;">{{ $req->reason }}</div>@endif
                        </div>
                        <form method="POST" action="{{ route('users.deletion.complete', $req) }}" data-confirm="Close this login? Their invoices and jobs are kept.">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-danger">Complete</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="q">Search</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Name or email">
                </div>
                <div class="col-8 col-md-4">
                    <label class="form-label" for="role_id">Role</label>
                    <select id="role_id" name="role_id" class="form-select" data-autosubmit>
                        <option value="">All roles</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}" @selected(request('role_id') == $role->id)>{{ $role->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Role</th>
                        <th class="d-none d-lg-table-cell">Operation scope</th>
                        <th class="d-none d-md-table-cell">Last sign-in</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="avatar-circle">{{ $user->initials() }}</span>
                                    <div>
                                        <div class="fw-650">{{ $user->name }}</div>
                                        <div class="text-muted-2" style="font-size: .74rem;">{{ $user->email }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge-soft badge-{{ $user->role?->slug === 'admin' ? 'red' : ($user->role?->slug === 'finance' ? 'green' : 'blue') }}">
                                    {{ $user->role?->name ?? 'No role' }}
                                </span>
                            </td>
                            <td class="d-none d-lg-table-cell">
                                @if ($user->operationTypes->isEmpty())
                                    <span class="text-muted-2" style="font-size: .8rem;">All modes</span>
                                @else
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach ($user->operationTypes as $scope)
                                            <span class="badge-soft badge-grey">{{ ucfirst($scope->operation_type) }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="d-none d-md-table-cell text-muted-2" style="font-size: .8rem;">
                                {{ \App\Support\Format::dt($user->last_login_at, 'd M Y H:i') ?? 'Never' }}
                            </td>
                            <td>
                                @if ($user->locked_until && $user->locked_until->isFuture())
                                    <span class="badge-soft badge-red">Locked</span>
                                @elseif ($user->must_change_password)
                                    <span class="badge-soft badge-amber">Password reset due</span>
                                @else
                                    <span class="badge-soft badge-{{ $user->is_active ? 'green' : 'grey' }}">
                                        {{ $user->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-flex gap-1 justify-content-end">
                                    @if ($user->locked_until && $user->locked_until->isFuture())
                                        @can('users.edit')
                                            <form method="POST" action="{{ route('users.unlock', $user) }}">
                                                @csrf @method('PATCH')
                                                <button type="submit" class="icon-btn" aria-label="Unlock" title="Unlock account">
                                                    <i class="bi bi-unlock"></i>
                                                </button>
                                            </form>
                                        @endcan
                                    @endif
                                    @can('users.edit')
                                        <a href="{{ route('users.edit', $user) }}" class="icon-btn" aria-label="Edit"><i class="bi bi-pencil"></i></a>
                                    @endcan
                                    @can('users.delete')
                                        @if ($user->id !== auth()->id())
                                            <form method="POST" action="{{ route('users.destroy', $user) }}"
                                                  data-confirm="Remove {{ $user->name }}?">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="icon-btn text-danger" aria-label="Delete">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty-state"><i class="bi bi-people"></i><p>No users found.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($users->total() > 0)
            <div class="card-body pt-3">{{ $users->links() }}</div>
        @endif
    </div>
@endsection
