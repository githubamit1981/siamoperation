{{-- Money owed to us, who to chase, and what is due out --}}
@if ($cash)
    <div class="row g-3">
        @if ($cash['receivable'])
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header"><h2>Receivables by age</h2><a href="{{ route('invoices.ageing') }}" class="btn btn-sm btn-outline-secondary">Detail</a></div>
                    <div class="card-body">
                        @include('partials.bar-chart', ['rows' => collect($cash['ageing'])->map(fn ($v, $k) => ['label' => $k === 'Not due' ? 'Not due' : $k . ' days', 'value' => max(0, $v), 'text' => \App\Support\Format::compactMoney($v), 'tone' => in_array($k, ['61-90', '90+'], true) ? 'red' : ($k === '31-60' ? 'amber' : null)])->values()->all()])
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header"><h2>Who to chase</h2><span class="text-muted-2" style="font-size: .76rem;">Overdue, biggest first</span></div>
                    @forelse ($cash['overdue_customers'] as $row)
                        <a href="{{ route('invoices.ageing') }}" class="dash-row">
                            <span class="dash-row__main">
                                <strong>{{ $row->name }}</strong>
                                <small>{{ $row->invoices }} {{ \Illuminate\Support\Str::plural('invoice', $row->invoices) }}, oldest {{ $row->days_late }} {{ \Illuminate\Support\Str::plural('day', $row->days_late) }} late</small>
                            </span>
                            <span class="num fw-650">₹ {{ \App\Support\Format::compactMoney($row->amount) }}</span>
                        </a>
                    @empty
                        <div class="card-body text-muted-2 d-flex gap-2 align-items-center"><i class="bi bi-check-circle text-success"></i> No customer is late paying.</div>
                    @endforelse
                    @if ($cash['recent_receipts']->isNotEmpty())
                        <div class="dash-sub">Latest receipts</div>
                        @foreach ($cash['recent_receipts'] as $receipt)
                            <a href="{{ route('receipts.show', $receipt) }}" class="dash-row">
                                <span class="dash-row__main">
                                    <strong>{{ $receipt->customer?->name ?? '-' }}</strong>
                                    <small>{{ $receipt->receipt_no }} &middot; @shortdate($receipt->receipt_date)</small>
                                </span>
                                <span class="num fw-650 text-success">+ ₹ {{ \App\Support\Format::compactMoney($receipt->amount * $receipt->exchange_rate) }}</span>
                            </a>
                        @endforeach
                    @endif
                </div>
            </div>
        @endif

        @if ($cash['payable'])
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header"><h2>Payables to vendors</h2><a href="{{ route('vendor-bills.ageing') }}" class="btn btn-sm btn-outline-secondary">Detail</a></div>
                    <div class="dash-split">
                        <div><span class="stat-label">Past due</span><strong class="num text-danger">₹ {{ \App\Support\Format::compactMoney($cash['due_soon']['overdue']) }}</strong><small>{{ $cash['due_soon']['overdue_count'] }} {{ \Illuminate\Support\Str::plural('bill', $cash['due_soon']['overdue_count']) }}</small></div>
                        <div><span class="stat-label">Due in 7 days</span><strong class="num">₹ {{ \App\Support\Format::compactMoney($cash['due_soon']['soon']) }}</strong><small>{{ $cash['due_soon']['soon_count'] }} {{ \Illuminate\Support\Str::plural('bill', $cash['due_soon']['soon_count']) }}</small></div>
                    </div>
                    @forelse ($cash['bills'] as $bill)
                        @php $late = $bill->due_date->isPast() && ! $bill->due_date->isToday(); @endphp
                        <a href="{{ route('vendor-bills.show', $bill) }}" class="dash-row">
                            <span class="dash-row__main">
                                <strong>{{ $bill->vendor?->name ?? '-' }}</strong>
                                <small>{{ $bill->bill_no }} &middot; {{ $late ? 'due ' . $bill->due_date->diffForHumans() : 'due ' . $bill->due_date->format('d M') }}</small>
                            </span>
                            <span class="num fw-650 {{ $late ? 'text-danger' : '' }}">₹ {{ \App\Support\Format::compactMoney($bill->payable_amount - $bill->paid_amount) }}</span>
                        </a>
                    @empty
                        <div class="card-body text-muted-2 d-flex gap-2 align-items-center"><i class="bi bi-check-circle text-success"></i> No vendor bill is waiting for payment.</div>
                    @endforelse
                </div>
            </div>
        @endif
    </div>
@endif
