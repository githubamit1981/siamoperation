{{-- Revenue, margin and the biggest customers (Admin), and jobs by lane. Jobs booked by month is in "Business growth". --}}
<div class="row g-3">
    @if (! $money && $laneMix->isEmpty())
        <div class="col-12"><div class="card"><div class="dash-empty"><i class="bi bi-info-circle"></i><span>No trends to show yet.</span></div></div></div>
    @endif
    @if ($money)
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header"><h2>Revenue</h2><span class="text-muted-2" style="font-size: .76rem;">Finished jobs, ₹</span></div>
                <div class="card-body">
                    @include('partials.bar-chart', ['rows' => collect($money['revenue'])->map(fn ($r) => ['label' => $r['label'], 'value' => $r['value'], 'text' => \App\Support\Format::compactMoney($r['value'])])->all()])
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header"><h2>Margin</h2><span class="text-muted-2" style="font-size: .76rem;">Revenue less cost, ₹</span></div>
                <div class="card-body">
                    @include('partials.bar-chart', ['rows' => collect($money['margin'])->map(fn ($r) => ['label' => $r['label'], 'value' => max(0, $r['value']), 'text' => \App\Support\Format::compactMoney($r['value']), 'tone' => $r['value'] < 0 ? 'red' : null])->all()])
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header"><h2>Top customers</h2><a href="{{ route('cost-sheets.profitability') }}" class="btn btn-sm btn-outline-secondary">Detail</a></div>
                <div class="card-body">
                    @if ($money['customers']->isEmpty())
                        <div class="text-muted-2">No finished job has a cost sheet yet.</div>
                    @else
                        @include('partials.bar-chart', ['rows' => $money['customers']->map(fn ($c) => ['label' => \Illuminate\Support\Str::limit($c->label, 14), 'value' => (float) $c->revenue, 'text' => \App\Support\Format::compactMoney($c->revenue)])->all()])
                    @endif
                </div>
            </div>
        </div>
    @endif
    @if ($laneMix->isNotEmpty())
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h2>Jobs by lane, this financial year</h2>
                    <span class="d-flex flex-wrap gap-2 align-items-center">
                        @foreach ($jobsByMode as $mode => $count)
                            <span class="badge-soft badge-grey">{{ \App\Models\Job::OPERATION_TYPES[$mode] ?? ucfirst($mode) }} <strong class="num">{{ $count }}</strong></span>
                        @endforeach
                    </span>
                </div>
                <div class="card-body">
                    @include('partials.bar-chart', ['rows' => $laneMix->map(fn ($l) => ['label' => \Illuminate\Support\Str::limit($l->label, 34), 'value' => (int) $l->n, 'text' => (string) $l->n])->all(), 'wide' => true])
                </div>
            </div>
        </div>
    @endif
</div>
