{{--
    Business growth: twelve months as columns, one measure at a time (Billing for Admin, Jobs booked), with the change
    month on month and quarter on quarter. Drawn on the server; hover or tab onto a column for its figure and change.
--}}
@php
    $nice = function (float $max): float {
        if ($max <= 0) {
            return 1;
        }
        $power = 10 ** floor(log10($max));
        foreach ([1, 2, 2.5, 5, 10] as $step) {
            if ($max <= $step * $power) {
                return $step * $power;
            }
        }

        return 10 * $power;
    };
    $delta = function (?float $change): array {
        if ($change === null) {
            return ['class' => 'flat', 'icon' => 'dash', 'text' => 'Not enough data'];
        }

        return $change > 0 ? ['class' => 'up', 'icon' => 'arrow-up-right', 'text' => '+' . $change . '%']
            : ($change < 0 ? ['class' => 'down', 'icon' => 'arrow-down-right', 'text' => $change . '%'] : ['class' => 'flat', 'icon' => 'dash', 'text' => '0%']);
    };
@endphp

<div class="card growth" data-growth>
    <div class="card-header flex-wrap gap-2">
        <h2><i class="bi bi-graph-up-arrow me-1"></i> Month by month, {{ $growth[array_key_first($growth)]['fy'] }} <small class="text-muted-2 fw-normal" style="font-size: .76rem;">April to March</small></h2>
        @if (count($growth) > 1)
            <div class="btn-group btn-group-sm" role="group" aria-label="Measure">
                @foreach ($growth as $key => $series)
                    <button type="button" class="btn btn-outline-secondary {{ $loop->first ? 'active' : '' }}" data-growth-show="{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">
                        {{ $series['label'] }}{{ $series['unit'] === 'inr' ? ' (₹)' : '' }}
                    </button>
                @endforeach
            </div>
        @endif
    </div>

    @foreach ($growth as $key => $series)
        @php
            $top = $nice(max(array_column($series['months'], 'value')));
            $axis = fn (float $v) => $series['unit'] === 'inr' ? '₹ ' . \App\Support\Format::compactMoney($v) : number_format($v, fmod($v, 1) ? 1 : 0);
            $empty = max(array_column($series['months'], 'value')) <= 0;
            $month = $delta($series['change']);
            $quarter = $delta($series['quarter_change']);
            $year = $delta($series['year_change']);
        @endphp
        <div class="card-body" data-growth-panel="{{ $key }}" @if (! $loop->first) hidden @endif>
            <div class="growth__stats">
                <div class="growth__stat">
                    <span class="growth__stat-label">{{ $series['last_month_name'] }} (last full month)</span>
                    <span class="growth__stat-value num">{{ $series['last_month'] }}</span>
                    <span class="growth__delta growth__delta--{{ $month['class'] }}"><i class="bi bi-{{ $month['icon'] }}"></i> {{ $month['text'] }} <small>vs the month before</small></span>
                </div>
                <div class="growth__stat">
                    <span class="growth__stat-label">Last 3 months</span>
                    <span class="growth__delta growth__delta--{{ $quarter['class'] }} growth__delta--big"><i class="bi bi-{{ $quarter['icon'] }}"></i> {{ $quarter['text'] }}</span>
                    <small class="text-muted-2">vs the 3 months before</small>
                </div>
                <div class="growth__stat">
                    <span class="growth__stat-label">This month so far</span>
                    <span class="growth__stat-value num">{{ $series['so_far'] }}</span>
                </div>
                <div class="growth__stat">
                    <span class="growth__stat-label">{{ $series['fy'] }} so far</span>
                    <span class="growth__stat-value num">{{ $series['year_total'] }}</span>
                    @if ($series['year_months'])
                        <span class="growth__delta growth__delta--{{ $year['class'] }}"><i class="bi bi-{{ $year['icon'] }}"></i> {{ $year['text'] }} <small>vs {{ $series['year_months'] }} last year</small></span>
                    @endif
                </div>
            </div>

            @if ($empty)
                <div class="dash-empty"><i class="bi bi-info-circle"></i><span>No {{ $series['unit'] === 'inr' ? 'bills issued' : 'jobs booked' }} in {{ $series['fy'] }} yet. The chart fills in as they come.</span></div>
            @else
            <div class="growth__chart" role="img" aria-label="{{ $series['label'] }} by month, {{ $series['fy'] }}: {{ collect($series['months'])->reject(fn ($m) => $m['future'])->map(fn ($m) => $m['full'] . ' ' . $m['text'])->implode(', ') }}">
                <div class="growth__grid" aria-hidden="true">
                    @foreach ([1, 0.5, 0] as $share)
                        <div class="growth__gridline" style="bottom: {{ $share * 100 }}%"><span>{{ $axis($top * $share) }}</span></div>
                    @endforeach
                </div>
                <div class="growth__cols">
                    @foreach ($series['months'] as $m)
                        @php $d = $delta($m['change']); @endphp
                        <div class="growth__col {{ $m['current'] ? 'is-current' : '' }} {{ $m['future'] ? 'is-future' : '' }}" @if (! $m['future']) tabindex="0" @endif>
                            <div class="growth__bar-wrap">
                                @if ($m['value'] > 0)
                                    <div class="growth__bar" style="height: {{ max(1.5, $m['value'] / $top * 100) }}%"></div>
                                @endif
                            </div>
                            <span class="growth__x">{{ $m['label'] }}@if ($m['label'] === 'Jan' || $loop->first)<small>'{{ $m['year'] }}</small>@endif</span>
                            @unless ($m['future'])
                            <div class="growth__tip" role="tooltip">
                                <strong>{{ $m['full'] }}{{ $m['current'] ? ' (so far)' : '' }}</strong>
                                <span class="num">{{ $m['text'] }}</span>
                                @if ($m['change'] !== null && ! $m['current'])
                                    <span class="growth__delta growth__delta--{{ $d['class'] }}"><i class="bi bi-{{ $d['icon'] }}"></i> {{ $d['text'] }} vs month before</span>
                                @endif
                            </div>
                            @endunless
                        </div>
                    @endforeach
                </div>
            </div>
            <p class="growth__note"><span class="growth__key"></span> Complete month <span class="growth__key growth__key--current"></span> This month, still running &middot; Months still to come are left empty &middot; Point at a column for its figure</p>
            @endif
        </div>
    @endforeach
</div>

@once
    @push('styles')
        <style>
            .growth { --g-bar: #2a78d6; --g-bar-current: #9ec5f4; --g-up: #15803d; --g-down: #c4262c; }
            [data-theme="dark"] .growth { --g-bar: #3987e5; --g-bar-current: #1c5cab; --g-up: #4ade80; --g-down: #f2787d; }
            .growth__stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem 1.25rem; margin-bottom: 1.25rem; }
            .growth__stat { display: flex; flex-direction: column; gap: .15rem; min-width: 0; }
            .growth__stat-label { color: var(--text-muted); font-size: .72rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; }
            .growth__stat-value { font-size: 1.35rem; font-weight: 700; line-height: 1.2; color: var(--text); }
            .growth__delta { display: inline-flex; align-items: center; gap: .25rem; font-size: .8rem; font-weight: 650; }
            .growth__delta small { font-weight: 400; color: var(--text-muted); }
            .growth__delta--big { font-size: 1.35rem; line-height: 1.2; }
            .growth__delta--up { color: var(--g-up); }
            .growth__delta--down { color: var(--g-down); }
            .growth__delta--flat { color: var(--text-muted); }

            .growth__chart { position: relative; height: 240px; margin-left: 3.6rem; }
            .growth__grid { position: absolute; inset: 0 0 1.6rem 0; pointer-events: none; }
            .growth__gridline { position: absolute; left: 0; right: 0; border-top: 1px dashed var(--border); }
            .growth__gridline:last-child { border-top-style: solid; }
            .growth__gridline span { position: absolute; right: calc(100% + .45rem); top: -.55rem; font-size: .7rem; color: var(--text-muted); white-space: nowrap; }
            .growth__cols { position: absolute; inset: 0; display: flex; gap: 2px; }
            .growth__col { position: relative; flex: 1; display: flex; flex-direction: column; outline: none; cursor: default; }
            .growth__bar-wrap { flex: 1; display: flex; align-items: flex-end; justify-content: center; border-radius: 4px 4px 0 0; }
            .growth__col:hover .growth__bar-wrap, .growth__col:focus-visible .growth__bar-wrap { background: var(--surface-2); }
            .growth__bar { width: min(60%, 2.6rem); background: var(--g-bar); border-radius: 4px 4px 0 0; }
            .growth__col.is-current .growth__bar { background: var(--g-bar-current); }
            .growth__x { height: 1.6rem; padding-top: .35rem; text-align: center; font-size: .72rem; color: var(--text-muted); white-space: nowrap; }
            .growth__x small { margin-left: 1px; opacity: .8; }
            .growth__col.is-current .growth__x { color: var(--text); font-weight: 650; }
            .growth__col.is-future .growth__x { opacity: .45; }
            .growth__col.is-future:hover .growth__bar-wrap { background: none; }
            .growth__tip { position: absolute; top: .25rem; left: 50%; transform: translateX(-50%); z-index: 5; display: none; flex-direction: column; gap: .1rem; min-width: 9.5rem; padding: .5rem .65rem; border: 1px solid var(--border); border-radius: .5rem; background: var(--surface); box-shadow: var(--shadow); font-size: .78rem; white-space: nowrap; color: var(--text); }
            .growth__col:first-child .growth__tip { left: 0; transform: none; }
            .growth__col:last-child .growth__tip { left: auto; right: 0; transform: none; }
            .growth__col:hover .growth__tip, .growth__col:focus-visible .growth__tip { display: flex; }
            .growth__note { margin: .75rem 0 0; font-size: .74rem; color: var(--text-muted); display: flex; align-items: center; gap: .35rem; flex-wrap: wrap; }
            .growth__key { display: inline-block; width: .7rem; height: .7rem; border-radius: 2px; background: var(--g-bar); }
            .growth__key--current { background: var(--g-bar-current); margin-left: .5rem; }

            @media (max-width: 767.98px) {
                .growth__stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
                .growth__chart { height: 200px; margin-left: 3rem; }
                .growth__x small { display: none; }
            }
        </style>
    @endpush
    @push('scripts')
        <script>
            (function () {
                // The measure buttons swap the panel shown; the choice is remembered on this computer.
                var KEY = 'siam.dashboard.growth';
                document.querySelectorAll('[data-growth]').forEach(function (card) {
                    var buttons = card.querySelectorAll('[data-growth-show]');
                    var show = function (key) {
                        var found = false;
                        card.querySelectorAll('[data-growth-panel]').forEach(function (panel) {
                            var on = panel.getAttribute('data-growth-panel') === key;
                            panel.hidden = ! on;
                            found = found || on;
                        });
                        buttons.forEach(function (b) {
                            var on = b.getAttribute('data-growth-show') === key;
                            b.classList.toggle('active', on);
                            b.setAttribute('aria-pressed', on ? 'true' : 'false');
                        });
                        return found;
                    };
                    try { var saved = localStorage.getItem(KEY); if (saved && ! card.querySelector('[data-growth-show="' + saved + '"]')) { saved = null; } if (saved) { show(saved); } } catch (e) {}
                    buttons.forEach(function (b) {
                        b.addEventListener('click', function () {
                            var key = b.getAttribute('data-growth-show');
                            show(key);
                            try { localStorage.setItem(KEY, key); } catch (e) {}
                        });
                    });
                });
            })();
        </script>
    @endpush
@endonce
