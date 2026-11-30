@php
    /**
     * Navigation is filtered by permission, so a user only ever sees the
     * modules they can actually open.
     */
    $user = auth()->user();

    $sections = [
        'Overview' => [
            ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'speedometer2', 'can' => 'dashboard.view'],
            // The customers' own sign-in page, in a new tab.
            ['route' => 'customer.login', 'label' => 'Customer Login', 'icon' => 'box-arrow-up-right', 'can' => 'dashboard.view', 'active' => 'customer-login.info', 'new_tab' => true],
        ],
        'Operations' => [
            ['route' => 'quotations.index', 'label' => 'Quotations', 'icon' => 'file-earmark-text', 'can' => 'quotations.view', 'active' => 'quotations.*'],
            ['route' => 'jobs.index', 'label' => 'Jobs / Bookings', 'icon' => 'briefcase', 'can' => 'jobs.view', 'active' => 'jobs.*', 'badge' => $openJobCount ?? null],
            // Master [Sea/Air/Rail] (master bills) now opens from its own area on the Global Master Data page.
            ['route' => 'booking-requests.index', 'label' => 'Booking Requests', 'icon' => 'inbox', 'can' => 'jobs.view', 'active' => 'booking-requests.*'],
            // Sign-ups, queries, documents and disputes from customers; the badge is what is waiting on staff.
            ['route' => 'customer-portal.signups', 'label' => 'Customer Portal', 'icon' => 'people', 'can' => 'customer_portal.view', 'active' => 'customer-portal.*',
                'badge' => $user?->hasPermission('customer_portal.view') ? (\App\Models\CustomerSignup::where('status', 'pending')->count() + \App\Models\PortalQuery::where('status', 'open')->count()
                    + \App\Models\CustomerUpload::where('status', 'submitted')->count() + \App\Models\Invoice::where('dispute_status', 'open')->count()) ?: null : null],
            // Includes the former Milestone Updates page: the cards view, oldest update first, and each vehicle's milestone entry.
            ['route' => 'vehicles.board', 'label' => 'Vehicle Movement Status', 'icon' => 'truck', 'can' => ['vehicles.view', 'milestones.view'], 'active' => ['vehicles.*', 'milestones.*']],
            ['route' => 'lr.index', 'label' => 'LR Management', 'icon' => 'receipt', 'can' => 'lr.view', 'active' => 'lr.*'],
            // Parking is hidden from the menu (the pages still work, e.g. parking entries on a truck); put this line back to show it.
            // ['route' => 'parking.index', 'label' => 'Parking', 'icon' => 'p-square', 'can' => 'parking.view', 'active' => 'parking.*'],
        ],
        'Finance' => [
            ['route' => 'detention.index', 'label' => 'Detention', 'icon' => 'hourglass-split', 'can' => 'detention.view', 'active' => 'detention.*'],
            ['route' => 'expenses.index', 'label' => 'Expenses', 'icon' => 'cash-stack', 'can' => 'expenses.view', 'active' => 'expenses.*'],
            ['route' => 'cost-sheets.index', 'label' => 'Cost Sheets', 'icon' => 'calculator', 'can' => 'cost_sheets.view', 'active' => 'cost-sheets.*'],
            ['route' => 'invoices.index', 'label' => 'Billing', 'icon' => 'file-earmark-ruled', 'can' => 'invoices.view', 'active' => 'invoices.*'],
            // Loss-making jobs waiting for the Admin's go-ahead to be billed; the badge is how many are waiting.
            ['route' => 'billing-approvals.index', 'label' => 'Billing Approvals', 'icon' => 'shield-exclamation', 'can' => 'invoices.view', 'admin' => true,
                'active' => 'billing-approvals.*', 'badge' => $user?->isAdmin() ? (\App\Services\Billing\LossApproval::waitingCount() ?: null) : null],
            //['route' => 'export-realisation.index', 'label' => 'Export Realisation', 'icon' => 'currency-exchange', 'can' => 'export_realisation.view', 'active' => 'export-realisation.*'],
            //['route' => 'agent-ledger.index', 'label' => 'Agent Ledger', 'icon' => 'globe2', 'can' => 'agent_ledger.view', 'active' => 'agent-ledger.*'],
            ['route' => 'vendor-bills.index', 'label' => 'Vendor Bills', 'icon' => 'receipt-cutoff', 'can' => 'vendor_bills.view', 'active' => 'vendor-bills.*'],
            ['route' => 'vendor-payments.index', 'label' => 'Pay Vendors', 'icon' => 'cash-coin', 'can' => 'vendor_payments.view', 'active' => 'vendor-payments.*'],
            ['route' => 'payables.by-job', 'label' => 'Payments by Job', 'icon' => 'list-check', 'can' => 'vendor_payments.view', 'active' => 'payables.*'],
            ['route' => 'receipts.index', 'label' => 'Receipts', 'icon' => 'wallet2', 'can' => 'receipts.view', 'active' => 'receipts.*'],
        ],
        // The Compliance section is hidden from the menu for now (the pages still work by their links); remove the
        // comment marks to show it again.
        // 'Compliance' => [
        //     ['route' => 'licences.index', 'label' => 'Licences', 'icon' => 'patch-check', 'can' => 'licences.view', 'active' => 'licences.*'],
        //     ['route' => 'compliance.index', 'label' => 'Compliance', 'icon' => 'shield-check', 'can' => 'compliance.view', 'active' => 'compliance.*'],
        //     ['route' => 'documents.expiring', 'label' => 'Expiring Docs', 'icon' => 'file-earmark-x', 'can' => 'documents.view', 'active' => 'documents.expiring'],
        //     ['route' => 'fleet.expiry', 'label' => 'Fleet Expiry', 'icon' => 'truck-front', 'can' => 'vehicles.view', 'active' => 'fleet.expiry'],
        // ],
        'Reporting' => [
            ['route' => 'reports.index', 'label' => 'Reports', 'icon' => 'bar-chart-line', 'can' => 'reports.view', 'active' => 'reports.*'],
        ],
        'Configuration' => [
            // Also holds the Sea / Air / Rail master bills, so anyone who may see jobs gets it too.
            ['route' => 'masters.index', 'label' => 'Global Master Data', 'icon' => 'database', 'can' => [...array_map(fn ($p) => "{$p}.view", array_values(\App\Support\MasterRegistry::PERMISSION_GROUPS)), 'jobs.view'], 'active' => ['masters.*', 'master-shipments.*']],
            ['route' => 'trade-lanes.index', 'label' => 'Trade Lanes', 'icon' => 'signpost-split', 'can' => 'trade_lanes.view', 'active' => 'trade-lanes.*'],
            ['route' => 'templates.index', 'label' => 'Templates', 'icon' => 'ui-checks-grid', 'can' => 'trade_lanes.view', 'active' => 'templates.*'],
        ],
        'Administration' => [
            ['route' => 'users.index', 'label' => 'Users', 'icon' => 'people', 'can' => 'users.view', 'active' => 'users.*'],
            ['route' => 'roles.index', 'label' => 'Roles & Rights', 'icon' => 'shield-lock', 'can' => 'roles.view', 'active' => 'roles.*'],
            //['route' => 'audit.index', 'label' => 'Audit Log', 'icon' => 'clock-history', 'can' => 'audit.view', 'active' => 'audit.*'],
            ['route' => 'notifications.index', 'label' => 'Email Log', 'icon' => 'envelope-paper', 'can' => 'settings.view', 'active' => 'notifications.*'],
            ['route' => 'settings.index', 'label' => 'Settings', 'icon' => 'sliders', 'can' => 'settings.view', 'active' => 'settings.*'],
            ['route' => 'backups.index', 'label' => 'Backups', 'icon' => 'cloud-arrow-up', 'can' => 'backups.view', 'active' => 'backups.*'],
        ],
    ];
@endphp

<aside class="app-sidebar">
    <div class="app-sidebar__brand">
        <img src="{{ asset('images/logo.png') }}" alt="Example Logistics">
        <div class="brand-text">
            Example Logistics
            <small>Operations &amp; CRM</small>
        </div>
    </div>

    <nav class="app-sidebar__nav">
        @foreach ($sections as $sectionName => $items)
            @php
                // 'can' is usually one ability; a few items (Master Data) offer several groups and need only one of them.
                // 'admin' items (Billing approvals) are for the Admin only, whatever the role's permissions.
                $visible = array_filter($items, fn ($item) => (empty($item['admin']) || $user?->isAdmin())
                    && collect((array) $item['can'])->contains(fn ($ability) => $user?->hasPermission($ability)));
            @endphp

            @if (count($visible))
                <div class="nav-section">{{ $sectionName }}</div>

                @foreach ($visible as $item)
                    @php
                        $pattern = $item['active'] ?? $item['route'];
                        $exists = \Illuminate\Support\Facades\Route::has($item['route']);
                    @endphp
                    <a href="{{ $exists ? route($item['route']) : '#' }}"
                       class="nav-item-link {{ request()->routeIs($pattern) ? 'active' : '' }}"
                       @if (! empty($item['new_tab'])) target="_blank" rel="noopener" @endif>
                        <i class="bi bi-{{ $item['icon'] }}"></i>
                        <span>{{ $item['label'] }}</span>
                        @if (! empty($item['badge']))
                            <span class="nav-badge">{{ $item['badge'] }}</span>
                        @endif
                    </a>
                @endforeach
            @endif
        @endforeach
    </nav>

    @if (! empty($inApp))
        {{-- In the phone app the top bar has no account menu: it lives here, at the foot of "More". --}}
        <div class="app-sidebar__account">
            <div class="app-sidebar__me">
                <span class="avatar-circle">{{ $user?->initials() }}</span>
                <span><strong>{{ $user?->name }}</strong><small>{{ $user?->role?->name }}</small></span>
            </div>
            <a href="{{ route('profile.edit') }}" class="nav-item-link"><i class="bi bi-person"></i><span>My profile</span></a>
            <a href="{{ route('password.change') }}" class="nav-item-link"><i class="bi bi-key"></i><span>Password</span></a>
            <button type="button" class="nav-item-link" data-theme-toggle><i class="bi bi-moon-stars" data-theme-icon></i><span>Theme</span></button>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="nav-item-link text-danger-soft"><i class="bi bi-box-arrow-right"></i><span>Sign out</span></button>
            </form>
        </div>
    @endif
</aside>
