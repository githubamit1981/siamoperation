{{-- Quotations out with customers, what is about to lapse, and the win rate --}}
@if ($quotations)
    <div class="card">
        <div class="card-header">
            <h2>Quotation pipeline</h2>
            <a href="{{ route('quotations.index') }}" class="btn btn-sm btn-outline-secondary">All quotations</a>
        </div>
        <div class="row g-0">
            <div class="col-lg-5 dash-stages">
                <div class="d-flex flex-wrap gap-3 p-3">
                    @foreach ($quotations['stages'] as $stage)
                        <a href="{{ $stage['href'] }}" class="dash-stage">
                            <span class="stat-label">{{ $stage['label'] }}</span>
                            <strong class="num">{{ $stage['count'] }}</strong>
                            <small class="num">₹ {{ \App\Support\Format::compactMoney($stage['value']) }}</small>
                        </a>
                    @endforeach
                </div>
                <div class="px-3 pb-3 d-flex flex-wrap gap-2">
                    <span class="badge-soft badge-blue">₹ {{ \App\Support\Format::compactMoney($quotations['open_value']) }} open</span>
                    @if ($quotations['expiring'])
                        <span class="badge-soft badge-amber">{{ $quotations['expiring'] }} lapse{{ $quotations['expiring'] === 1 ? 's' : '' }} within 7 days</span>
                    @endif
                    @if ($quotations['win_rate'] !== null)
                        <span class="badge-soft badge-{{ $quotations['win_rate'] >= 50 ? 'green' : 'amber' }}">Win rate {{ $quotations['win_rate'] }}% ({{ $quotations['won'] }} won, {{ $quotations['lost'] }} lost, last 90 days)</span>
                    @endif
                    @if ($quotations['enquiries'])
                        <span class="badge-soft badge-grey">{{ $quotations['enquiries'] }} rate {{ \Illuminate\Support\Str::plural('enquiry', $quotations['enquiries']) }} to vendors open</span>
                    @endif
                </div>
            </div>
            <div class="col-lg-7 dash-stages__list">
                @forelse ($quotations['next'] as $quotation)
                    @php $left = $quotation->valid_until ? (int) now()->startOfDay()->diffInDays($quotation->valid_until->copy()->startOfDay(), false) : null; @endphp
                    <a href="{{ route('quotations.show', $quotation) }}" class="dash-row">
                        <span class="dash-row__main">
                            <strong>{{ $quotation->customer?->name ?? '-' }}</strong>
                            <small class="num">{{ $quotation->quotation_no }} &middot; {{ $quotation->statusLabel() }}</small>
                        </span>
                        <span class="text-end">
                            <span class="num fw-650 d-block">₹ {{ \App\Support\Format::compactMoney($quotation->grand_total) }}</span>
                            @if ($left !== null)
                                <small class="{{ $left < 0 ? 'text-danger' : ($left <= 7 ? 'text-warning' : 'text-muted-2') }}">{{ $left < 0 ? 'lapsed ' . abs($left) . 'd ago' : ($left === 0 ? 'lapses today' : 'valid ' . $left . 'd more') }}</small>
                            @endif
                        </span>
                    </a>
                @empty
                    <div class="p-3 text-muted-2">No quotation is waiting on a customer.</div>
                @endforelse
            </div>
        </div>
    </div>
@endif
