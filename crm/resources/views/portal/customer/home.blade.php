@extends('layouts.portal')

@section('title', 'Dashboard')

@section('content')
    @include('portal.customer._portal-styles')

    @php
        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
        $shipments = $live->isNotEmpty() ? $live : $recentJobs;
    @endphp

    {{-- welcome, with tracking right at hand --}}
    <div class="db-hero mb-4">
        <svg class="db-hero__art" viewBox="0 0 420 200" aria-hidden="true">
            <path d="M0 170 H420" stroke="#ffffff" stroke-opacity=".15" stroke-width="2"/>
            <g fill="#ffffff" fill-opacity=".10">
                <rect x="250" y="70" width="40" height="24"/><rect x="292" y="70" width="40" height="24"/><rect x="334" y="70" width="40" height="24"/>
                <rect x="271" y="44" width="40" height="24"/><rect x="313" y="44" width="40" height="24"/>
                <rect x="250" y="96" width="40" height="24"/><rect x="292" y="96" width="40" height="24"/><rect x="334" y="96" width="40" height="24"/><rect x="376" y="96" width="40" height="24"/>
            </g>
            <g fill="#f28c28" fill-opacity=".85"><rect x="292" y="70" width="40" height="24"/><rect x="250" y="96" width="40" height="24"/></g>
            <path d="M120 120 H400 L380 160 H140 Z" fill="#ffffff" fill-opacity=".14"/>
            <path d="M230 20 V120 M215 20 H300 M230 40 L300 20" stroke="#ffffff" stroke-opacity=".2" stroke-width="4" fill="none"/>
        </svg>
        <h1>{{ $greeting }}, {{ explode(' ', auth()->user()->name)[0] }}</h1>
        <p>{{ auth()->user()->customer?->name }} &middot; your shipments, documents and invoices with {{ $company?->name ?? 'Example Logistics' }}.</p>
        <form method="GET" action="{{ route('portal.track') }}" class="db-hero__track">
            <input type="search" name="q" placeholder="Track by job, LR, truck / container, order, SB or BE no" aria-label="Track a shipment">
            <button type="submit"><i class="bi bi-geo-alt me-1"></i> Track</button>
        </form>
    </div>

    {{-- at a glance --}}
    <div class="row g-3 mb-4">
        @foreach ([
            ['Open shipments', $openJobs, 'box-seam', 'navy', route('portal.jobs', ['show' => 'open'])],
            ['On the move', $vehiclesMoving, 'truck', 'teal', route('portal.track')],
            ['Behind schedule', $delayedCount, 'hourglass-split', $delayedCount ? 'red' : 'green', route('portal.reports.status')],
            ['Delivered this month', $deliveredThisMonth, 'flag', 'green', route('portal.reports.performance')],
        ] as [$label, $value, $icon, $tone, $href])
            <div class="col-6 col-xl-3">
                <a href="{{ $href }}" class="db-stat"><span class="db-stat__icon tone-{{ $tone }}"><i class="bi bi-{{ $icon }}"></i></span>
                    <span><span class="db-stat__value num d-block">{{ $value }}</span><span class="db-stat__label">{{ $label }}</span></span></a>
            </div>
        @endforeach
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            @if ($actions->isNotEmpty())
                <div class="card mb-4">
                    <div class="card-header"><h2><i class="bi bi-bell me-1" style="color:#f28c28;"></i> Needs your attention</h2></div>
                    @foreach ($actions as $action)
                        @php $tone = ['danger' => 'red', 'warning' => 'orange', 'info' => 'teal'][$action['tone']] ?? 'navy'; @endphp
                        <a href="{{ $action['href'] }}" class="db-action"><span class="db-action__icon tone-{{ $tone }}"><i class="bi bi-{{ $action['icon'] }}"></i></span><span class="flex-grow-1">{{ $action['text'] }}</span><i class="bi bi-chevron-right text-muted"></i></a>
                    @endforeach
                </div>
            @endif

            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0" style="color:#0b2a4a;"><i class="bi bi-{{ $live->isNotEmpty() ? 'broadcast' : 'clock-history' }} me-1" style="color:#0e7c86;"></i> {{ $live->isNotEmpty() ? 'Live shipments' : 'Recent shipments' }}</h2>
                <a href="{{ route('portal.jobs') }}" style="font-size:.84rem;">All shipments <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="row g-3">
                @forelse ($shipments as $job)
                    <div class="col-md-6">@include('portal.customer._shipment-card', ['job' => $job])</div>
                @empty
                    <div class="col-12"><div class="card"><div class="card-body text-center py-5">
                        <i class="bi bi-box-seam fs-2 text-muted"></i>
                        <p class="mt-2 mb-2 fw-semibold">No shipments yet.</p>
                        <a href="{{ route('portal.requests') }}" class="btn btn-accent btn-sm"><i class="bi bi-plus-lg me-1"></i> Book your first shipment</a>
                    </div></div></div>
                @endforelse
            </div>
        </div>

        <div class="col-xl-4">
            {{-- the account --}}
            <div class="card mb-4">
                <div class="card-header"><h2><i class="bi bi-wallet2 me-1" style="color:#0e7c86;"></i> Your account</h2><a href="{{ route('portal.statement') }}" style="font-size:.8rem;">Statement</a></div>
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-end">
                        <div><div class="db-stat__label">Outstanding</div><div class="db-stat__value num">₹ {{ \App\Support\Format::money($outstanding) }}</div></div>
                        @if ($overdueAmount > 0)<span class="pp-chip pp-chip--red">₹ {{ \App\Support\Format::compactMoney($overdueAmount) }} overdue</span>
                        @elseif ($outstanding > 0)<span class="pp-chip pp-chip--orange">Not yet due</span>
                        @else<span class="pp-chip pp-chip--green">All paid</span>@endif
                    </div>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($recentInvoices as $invoice)
                        <a data-download class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" href="{{ route('portal.invoices.pdf', $invoice->id) }}">
                            <span><span class="num fw-semibold">{{ $invoice->invoice_no }}</span><span class="d-block text-muted-2" style="font-size:.74rem;">₹ {{ \App\Support\Format::money($invoice->grand_total_inr) }} &middot; {{ ucfirst(str_replace('_', ' ', $invoice->status)) }}</span></span>
                            <i class="bi bi-file-earmark-pdf" style="color:#d14b3d;"></i>
                        </a>
                    @empty
                        <div class="list-group-item text-muted-2" style="font-size:.86rem;">No invoices yet.</div>
                    @endforelse
                </div>
            </div>

            @if ($quotationsWaiting)
                <a href="{{ route('portal.quotations', ['show' => 'waiting']) }}" class="db-stat mb-4" style="height:auto; border-color:#f3c48f; background:#fff8ef;">
                    <span class="db-stat__icon tone-orange"><i class="bi bi-file-earmark-text"></i></span>
                    <span><span class="db-stat__value num d-block">{{ $quotationsWaiting }}</span><span class="db-stat__label">{{ \Illuminate\Support\Str::plural('Quotation', $quotationsWaiting) }} waiting for your answer</span></span>
                    <i class="bi bi-chevron-right ms-auto text-muted"></i>
                </a>
            @endif

            {{-- quick downloads --}}
            <div class="card mb-4">
                <div class="card-header"><h2><i class="bi bi-download me-1" style="color:#0e7c86;"></i> Latest LRs</h2></div>
                <div class="list-group list-group-flush">
                    @forelse ($latestLrs as $lr)
                        <a data-download class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" href="{{ route('portal.lr.pdf', $lr->id) }}">
                            <span><span class="num fw-semibold">LR {{ $lr->lr_no }}</span><span class="d-block text-muted-2" style="font-size:.74rem;">{{ $lr->vehicle_no }} &middot; {{ $lr->lr_date?->format('d M Y') }}</span></span>
                            <i class="bi bi-file-earmark-arrow-down"></i>
                        </a>
                    @empty
                        <div class="list-group-item text-muted-2" style="font-size:.86rem;">No LRs yet.</div>
                    @endforelse
                </div>
            </div>

            {{-- help --}}
            <div class="card" style="background: linear-gradient(135deg, #e4f3f5, #ffffff);">
                <div class="card-body">
                    <h2 class="h6 fw-bold" style="color:#0b2a4a;"><i class="bi bi-headset me-1" style="color:#0e7c86;"></i> Need help?</h2>
                    @if ($manager)
                        <div class="d-flex align-items-center gap-3 mb-3 p-2 rounded-3" style="background:#fff; border:1px solid #dfe8ed;">
                            <span class="db-stat__icon tone-navy" style="width:42px;height:42px;font-weight:800;font-size:.95rem;">{{ $manager->initials() }}</span>
                            <div style="font-size:.82rem; line-height:1.35;">
                                <div class="text-muted-2" style="font-size:.7rem; text-transform:uppercase; letter-spacing:.06em;">Your account manager</div>
                                <div class="fw-bold" style="color:#0b2a4a;">{{ $manager->name }}</div>
                                @if ($manager->designation)<div class="text-muted-2">{{ $manager->designation->name }}</div>@endif
                                @if ($manager->phone)<div><i class="bi bi-telephone me-1" style="color:#0e7c86;"></i><a href="tel:{{ preg_replace('/[^0-9+]/', '', $manager->phone) }}">{{ $manager->phone }}</a></div>@endif
                                @if ($manager->email)<div><i class="bi bi-envelope me-1" style="color:#0e7c86;"></i><a href="mailto:{{ $manager->email }}">{{ $manager->email }}</a></div>@endif
                            </div>
                        </div>
                    @endif
                    <p class="text-muted-2 mb-3" style="font-size:.84rem;">Ask about a shipment, report a shortage or damage, or request a booking.</p>
                    <div class="d-flex gap-2 flex-wrap mb-3">
                        <a href="{{ route('portal.queries.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-chat-dots me-1"></i> Ask us</a>
                        <a href="{{ route('portal.requests') }}" class="btn btn-accent btn-sm"><i class="bi bi-plus-lg me-1"></i> Book a shipment</a>
                    </div>
                    <div style="font-size:.82rem;">
                        @if ($company?->phone)<div><i class="bi bi-telephone me-1" style="color:#0e7c86;"></i>{{ trim(explode(',', $company->phone)[0]) }}</div>@endif
                        @if ($company?->email)<div><i class="bi bi-envelope me-1" style="color:#0e7c86;"></i><a href="mailto:{{ $company->email }}">{{ $company->email }}</a></div>@endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
