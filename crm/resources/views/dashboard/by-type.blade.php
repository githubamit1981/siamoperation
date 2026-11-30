{{-- One card per mode: open jobs by direction and stage, this week's movement, and the mode's own checks --}}
<div class="row g-3">
    @foreach ($byType as $card)
        <div class="{{ count($byType) === 1 ? 'col-12' : 'col-xl-6' }}">
            <div class="card h-100 type-card type-card--{{ $card['mode'] }}">
                <div class="card-header">
                    <h2 class="d-flex align-items-center gap-2"><span class="type-card__icon"><i class="bi bi-{{ $card['icon'] }}"></i></span> {{ $card['label'] }}</h2>
                    <a href="{{ $card['href'] }}" class="btn btn-sm btn-outline-secondary">Open jobs <i class="bi bi-arrow-right ms-1"></i></a>
                </div>
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-end gap-3 mb-3">
                        <a href="{{ $card['href'] }}" class="type-card__big text-decoration-none">
                            <span class="num">{{ number_format($card['open']) }}</span>
                            <small>open {{ \Illuminate\Support\Str::plural('job', $card['open']) }}</small>
                        </a>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach ($card['directions'] as $dir)
                                <a href="{{ $dir['href'] }}" class="badge-soft badge-blue text-decoration-none" style="font-size: .8rem; padding: .35rem .6rem;">{{ $dir['label'] }} <strong class="num ms-1">{{ $dir['count'] }}</strong></a>
                            @endforeach
                        </div>
                        <span class="text-muted-2 ms-auto" style="font-size: .78rem;">{{ number_format($card['year']) }} booked this financial year</span>
                    </div>

                    <div class="type-card__stages mb-3">
                        @foreach ($card['stages'] as $stage)
                            <a href="{{ $stage['href'] }}" class="type-card__stage {{ $stage['count'] ? 'is-' . $stage['tone'] : 'is-empty' }}">
                                <strong class="num">{{ $stage['count'] }}</strong>
                                <span>{{ $stage['label'] }}</span>
                            </a>
                        @endforeach
                    </div>

                    <ul class="type-card__checks list-unstyled mb-0">
                        @foreach ($card['checks'] as $check)
                            <li class="{{ $check['count'] ? '' : 'is-zero' }}">
                                <i class="bi bi-{{ $check['icon'] }} text-{{ ['red' => 'danger', 'amber' => 'warning', 'green' => 'success', 'blue' => 'primary'][$check['tone']] ?? 'secondary' }}"></i>
                                <span>{{ $check['label'] }}</span>
                                <strong class="num">{{ $check['count'] }}</strong>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endforeach
</div>

@once
    @push('styles')
        <style>
            /* One colour per type, so road, sea, air and rail are told apart at a glance. */
            .type-card { --type: #64748b; --type-soft: rgba(100, 116, 139, .12); border-top: 4px solid var(--type); }
            .type-card--road { --type: #ea580c; --type-soft: rgba(234, 88, 12, .12); }
            .type-card--sea { --type: #0369a1; --type-soft: rgba(3, 105, 161, .12); }
            .type-card--air { --type: #7c3aed; --type-soft: rgba(124, 58, 237, .12); }
            .type-card--rail { --type: #15803d; --type-soft: rgba(21, 128, 61, .12); }
            .type-card .card-header { background: var(--type-soft); }
            .type-card .card-header h2 { color: var(--type); }
            .type-card__icon { display: inline-flex; align-items: center; justify-content: center; width: 1.9rem; height: 1.9rem; border-radius: 50%; background: var(--type); color: #fff; font-size: .95rem; }
            .type-card__big span { color: var(--type); }
            [data-theme="dark"] .type-card .card-header h2 { filter: brightness(1.6); }
            .type-card__big { display: flex; align-items: baseline; gap: .4rem; color: inherit; }
            .type-card__big span { font-size: 2rem; font-weight: 700; line-height: 1; }
            .type-card__big small { color: var(--bs-secondary-color); font-size: .85rem; }
            .type-card__stages { display: grid; grid-template-columns: repeat(5, 1fr); gap: .4rem; }
            .type-card__stage { display: flex; flex-direction: column; align-items: center; padding: .45rem .25rem; border-radius: .5rem; background: var(--bs-tertiary-bg, #f4f6fa); color: inherit; text-decoration: none; border-top: 3px solid #9aa5b8; }
            .type-card__stage strong { font-size: 1.1rem; }
            .type-card__stage span { font-size: .72rem; color: var(--bs-secondary-color); text-align: center; }
            .type-card__stage.is-empty { opacity: .55; border-top-color: transparent; }
            .type-card__stage.is-blue { border-top-color: #2f6fed; } .type-card__stage.is-green { border-top-color: #1f9d55; }
            .type-card__stage.is-amber { border-top-color: #e0a100; } .type-card__stage.is-red { border-top-color: #d63939; }
            .type-card__stage.is-purple { border-top-color: #7c4dff; } .type-card__stage.is-grey { border-top-color: #9aa5b8; }
            .type-card__stage:hover { background: var(--bs-secondary-bg, #e9edf5); }
            .type-card__checks { display: grid; grid-template-columns: 1fr 1fr; gap: .35rem 1rem; font-size: .84rem; }
            .type-card__checks li { display: flex; align-items: center; gap: .45rem; }
            .type-card__checks li strong { margin-left: auto; }
            .type-card__checks li.is-zero { color: var(--bs-secondary-color); }
            .type-card__checks li.is-zero i { opacity: .45; }
            @media (max-width: 575.98px) { .type-card__stages { grid-template-columns: repeat(3, 1fr); } .type-card__checks { grid-template-columns: 1fr; } }
        </style>
    @endpush
@endonce
