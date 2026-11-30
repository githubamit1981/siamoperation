@php
    $user = auth()->user();
    $fy = \App\Models\FinancialYear::where('is_current', true)->first();
@endphp

<header class="app-topbar">
    <button class="icon-btn" data-sidebar-toggle type="button" aria-label="Toggle navigation">
        <i class="bi bi-list"></i>
    </button>

    <form action="{{ route('search') }}" method="GET" class="topbar-search d-none d-md-block" role="search">
        <i class="bi bi-search"></i>
        <input type="search" name="q" value="{{ request()->routeIs('search') ? request('q') : '' }}"
               placeholder="Search job, LR, vehicle, invoice, customer…" aria-label="Search everything">
    </form>

    <div class="ms-auto d-flex align-items-center gap-1">
        {{-- On a phone the search box is hidden: this opens the search page. --}}
        <a href="{{ route('search') }}" class="icon-btn d-md-none" title="Search" aria-label="Search"><i class="bi bi-search"></i></a>
        @if ($fy)
            <span class="badge-soft badge-grey d-none d-lg-inline-flex" title="Current financial year">
                <i class="bi bi-calendar3"></i> FY {{ $fy->label }}
            </span>
        @endif

        @if ($user?->isOperationScoped())
            <span class="badge-soft badge-blue d-none d-lg-inline-flex" title="Your access is limited to these operation types">
                <i class="bi bi-funnel"></i>
                {{ collect($user->allowedOperationTypes())->map(fn ($t) => ucfirst($t))->join(', ') }}
            </span>
        @endif

        <button class="icon-btn" data-theme-toggle type="button" aria-label="Toggle theme">
            <i class="bi bi-moon-stars" data-theme-icon></i>
        </button>
        @include('partials.attention-bell')
        <div class="dropdown">
            <button class="btn btn-link p-0 border-0 d-flex align-items-center gap-2 text-decoration-none"
                    type="button" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                <span class="avatar-circle">{{ $user?->initials() }}</span>
                <span class="d-none d-lg-block text-start lh-sm">
                    <span class="d-block fw-650" style="color: var(--text); font-size: .82rem;">{{ $user?->name }}</span>
                    <span class="d-block text-muted-2" style="font-size: .72rem;">{{ $user?->role?->name }}</span>
                </span>
                <i class="bi bi-chevron-down d-none d-lg-block" style="font-size: .7rem; color: var(--text-muted);"></i>
            </button>
            <div class="dropdown-menu dropdown-menu-end" style="width: 220px;">
                <div class="px-2 py-1 d-lg-none">
                    <div class="fw-650">{{ $user?->name }}</div>
                    <div class="text-muted-2" style="font-size: .76rem;">{{ $user?->email }}</div>
                </div>
                <hr class="dropdown-divider d-lg-none">
                <a class="dropdown-item d-flex gap-2" href="{{ route('profile.edit') }}">
                    <i class="bi bi-person"></i> My profile
                </a>
                <a class="dropdown-item d-flex gap-2" href="{{ route('password.change') }}">
                    <i class="bi bi-key"></i> Change password
                </a>
                <hr class="dropdown-divider">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="dropdown-item d-flex gap-2 text-danger">
                        <i class="bi bi-box-arrow-right"></i> Sign out
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>
