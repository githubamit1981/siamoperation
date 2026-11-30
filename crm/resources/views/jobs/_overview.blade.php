{{-- The top of the job page for the staff working it (App\Services\Jobs\JobOverview): where the job is in its life, one short
     strip whose parts open their tab, and the next things to do, gathered from every tab. --}}
@php
    $box = $overview['boxes'];
    $openTab = fn (string $tab) => "data-open-tab=\"#{$tab}\" role=\"button\" tabindex=\"0\"";
@endphp

{{-- The job's life: Confirmed → In transit → Delivered → Documents → Billing → Billed → Closed --}}
@if ($job->status === 'cancelled')
    <div class="alert alert-danger mb-3"><i class="bi bi-x-octagon me-1" aria-hidden="true"></i> This job is cancelled.</div>
@else
    <ol class="job-stepper mb-3" aria-label="Where the job is">
        @if ($job->status === 'draft')
            <li class="current"><span class="dot" aria-hidden="true"></span><span class="lbl">Draft</span></li>
        @endif
        @foreach ($overview['stages'] as $stage)
            <li class="{{ $stage['state'] }}" @if ($stage['state'] === 'current') aria-current="step" @endif>
                <span class="dot" aria-hidden="true">@if ($stage['state'] === 'done')<i class="bi bi-check-lg"></i>@endif</span>
                <span class="lbl">{{ $stage['label'] }}</span>
            </li>
        @endforeach
    </ol>
@endif

{{-- One short strip: each part opens its tab, where the full figures are. --}}
<div class="card mb-3 job-strip">
    <div class="d-flex flex-wrap">
        <div class="job-strip__part job-box" {!! $openTab('tab-vehicles') !!} title="Open the {{ strtolower(\App\Support\UnitLabels::title($job->operation_type, true)) }}">
            <span class="job-strip__label">{{ \App\Support\UnitLabels::title($job->operation_type, true) }}</span>
            <strong class="num">{{ $box['units']['count'] }}</strong>
            <span class="job-strip__meta">
                @if ($box['units']['count'])
                    {{ collect(['road' => 'on the road', 'plant' => $job->operation_type === 'road' ? 'at plant' : 'not moved yet', 'delivered' => 'delivered'])
                        ->filter(fn ($l, $k) => $box['units'][$k] > 0)->map(fn ($l, $k) => $box['units'][$k] . ' ' . $l)->implode(' · ') ?: 'none moving yet' }}
                @else
                    none added yet
                @endif
            </span>
        </div>
        <div class="job-strip__part job-box" {!! $openTab('tab-vehicles') !!} title="Open the milestones">
            <span class="job-strip__label">Progress</span>
            <strong class="num">{{ $box['progress']['percent'] }}%</strong>
            <span class="job-strip__meta {{ $box['progress']['overdue'] ? 'text-danger' : '' }}">
                @if ($box['progress']['next'])
                    Next: {{ $box['progress']['next'] }}@if ($box['progress']['due']) · {{ $box['progress']['overdue'] ? 'was due' : 'due' }} @shortdate($box['progress']['due'])@endif
                @else
                    All milestones recorded
                @endif
            </span>
        </div>
        @if (isset($box['money']))
            <div class="job-strip__part job-box" {!! $openTab('tab-money') !!} title="Open Sell &amp; Invoices">
                <span class="job-strip__label">Sell · margin <span class="fw-normal">(before GST)</span></span>
                <strong class="num">{{ $box['money']['sell'] !== null ? '₹ ' . \App\Support\Format::compactMoney($box['money']['sell']) : '—' }}</strong>
                <span class="job-strip__meta {{ ($box['money']['margin'] ?? 0) < 0 ? 'text-danger' : '' }}">
                    @if ($box['money']['sell'] !== null)
                        margin {{ ($box['money']['margin'] < 0 ? '−₹ ' : '₹ ') . \App\Support\Format::compactMoney(abs($box['money']['margin'])) }} · {{ $box['money']['percent'] }}%{{ $box['money']['margin'] < 0 ? ' · loss' : '' }}
                    @else
                        cost sheet not built yet
                    @endif
                </span>
            </div>
        @else
            <div class="job-strip__part">
                <span class="job-strip__label">Cargo</span>
                <strong class="num">{{ $job->gross_weight ? rtrim(rtrim(number_format((float) $job->gross_weight, 3), '0'), '.') : '-' }}</strong>
                <span class="job-strip__meta">{{ $job->weight_type }} · {{ $job->no_of_packages ?? 0 }} pkgs</span>
            </div>
        @endif
        @if (isset($box['billing']))
            <div class="job-strip__part job-box" {!! $openTab('tab-money') !!} title="Open Sell &amp; Invoices">
                <span class="job-strip__label">Invoiced <span class="fw-normal">(before GST)</span></span>
                <strong class="num">{{ $box['billing']['invoiced'] > 0 ? '₹ ' . \App\Support\Format::compactMoney($box['billing']['invoiced']) : 'Not invoiced' }}</strong>
                <span class="job-strip__meta">
                    @if ($box['billing']['to_collect'] > 0) ₹ {{ \App\Support\Format::compactMoney($box['billing']['to_collect']) }} to collect, with GST
                    @elseif ($box['billing']['invoiced'] > 0) fully collected
                    @elseif ($box['billing']['waiting'] > 0) ₹ {{ \App\Support\Format::compactMoney($box['billing']['waiting']) }} of costs waiting approval
                    @else nothing billed yet @endif
                </span>
            </div>
        @endif
    </div>
</div>

{{-- What's next on this job, from every tab and (once billed) the closure checklist, most pressing first. --}}
@if ($overview['todo'])
    <div class="card mb-3 job-todo">
        <div class="card-body py-2">
            <h2 class="fw-650 mb-1" style="font-size: .9rem;"><i class="bi bi-list-check me-1" aria-hidden="true"></i> What's next</h2>
            <ul class="list-unstyled mb-0" style="font-size: .86rem;">
                @foreach ($overview['todo'] as $item)
                    <li class="py-1 d-flex gap-2 align-items-start">
                        <i class="bi bi-{{ $item['icon'] }} mt-1 {{ $item['level'] === 'danger' ? 'text-danger' : ($item['level'] === 'warning' ? 'text-wait' : 'text-muted-2') }}" aria-hidden="true"></i>
                        <a href="{{ $item['url'] }}" class="table-link {{ $item['level'] === 'danger' ? 'text-danger' : '' }}">{{ $item['text'] }}</a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@elseif ($job->status !== 'cancelled')
    <div class="text-success mb-3" style="font-size: .86rem;"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Nothing waiting on this job right now.</div>
@endif
