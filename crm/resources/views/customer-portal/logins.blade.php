@extends('layouts.app')

@section('title', 'Customer logins')

@section('content')
    @include('customer-portal._tabs')

    @can('customer_portal.approve')
        @php $adding = old('customer_id'); @endphp
        <div class="card mb-3" id="invite">
            <div class="card-header"><h2><i class="bi bi-envelope-plus me-1"></i> Add a login</h2></div>
            <form method="POST" action="{{ route('customer-portal.logins.invite') }}" class="card-body">
                @csrf
                <p class="text-muted-2" style="font-size:.82rem;">Creates a login for one person at the customer and emails them a link to choose a password (valid {{ \App\Http\Controllers\CustomerPortalAccountsController::INVITE_DAYS }} days). Up to {{ $max }} people per customer; they all see the same shipments, invoices and documents.</p>
                <div class="row g-3 align-items-start">
                    <div class="col-lg-4">
                        <label class="form-label" for="invite-customer">Customer</label>
                        <select id="invite-customer" name="customer_id" class="form-select" required>
                            <option value="">Choose a customer</option>
                            @foreach ($invitable as $c)
                                <option value="{{ $c->id }}" data-email="{{ $c->active_logins ? '' : $c->email }}" @selected($adding == $c->id)>
                                    {{ $c->name }}{{ $c->code ? ' (' . $c->code . ')' : '' }}{{ $c->active_logins ? ' · ' . $c->active_logins . ' of ' . $max . ' logins' : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('customer_id')<div class="text-danger" style="font-size:.8rem;">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label" for="invite-name">Person's name</label>
                        <input id="invite-name" name="name" value="{{ old('name') }}" class="form-control" required maxlength="120">
                        @error('name')<div class="text-danger" style="font-size:.8rem;">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label" for="invite-email">Their email (their sign-in)</label>
                        <input id="invite-email" type="email" name="email" value="{{ old('email') }}" class="form-control" required maxlength="191">
                        <div class="form-text">Each person needs their own email address.</div>
                        @error('email')<div class="text-danger" style="font-size:.8rem;">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-lg-2">
                        <label class="form-label d-none d-lg-block">&nbsp;</label>
                        <button class="btn btn-primary w-100"><i class="bi bi-send me-1"></i> Send invitation</button>
                    </div>
                </div>
            </form>
        </div>
        <script>
            // A customer's first login is usually the email on file; later ones are other people, so nothing is filled in.
            document.getElementById('invite-customer')?.addEventListener('change', e => {
                const email = e.target.selectedOptions[0]?.dataset.email, box = document.getElementById('invite-email');
                if (email && ! box.value) box.value = email;
            });
        </script>
    @endcan

    <div class="card">
        <div class="card-header">
            <h2>Customer logins <span class="text-muted-2" style="font-size:.78rem;font-weight:500;">up to {{ $max }} per customer</span></h2>
            <form method="GET" class="d-flex gap-2">
                <select name="show" class="form-select form-select-sm" style="width:auto;" data-autosubmit aria-label="Which customers">
                    <option value="">All customers</option>
                    <option value="with" @selected($show === 'with')>With logins</option>
                    <option value="without" @selected($show === 'without')>No login yet</option>
                </select>
                <input type="search" name="q" value="{{ $term }}" class="form-control form-control-sm" placeholder="Customer, name or email">
                <button class="btn btn-sm btn-outline-secondary">Search</button>
            </form>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Login</th><th>Status</th><th>Last sign-in</th><th class="text-end">Downloads (30 days)</th><th></th></tr></thead>
                @forelse ($customers as $customer)
                    @php
                        $active = $customer->portalLogins->where('is_active', true)->count();
                        $room = $customer->is_active && $active < $max;
                    @endphp
                    <tbody>
                        {{-- The customer: how many places are used, and adding another person. --}}
                        <tr style="background: var(--surface-3);">
                            <td colspan="4">
                                <strong>{{ $customer->name }}</strong>
                                @if ($customer->code)<span class="text-muted-2 num ms-1" style="font-size:.74rem;">{{ $customer->code }}</span>@endif
                                @if ($customer->portalLogins->isEmpty())
                                    <span class="badge-soft badge-blue ms-2">No login yet</span>
                                @else
                                    <span class="badge-soft badge-{{ $active >= $max ? 'amber' : 'grey' }} ms-2">{{ $active }} of {{ $max }} logins</span>
                                @endif
                                @unless ($customer->is_active)<span class="badge-soft badge-grey ms-1">Customer deactivated</span>@endunless
                            </td>
                            <td class="text-end text-nowrap">
                                @can('customer_portal.approve')
                                    @if ($room)
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#add-login"
                                                data-customer-id="{{ $customer->id }}" data-customer-name="{{ $customer->name }}"
                                                data-places="{{ $active ? $active . ' of ' . $max . ' logins used' : 'Their first login' }}"
                                                data-email="{{ $customer->portalLogins->isEmpty() ? $customer->email : '' }}">
                                            <i class="bi bi-person-plus me-1"></i> Add login
                                        </button>
                                    @elseif ($customer->is_active)
                                        <span class="text-muted-2" style="font-size:.76rem;">All {{ $max }} places used</span>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                        @foreach ($customer->portalLogins as $login)
                            @php
                                $pending = $login->invited_at && ! $login->password_changed_at;
                                [$label, $tone] = match (true) {
                                    ! $login->is_active => ['Deactivated', 'grey'],
                                    ! $customer->is_active => ['Customer deactivated', 'grey'],
                                    $pending => ['Invited, not yet set up', 'amber'],
                                    default => ['Active', 'green'],
                                };
                            @endphp
                            <tr>
                                <td class="ps-4"><strong>{{ $login->name }}</strong><div class="text-muted-2" style="font-size:.74rem;">{{ $login->email }}</div></td>
                                <td><span class="badge-soft badge-{{ $tone }}">{{ $label }}</span>
                                    @if ($pending)<div class="text-muted-2" style="font-size:.72rem;">invited {{ $login->invited_at->format('d M Y') }}</div>@endif</td>
                                <td class="num" style="font-size:.84rem;">{{ $login->last_login_at ? \App\Support\Format::dt($login->last_login_at, 'd M Y, H:i') : 'Never' }}
                                    @if ($login->last_login_ip)<div class="text-muted-2" style="font-size:.72rem;">{{ $login->last_login_ip }}</div>@endif</td>
                                <td class="text-end num">
                                    @php $n = $downloads[$login->id] ?? 0; @endphp
                                    @if ($n && auth()->user()->can('audit.view'))
                                        <a href="{{ route('audit.index', ['event' => 'downloaded', 'user_id' => $login->id]) }}">{{ $n }}</a>
                                    @else
                                        {{ $n }}
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    @if ($pending)
                                        @can('customer_portal.approve')
                                            <form method="POST" action="{{ route('customer-portal.logins.resend', $login) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-secondary"><i class="bi bi-envelope me-1"></i> Resend</button></form>
                                        @endcan
                                    @endif
                                    @can('users.edit')<a href="{{ route('users.edit', $login) }}" class="btn btn-sm btn-outline-secondary" title="Change or deactivate"><i class="bi bi-pencil"></i></a>@endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                @empty
                    <tbody><tr><td colspan="5"><div class="empty-state"><i class="bi bi-people"></i><p>No customers match.</p></div></td></tr></tbody>
                @endforelse
            </table>
        </div>
        <div class="card-body pt-3">{{ $customers->links() }}</div>
    </div>

    @can('customer_portal.approve')
        {{-- "Add login" on a customer: the same invitation, with the customer already chosen. --}}
        <div class="modal fade" id="add-login" tabindex="-1" aria-labelledby="add-login-title" aria-hidden="true">
            <div class="modal-dialog">
                <form method="POST" action="{{ route('customer-portal.logins.invite') }}" class="modal-content">
                    @csrf
                    <input type="hidden" name="customer_id" id="add-login-customer">
                    <div class="modal-header">
                        <h5 class="modal-title" id="add-login-title"><i class="bi bi-person-plus me-1"></i> Add a login for <span data-customer-name></span></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted-2 mb-3" style="font-size:.82rem;"><span data-places></span>. The person gets an email with a link to choose their password (valid {{ \App\Http\Controllers\CustomerPortalAccountsController::INVITE_DAYS }} days).</p>
                        <div class="mb-2">
                            <label class="form-label" for="add-login-name">Person's name <span class="text-danger">*</span></label>
                            <input id="add-login-name" name="name" class="form-control" required maxlength="120">
                        </div>
                        <div>
                            <label class="form-label" for="add-login-email">Their email (their sign-in) <span class="text-danger">*</span></label>
                            <input id="add-login-email" type="email" name="email" class="form-control" required maxlength="191">
                            <div class="form-text">Each person needs their own email address.</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-primary"><i class="bi bi-send me-1"></i> Send invitation</button>
                    </div>
                </form>
            </div>
        </div>
        <script>
            document.getElementById('add-login')?.addEventListener('show.bs.modal', e => {
                const button = e.relatedTarget, modal = e.currentTarget;
                modal.querySelector('#add-login-customer').value = button.dataset.customerId;
                modal.querySelector('[data-customer-name]').textContent = button.dataset.customerName;
                modal.querySelector('[data-places]').textContent = button.dataset.places;
                modal.querySelector('#add-login-name').value = '';
                // A first login usually goes to the email on the customer's record; later ones are other people.
                modal.querySelector('#add-login-email').value = button.dataset.email || '';
            });
            document.getElementById('add-login')?.addEventListener('shown.bs.modal', e => e.currentTarget.querySelector('#add-login-name').focus());
        </script>
    @endcan
@endsection
