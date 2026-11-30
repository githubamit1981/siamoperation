@extends('layouts.app')

@section('title', 'Master data')

@php
    // One icon per group, so each card reads at a glance.
    $groupIcons = [
        'Parties' => 'people',
        'Fleet' => 'truck',
        'Rates' => 'cash-stack',
        'Finance' => 'receipt',
        'Operations' => 'signpost-split',
        'Reference' => 'globe2',
        'Company' => 'building-gear',
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Master data</h1>
            <p>The reference records every job, cost sheet and invoice depends on. Changes are audited.</p>
        </div>

        <div class="d-flex gap-2 align-items-center flex-wrap">
        @if ($canImportAny)
            <a href="{{ route('imports.index') }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1"></i> Import from Excel</a>
        @endif
        <label class="master-search" for="master-search">
            <i class="bi bi-search"></i>
            <input id="master-search" type="search" class="form-control" placeholder="Find a master…"
                   autocomplete="off" aria-label="Find a master">
        </label>
        </div>
    </div>

    {{-- Sea / Air / Rail master bills: shipments, not reference data, so they get their own area above the masters. --}}
    @if ($masterBills)
        @php
            $billIcons = ['sea' => 'water', 'air' => 'airplane', 'rail' => 'train-freight-front'];
            $billNames = ['sea' =>'Sea master bills (MBL)', 'air' => 'Air master bills (MAWB)', 'rail' => 'Rail master bills'];
            $billHints = [
                'sea' => 'Master Bill of Lading and the house jobs shipped under it',
                'air' => 'Master Air Waybill and the house jobs flown under it',
                'rail' => 'Rail master and the house jobs moving under it',
            ];
        @endphp
        <section class="card master-group master-bills mb-4" data-master-group aria-labelledby="group-master-bills">
            <div class="card-header">
                <div class="d-flex align-items-center gap-2">
                    <span class="master-group__icon master-bills__icon"><i class="bi bi-diagram-3"></i></span>
                    <div>
                        <h2 id="group-master-bills">Sea / Air / Rail &middot; Master Bills</h2>
                        <span class="master-group__meta">Consolidations: one carrier bill (MBL / MAWB) with several house jobs under it</span>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="master-group__meta">{{ number_format(collect($masterBills)->sum('total')) }} records</span>
                    <a href="{{ route('master-shipments.index') }}" class="btn btn-sm btn-outline-secondary">View all</a>
                    @can('jobs.create')
                        <a href="{{ route('master-shipments.create') }}" class="btn btn-sm btn-accent"><i class="bi bi-plus-lg me-1"></i> New master bill</a>
                    @endcan
                </div>
            </div>

            {{-- What a master bill is and how it works, for staff who have not used one before. --}}
            <div class="master-bills__about">
                <p>
                    A <strong>master bill</strong> is the carrier's own document for one movement of cargo: the shipping line's
                    <strong>MBL</strong> (Master Bill of Lading), the airline's <strong>MAWB</strong> (Master Air Waybill) or the
                    railway's master receipt. When the cargo of several shippers travels together in one container, flight or rake
                    (a consolidation), the carrier issues one master bill to us, and each shipper's own job is a <strong>house</strong>
                    under it.
                </p>
                <ul>
                    <li><strong>Enter once:</strong> create the master with its number, carrier, vessel or flight, voyage, ports of loading
                        and discharge, cut-off, ETD and ETA.</li>
                    <li><strong>Add the house jobs:</strong> each job put under the master takes these details from it. Change the
                        master later and every house job under it is updated, so the dates are corrected in one place.</li>
                    <li><strong>One movement:</strong> the house jobs must be the same mode (sea, air or rail) and direction (all exports or all
                        imports), between the same ports.</li>
                    <li><strong>Each house stays its own job:</strong> its own customer, documents, costs and invoice. The master shows the total
                        houses, packages, weight and volume it carries.</li>
                    <li><strong>Taking a job off</strong> the master only removes the link; the job keeps the details it was given.</li>
                </ul>
            </div>

            <div class="master-bills__rows">
                @foreach ($masterBills as $mode => $bill)
                    <div class="master-row" data-master="{{ strtolower($billNames[$mode] . ' ' . $billHints[$mode] . ' master bill mbl mawb consolidation sea air rail') }}">
                        <a href="{{ route('master-shipments.index', ['mode' => $mode]) }}" class="master-row__main">
                            <span class="master-row__icon master-bills__mode master-bills__mode--{{ $mode }}"><i class="bi bi-{{ $billIcons[$mode] }}"></i></span>
                            <span class="master-row__text">
                                <span class="master-row__name">{{ $billNames[$mode] }}</span>
                                <span class="master-row__desc">{{ $billHints[$mode] }}</span>
                            </span>
                            <span class="master-row__meta">
                                <span class="master-row__count num">{{ number_format($bill['total']) }}</span>
                                @if ($bill['open'] > 0)
                                    <span class="master-row__tag">{{ number_format($bill['open']) }} open</span>
                                @endif
                            </span>
                        </a>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if (! empty($groups))
    {{-- Data health at a glance --}}
    <div class="card master-summary mb-4">
        <div class="master-summary__item">
            <div class="master-summary__value num">{{ number_format($summary['masters']) }}</div>
            <div class="master-summary__label">Masters</div>
        </div>
        <div class="master-summary__item">
            <div class="master-summary__value num">{{ number_format($summary['records']) }}</div>
            <div class="master-summary__label">Records</div>
        </div>
        <div class="master-summary__item">
            <div class="master-summary__value num {{ $summary['empty'] > 0 ? 'is-warn' : '' }}">{{ number_format($summary['empty']) }}</div>
            <div class="master-summary__label">Empty masters</div>
        </div>
        <div class="master-summary__item">
            <div class="master-summary__value num">{{ number_format($summary['inactive']) }}</div>
            <div class="master-summary__label">Inactive records</div>
        </div>
    </div>

    <div class="master-grid">
        @foreach ($groups as $group => $masters)
            <section class="card master-group" data-master-group aria-labelledby="group-{{ \Illuminate\Support\Str::slug($group) }}">
                <div class="card-header">
                    <div class="d-flex align-items-center gap-2">
                        <span class="master-group__icon"><i class="bi bi-{{ $groupIcons[$group] ?? 'collection' }}"></i></span>
                        <h2 id="group-{{ \Illuminate\Support\Str::slug($group) }}">{{ $group }}</h2>
                    </div>
                    <span class="master-group__meta">
                        {{ count($masters) }} {{ \Illuminate\Support\Str::plural('master', count($masters)) }}
                        &middot; {{ number_format(collect($masters)->sum('count')) }} records
                    </span>
                </div>

                <div>
                    @foreach ($masters as $key => $master)
                        <div class="master-row" data-master="{{ strtolower($master['label'] . ' ' . ($master['description'] ?? '') . ' ' . $group) }}">
                            <a href="{{ route('masters.list', $key) }}" class="master-row__main">
                                <span class="master-row__icon"><i class="bi bi-{{ $master['icon'] }}"></i></span>
                                <span class="master-row__text">
                                    <span class="master-row__name">{{ $master['label'] }}</span>
                                    @if (! empty($master['description']))
                                        <span class="master-row__desc">{{ $master['description'] }}</span>
                                    @endif
                                </span>
                                <span class="master-row__meta">
                                    <span class="master-row__count num">{{ number_format($master['count']) }}</span>
                                    @if ($master['count'] === 0)
                                        <span class="master-row__tag master-row__tag--empty">Empty</span>
                                    @elseif ($master['inactive'] > 0)
                                        <span class="master-row__tag">{{ number_format($master['inactive']) }} inactive</span>
                                    @endif
                                </span>
                            </a>
                            @can($master['permission'] . '.create')
                                <a href="{{ route('masters.create', $key) }}" class="master-row__add"
                                   title="Add {{ strtolower($master['singular']) }}" aria-label="Add {{ strtolower($master['singular']) }}">
                                    <i class="bi bi-plus-lg"></i>
                                </a>
                            @endcan
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
    @endif

    <div id="master-none" class="card" hidden>
        <div class="card-body text-center text-muted-2 py-5">
            <i class="bi bi-search" style="font-size: 1.6rem;"></i>
            <div class="mt-2">No master matches your search.</div>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        /* The Sea / Air / Rail master bills area: set apart from the reference masters by a coloured edge, one colour per mode. */
        .master-bills { border-left: 4px solid #0369a1; }
        .master-bills__icon { background: #0369a1; }
        .master-bills__about { padding: .85rem 1.1rem .4rem; border-bottom: 1px solid var(--border); font-size: .84rem; color: var(--text-muted); line-height: 1.5; }
        .master-bills__about p { margin-bottom: .5rem; }
        .master-bills__about ul { margin-bottom: .45rem; padding-left: 1.1rem; }
        .master-bills__about li { margin-bottom: .2rem; }
        .master-bills__about strong { color: var(--text); font-weight: 650; }
        .master-bills__rows { display: grid; grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); }
        .master-bills .master-row__icon.master-bills__mode { color: #fff; }
        .master-bills__mode--sea { background: #0369a1 !important; }
        .master-bills__mode--air { background: #7c3aed !important; }
        .master-bills__mode--rail { background: #15803d !important; }
    </style>
@endpush

@push('scripts')
    <script>
        // Filter the masters as the user types; Enter opens the first match.
        (function () {
            const input = document.getElementById('master-search');
            if (!input) return;

            const rows = [...document.querySelectorAll('[data-master]')];
            const groups = [...document.querySelectorAll('[data-master-group]')];
            const none = document.getElementById('master-none');

            function apply() {
                const q = input.value.trim().toLowerCase();
                let shown = 0;

                rows.forEach((row) => {
                    const match = !q || row.dataset.master.includes(q);
                    row.hidden = !match;
                    if (match) shown++;
                });

                groups.forEach((group) => {
                    group.hidden = group.querySelectorAll('[data-master]:not([hidden])').length === 0;
                });

                none.hidden = shown !== 0;
            }

            input.addEventListener('input', apply);
            input.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter') return;
                const first = document.querySelector('[data-master]:not([hidden]) .master-row__main');
                if (first) window.location.href = first.href;
            });
        })();
    </script>
@endpush
