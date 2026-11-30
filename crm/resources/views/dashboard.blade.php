@extends('layouts.app')

@section('title', 'Dashboard')

@php
    $hour = (int) now()->format('H');
    $urgentCount = array_sum(array_column(array_filter($attention, fn ($item) => $item['tone'] === 'danger'), 'count'));
    $soonCount = array_sum(array_column(array_filter($attention, fn ($item) => $item['tone'] !== 'danger'), 'count'));
    $approvalCount = array_sum(array_column($approvals, 'count'));
    $updated = \Illuminate\Support\Carbon::createFromTimestamp($updatedAt ?? now()->timestamp);
    $hasOperations = $pipeline || $canSee('vehicles.view') || $activity->isNotEmpty();
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Good {{ $hour < 12 ? 'morning' : ($hour < 17 ? 'afternoon' : 'evening') }}, {{ explode(' ', auth()->user()->name)[0] }}</h1>
            <p class="d-flex flex-wrap gap-2 align-items-center mb-0">
                <span>{{ now()->format('l, d F Y') }}.</span>
                @if ($urgentCount)
                    <a href="#dash-do-now" class="badge-soft badge-red text-decoration-none"><i class="bi bi-exclamation-octagon me-1"></i>{{ $urgentCount }} urgent</a>
                @endif
                @if ($soonCount)
                    <a href="#dash-do-now" class="badge-soft badge-amber text-decoration-none"><i class="bi bi-clock me-1"></i>{{ $soonCount }} coming up</a>
                @endif
                @if ($approvalCount)
                    <a href="#dash-do-now" class="badge-soft badge-blue text-decoration-none"><i class="bi bi-patch-check me-1"></i>{{ $approvalCount }} waiting for approval</a>
                @endif
                @if (! $urgentCount && ! $soonCount && ! $approvalCount)
                    <span class="badge-soft badge-green"><i class="bi bi-check-circle me-1"></i>All clear</span>
                @endif
                <span class="text-muted-2" style="font-size: .78rem;">
                    Updated {{ $updated->diffForHumans() }} &middot;
                    <a href="{{ route('dashboard', ['refresh' => 1]) }}" class="text-muted-2"><i class="bi bi-arrow-clockwise"></i> Refresh</a>
                </span>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @can('quotations.create')
                <a href="{{ route('quotations.create') }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-text me-1"></i> New quotation</a>
            @endcan
            @can('receipts.create')
                <a href="{{ route('receipts.create') }}" class="btn btn-outline-secondary"><i class="bi bi-cash-coin me-1"></i> Record receipt</a>
            @endcan
            @can('jobs.create')
                <a href="{{ route('jobs.create') }}" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i> New job</a>
            @endcan
        </div>
    </div>

    @include('dashboard.system')

    {{-- 1. What a person has to act on now --}}
    <section class="dash-section" id="dash-do-now" data-dash-section="do-now">
        @include('dashboard._heading', ['icon' => 'lightning-charge', 'tone' => 'red', 'title' => 'Do now', 'hint' => $approvals ? 'Problems to sort out today, and approvals waiting for a decision' : 'Problems to sort out today', 'badge' => ($urgentCount + $soonCount + $approvalCount) ? ($urgentCount + $soonCount + $approvalCount) . ' items' : null, 'badgeTone' => $urgentCount ? 'red' : 'amber'])
        <div class="dash-section__body">
            <div class="row g-3">
                <div class="{{ $approvals ? 'col-xl-7' : 'col-12' }}">
                    @include('dashboard.attention')
                </div>
                @if ($approvals)
                    <div class="col-xl-5">
                        @include('dashboard.approvals')
                    </div>
                @endif
            </div>
        </div>
    </section>

    {{-- 1b. Payments to make, job by job: shown to the roles given "View Vendor Payments" --}}
    @if ($paymentsByJob !== null)
        <section class="dash-section" data-dash-section="payments">
            @include('dashboard._heading', ['icon' => 'cash-coin', 'tone' => 'amber', 'title' => 'Payments to make', 'hint' => 'Vendor bills and transporter advances and balances still to pay, job by job', 'badge' => $paymentsByJob->isNotEmpty() ? '₹ ' . \App\Support\Format::compactMoney($paymentsByJob->sum('owed')) : null, 'badgeTone' => $paymentsByJob->contains('overdue', true) ? 'red' : 'amber'])
            <div class="dash-section__body">
                @include('dashboard.payments')
            </div>
        </section>
    @endif

    {{-- 2. The headline figures --}}
    @if (! empty($tiles['operations']) || ! empty($tiles['finance']))
        <section class="dash-section" data-dash-section="numbers">
            @include('dashboard._heading', ['icon' => 'speedometer2', 'tone' => 'blue', 'title' => 'Key numbers', 'hint' => 'Where the business stands today. Select a figure for the detail'])
            <div class="dash-section__body">
                @include('dashboard.tiles')
            </div>
        </section>
    @endif

    {{-- Each mode on its own: road, sea, air, rail --}}
    @if (! empty($byType))
        <section class="dash-section" data-dash-section="by-type">
            @include('dashboard._heading', ['icon' => 'grid-1x2', 'tone' => 'blue', 'title' => 'Jobs by type', 'hint' => 'Road, sea, air and rail each on their own: open jobs, stages, this week and what to check'])
            <div class="dash-section__body">
                @include('dashboard.by-type')
            </div>
        </section>
    @endif

    {{-- Growth month on month: billing (Admin) and jobs booked --}}
    @if (! empty($growth))
        <section class="dash-section" data-dash-section="growth">
            @include('dashboard._heading', ['icon' => 'bar-chart-line', 'tone' => 'green', 'title' => 'Business growth', 'hint' => 'Is the business growing? Each month compared with the one before'])
            <div class="dash-section__body">
                @include('dashboard.growth')
            </div>
        </section>
    @endif

    {{-- 3. Money: Admin and Finance only --}}
    @if ($cash)
        <section class="dash-section" data-dash-section="money">
            @include('dashboard._heading', ['icon' => 'wallet2', 'tone' => 'green', 'title' => 'Money', 'hint' => 'What customers owe us, who to chase, and what we owe vendors'])
            <div class="dash-section__body">
                @include('dashboard.cash')
            </div>
        </section>
    @endif

    {{-- 4. Where the jobs and the vehicles are today --}}
    @if ($hasOperations)
        <section class="dash-section" data-dash-section="operations">
            @include('dashboard._heading', ['icon' => 'truck', 'tone' => 'amber', 'title' => 'Today\'s operations', 'hint' => 'Jobs at each stage, vehicles held up, and the latest movement'])
            <div class="dash-section__body">
                @include('dashboard.pipeline')
                <div class="row g-3">
                    @if ($canSee('vehicles.view'))
                        <div class="col-xl-7">
                            @include('dashboard.fleet')
                        </div>
                    @endif
                    <div class="{{ $canSee('vehicles.view') ? 'col-xl-5' : 'col-12' }}">
                        @include('dashboard.activity')
                    </div>
                </div>
            </div>
        </section>
    @endif

    {{-- 5. Sales and trends, as tabs so the page stays short --}}
    <section class="dash-section" data-dash-section="insights">
        @include('dashboard._heading', ['icon' => 'graph-up', 'tone' => 'purple', 'title' => 'Insights', 'hint' => 'Six-month trends and the quotation pipeline'])
        <div class="dash-section__body">
            <ul class="nav nav-tabs mb-3" role="tablist" data-dash-tabs>
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#dash-tab-trends" aria-controls="dash-tab-trends" aria-selected="true"><i class="bi bi-bar-chart me-1"></i> Trends</button>
                </li>
                @if ($quotations)
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#dash-tab-quotations" aria-controls="dash-tab-quotations" aria-selected="false"><i class="bi bi-file-earmark-text me-1"></i> Quotations</button>
                    </li>
                @endif
            </ul>
            <div class="tab-content">
                <div class="tab-pane fade show active" id="dash-tab-trends" role="tabpanel">
                    @include('dashboard.trends')
                </div>
                @if ($quotations)
                    <div class="tab-pane fade" id="dash-tab-quotations" role="tabpanel">
                        @include('dashboard.quotations')
                    </div>
                @endif
            </div>
        </div>
    </section>

    {{-- 6. The latest jobs --}}
    @if ($recentJobs->isNotEmpty())
        <section class="dash-section" data-dash-section="recent">
            @include('dashboard._heading', ['icon' => 'clock-history', 'tone' => 'grey', 'title' => 'Recent jobs', 'hint' => 'The latest jobs booked'])
            <div class="dash-section__body">
                @include('dashboard.recent-jobs')
            </div>
        </section>
    @endif
@endsection

@push('styles')
    <style>
        /* Sections: a clear heading with an icon and a line saying what the section is for; a click folds it. */
        .dash-section { margin-bottom: 1.6rem; }
        .dash-head { display: flex; align-items: center; gap: .75rem; width: 100%; padding: .2rem 0 .7rem; margin: 0 0 .9rem; background: none; border: 0; border-bottom: 1px solid var(--border); text-align: left; color: var(--text); }
        .dash-head:hover .dash-head__chevron { color: var(--text); }
        .dash-head__icon { display: inline-flex; align-items: center; justify-content: center; width: 2.1rem; height: 2.1rem; border-radius: .6rem; font-size: 1.05rem; flex: none; }
        .dash-head__icon--red { background: rgba(211, 36, 43, .12); color: #c4262c; }
        .dash-head__icon--blue { background: rgba(37, 99, 235, .12); color: #2563eb; }
        .dash-head__icon--green { background: rgba(22, 163, 74, .12); color: #15803d; }
        .dash-head__icon--amber { background: rgba(224, 154, 27, .16); color: #b7791f; }
        .dash-head__icon--purple { background: rgba(124, 58, 237, .12); color: #7c3aed; }
        .dash-head__icon--grey { background: var(--surface-3); color: var(--text-muted); }
        .dash-head__text { display: flex; flex-direction: column; min-width: 0; }
        .dash-head__title { font-size: 1.02rem; font-weight: 700; line-height: 1.2; }
        .dash-head__hint { font-size: .78rem; color: var(--text-muted); }
        .dash-head__badge { margin-left: .25rem; }
        .dash-head__chevron { margin-left: auto; color: var(--text-muted); font-size: .85rem; transition: transform .15s ease; }
        .dash-section.is-collapsed .dash-head { margin-bottom: 0; }
        .dash-section.is-collapsed .dash-head__chevron { transform: rotate(180deg); }
        .dash-section.is-collapsed .dash-section__body { display: none; }
        #dash-do-now { scroll-margin-top: 5rem; }
        .badge-blue { background: rgba(37, 99, 235, .12); color: #2563eb; border-color: rgba(37, 99, 235, .24); }

        /* Small caption over a group of figures. */
        .dash-subhead { display: flex; align-items: center; gap: .4rem; margin: 0 0 .5rem; color: var(--text-muted); font-size: .72rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }

        /* One line to act on: a big count on the left, what it is, and an arrow. */
        .dash-items__group { display: flex; align-items: baseline; flex-wrap: wrap; gap: .5rem; padding: .65rem 1rem .4rem; border-top: 1px solid var(--border); font-size: .72rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
        .dash-items__group:first-child { border-top: 0; }
        .dash-items__group small { font-weight: 400; letter-spacing: 0; text-transform: none; color: var(--text-muted); font-size: .74rem; }
        .dash-items__group--danger span { color: #c4262c; }
        .dash-items__group--warning span { color: #b7791f; }
        .dash-item { display: flex; align-items: center; gap: .75rem; padding: .55rem 1rem; border-top: 1px solid var(--border); color: var(--text); text-decoration: none; transition: background .12s ease; }
        .dash-item:hover { background: var(--surface-2); color: var(--text); }
        .dash-item__count { flex: none; min-width: 2.6rem; padding: .3rem .45rem; border-radius: .5rem; text-align: center; font-size: 1rem; font-weight: 700; line-height: 1.1; }
        .dash-item--danger .dash-item__count { background: rgba(211, 36, 43, .12); color: #c4262c; }
        .dash-item--warning .dash-item__count { background: rgba(224, 154, 27, .16); color: #b7791f; }
        .dash-item--primary .dash-item__count { background: rgba(37, 99, 235, .12); color: #2563eb; }
        .dash-item__icon { flex: none; color: var(--text-muted); }
        .dash-item__text { flex: 1; min-width: 0; font-size: .88rem; line-height: 1.3; }
        .dash-item__text small { display: block; color: var(--text-muted); font-size: .74rem; margin-top: .1rem; }
        .dash-item__go { flex: none; color: var(--text-muted); font-size: .8rem; }
        .dash-empty { display: flex; align-items: center; justify-content: center; gap: .5rem; padding: 2.2rem 1rem; color: var(--text-muted); }
        .dash-empty .bi { color: #16a34a; font-size: 1.2rem; }

        [data-theme="dark"] .dash-head__icon--red, [data-theme="dark"] .dash-item--danger .dash-item__count, [data-theme="dark"] .dash-items__group--danger span { color: #f2787d; }
        [data-theme="dark"] .dash-head__icon--amber, [data-theme="dark"] .dash-item--warning .dash-item__count, [data-theme="dark"] .dash-items__group--warning span { color: #f0b429; }
        [data-theme="dark"] .dash-head__icon--blue, [data-theme="dark"] .dash-item--primary .dash-item__count, [data-theme="dark"] .badge-blue { color: #7aa7ff; }
        [data-theme="dark"] .dash-head__icon--green { color: #4ade80; }
        [data-theme="dark"] .dash-head__icon--purple { color: #b794f6; }
    </style>
    <script>
        // Folded sections are hidden from the first paint; the script at the end of the page takes over and removes this.
        (function () {
            try {
                var names = JSON.parse(localStorage.getItem('siam.dashboard.collapsed')) || [];
                if (! names.length || ! window.CSS || ! CSS.escape) { return; }
                var style = document.createElement('style');
                style.id = 'dash-prefold';
                style.textContent = names.map(function (n) {
                    return '[data-dash-section="' + CSS.escape(String(n)) + '"] .dash-section__body { display: none; }';
                }).join('\n');
                document.head.appendChild(style);
            } catch (e) {}
        })();
    </script>
@endpush
@push('scripts')
    <script>
        (function () {
            // Each section folds away on a click of its heading, and stays folded on this computer.
            var KEY = 'siam.dashboard.collapsed';
            var TAB_KEY = 'siam.dashboard.tab';
            var read = function (key, fallback) { try { return JSON.parse(localStorage.getItem(key)) || fallback; } catch (e) { return fallback; } };
            var write = function (key, value) { try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) {} };
            var collapsed = read(KEY, []);

            document.querySelectorAll('[data-dash-section]').forEach(function (section) {
                var name = section.getAttribute('data-dash-section');
                var toggle = section.querySelector('.dash-head');
                var apply = function (closed) {
                    section.classList.toggle('is-collapsed', closed);
                    toggle.setAttribute('aria-expanded', closed ? 'false' : 'true');
                };

                apply(collapsed.indexOf(name) !== -1);
                var prefold = document.getElementById('dash-prefold');
                if (prefold) { prefold.remove(); }
                toggle.addEventListener('click', function () {
                    var closed = ! section.classList.contains('is-collapsed');
                    apply(closed);
                    collapsed = collapsed.filter(function (n) { return n !== name; });
                    if (closed) { collapsed.push(name); }
                    write(KEY, collapsed);
                });
            });

            // The Insights tab last opened opens again.
            var tabs = document.querySelector('[data-dash-tabs]');
            if (tabs && window.bootstrap) {
                var saved = read(TAB_KEY, null);
                var button = saved && tabs.querySelector('[data-bs-target="' + saved + '"]');
                if (button) { window.bootstrap.Tab.getOrCreateInstance(button).show(); }
                tabs.addEventListener('shown.bs.tab', function (event) { write(TAB_KEY, event.target.getAttribute('data-bs-target')); });
            }
        })();
    </script>
@endpush
