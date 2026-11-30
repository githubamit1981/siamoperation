@extends('layouts.app')

@section('title', 'Cost and sell, LR ' . $lr->lr_no)

@php
    $val = fn ($f, $d = null) => old($f, $lr->{$f} ?? $d);
    $date = fn ($f) => ($v = $val($f)) instanceof \Illuminate\Support\Carbon ? $v->format('Y-m-d') : $v;
    $qty = $lr->quantityMt();
    $rupees = fn ($v) => $v === null ? '—' : '₹ ' . number_format((float) $v, 2);
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Cost and sell <span class="num">LR {{ $lr->lr_no }}</span></h1>
            <p>
                Job <a href="{{ route('jobs.show', $job) }}#tab-money" class="num">{{ $job->job_no }}</a>
                &middot; truck <span class="num">{{ $lr->vehicle_no ?? '—' }}</span>
                &middot; {{ $lr->from_place ?? '—' }} → {{ $lr->to_place ?? '—' }}
                &middot; {{ $qty ? rtrim(rtrim(number_format($qty, 3), '0'), '.') . ' MT' : 'weight not on the LR' }}
            </p>
        </div>
        <a href="{{ route('jobs.show', $job) }}#tab-money" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back to the job</a>
    </div>

    @if ($expense)
        <div class="alert {{ $expense->status === 'approved' ? 'alert-success' : 'alert-info' }} py-2" style="font-size:.86rem;">
            <i class="bi bi-cash-stack me-1"></i>
            On the job as a transport expense of <strong>{{ $rupees($expense->basic_amount) }}</strong>:
            {{ ['draft' => 'draft', 'submitted' => 'waiting for approval', 'approved' => 'approved' . ($expense->approver ? ' by ' . $expense->approver->name : ''), 'rejected' => 'sent back'][$expense->status] ?? $expense->status }}.
            @if ($expense->status === 'approved') Changing the trip freight here does not change an approved expense; book any difference on the Expenses page. @endif
        </div>
    @endif

    <form method="POST" action="{{ route('jobs.lr-payment.update', [$job, $lr]) }}" novalidate>
        @csrf
        @method('PUT')

        <div class="row g-3">
            <div class="col-lg-8">
                {{-- Cost: what the transporter is paid for this trip. --}}
                <div class="form-section">
                    <h6><i class="bi bi-truck"></i> Cost: transporter payment</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="transporter_id">Transporter</label>
                            <div class="quick-add-row">
                                <select id="transporter_id" name="transporter_id" class="form-select" data-money>
                                    <option value="">—</option>
                                    @foreach ($transporters as $t)
                                        <option value="{{ $t->id }}" data-pan="{{ strtoupper((string) $t->pan) }}" data-tds="{{ (float) $t->tds_percent }}"
                                                @selected($val('transporter_id') == $t->id)>{{ $t->name }}</option>
                                    @endforeach
                                </select>
                                @can('masters_parties.create')
                                    <button type="button" class="btn btn-outline-primary" data-quick-add="transporter" data-target="transporter_id" title="Add a new transporter" aria-label="Add a new transporter"><i class="bi bi-plus-lg"></i></button>
                                @endcan
                            </div>
                            <div class="form-text" style="font-size: .72rem;">PAN: <span id="transporter-pan" class="num">—</span></div>
                        </div>
                        <div class="col-md-6 d-flex align-items-end">
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="tds_declaration_received" value="1" data-money
                                       id="tds_declaration_received" @checked($val('tds_declaration_received'))>
                                <label class="form-check-label" for="tds_declaration_received">TDS declaration received (194C(6)): no TDS</label>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="trip_freight">Trip freight (₹)</label>
                            <input id="trip_freight" type="number" step="0.01" min="0" name="trip_freight" value="{{ $val('trip_freight') }}" class="form-control text-end @error('trip_freight') is-invalid @enderror" data-money>
                            @error('trip_freight') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="advance_percent">Advance %</label>
                            <input id="advance_percent" type="number" step="0.01" min="0" max="100" name="advance_percent" value="{{ $val('advance_percent') }}" class="form-control text-end" data-money placeholder="80">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="advance_paid">Advance paid (₹)</label>
                            <input id="advance_paid" type="number" step="0.01" min="0" name="advance_paid" value="{{ $val('advance_paid') }}" class="form-control text-end" data-money>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="advance_paid_on">Advance date</label>
                            <input id="advance_paid_on" type="date" name="advance_paid_on" value="{{ $date('advance_paid_on') }}" class="form-control">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="debit_amount">Debit (₹)</label>
                            <input id="debit_amount" type="number" step="0.01" min="0" name="debit_amount" value="{{ $val('debit_amount') }}" class="form-control text-end" data-money>
                        </div>
                        <div class="col-6 col-md-5">
                            <label class="form-label" for="debit_remarks">Debit reason</label>
                            <input id="debit_remarks" type="text" name="debit_remarks" value="{{ $val('debit_remarks') }}" class="form-control" placeholder="Kraft paper">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="balance_paid_on">Balance paid on</label>
                            <input id="balance_paid_on" type="date" name="balance_paid_on" value="{{ $date('balance_paid_on') }}" class="form-control">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="vendor_bill_no">Transporter bill no</label>
                            <input id="vendor_bill_no" type="text" name="vendor_bill_no" value="{{ $val('vendor_bill_no') }}" class="form-control">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="vendor_bill_date">Bill date</label>
                            <input id="vendor_bill_date" type="date" name="vendor_bill_date" value="{{ $date('vendor_bill_date') }}" class="form-control">
                        </div>
                    </div>
                </div>

                {{-- Sell: the customer's rate for this truck. --}}
                <div class="form-section">
                    <h6><i class="bi bi-tag"></i> Sell: customer rate</h6>
                    <div class="row g-3 align-items-end">
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="bid_rate_per_mt">Bid rate per MT (₹)</label>
                            <input id="bid_rate_per_mt" type="number" step="0.01" min="0" name="bid_rate_per_mt" value="{{ $val('bid_rate_per_mt') ?? $quoted['rate_per_mt'] ?? '' }}" class="form-control text-end" data-money>
                        </div>
                        <div class="col-6 col-md-8 text-muted-2" style="font-size:.8rem;">
                            The customer's rate per MT for this truck (from the quotation or bid). Sell for the truck = rate × weight on the LR.
                        </div>
                    </div>
                    {{-- What the quotation priced this kind of truck at: the rate starts from it, and can be changed for this truck. --}}
                    @if ($quoted)
                        <div class="alert alert-info py-2 mt-3 mb-0" style="font-size:.82rem;" data-quoted-sell>
                            <i class="bi bi-file-earmark-text me-1"></i>
                            Quotation <strong>{{ $quoted['quotation_no'] }}</strong>: {{ $quoted['label'] }}
                            @if ($quoted['sell'] !== null)
                                = <strong>{{ $rupees($quoted['sell']) }}</strong> for this truck
                                @if ($quoted['rate_per_mt'] !== null && $qty)
                                    ({{ $rupees($quoted['rate_per_mt']) }} per MT on {{ rtrim(rtrim(number_format($qty, 3), '0'), '.') }} MT).
                                @else
                                    . Enter the weight on the LR to turn it into a rate per MT.
                                @endif
                            @else
                                . Enter the weight on the LR to work out this truck's sell.
                            @endif
                            @if ($lr->bid_rate_per_mt !== null && $quoted['rate_per_mt'] !== null && abs((float) $lr->bid_rate_per_mt - $quoted['rate_per_mt']) >= 0.005)
                                <div class="mt-1"><strong>The rate saved for this truck differs from the quotation.</strong>
                                    <button type="button" class="btn btn-link btn-sm p-0 align-baseline" onclick="const i = document.getElementById('bid_rate_per_mt'); i.value = '{{ $quoted['rate_per_mt'] }}'; i.dispatchEvent(new Event('input', { bubbles: true }));">Use the quoted rate</button>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card" style="position: sticky; top: 1rem;">
                    <div class="card-header"><h2>This truck</h2></div>
                    <div class="card-body">
                        {{-- A preview of what LrRegister::recalculateTripMoney() stores on save. --}}
                        <table class="table table-sm mb-3" style="font-size:.86rem;">
                            <tbody>
                                <tr><td class="text-muted-2">Sell (rate × weight)</td><td class="text-end num fw-650" id="calc-sell">—</td></tr>
                                <tr><td class="text-muted-2">Cost (trip freight)</td><td class="text-end num fw-650" id="calc-cost">—</td></tr>
                                <tr style="background: var(--surface-2);"><td class="fw-650">Margin (bid gain / loss)</td><td class="text-end num fw-650" id="calc-gain-loss">—</td></tr>
                                <tr><td class="text-muted-2">Booking rate / MT</td><td class="text-end num" id="calc-booking-rate">—</td></tr>
                                <tr><td class="text-muted-2">Difference / MT</td><td class="text-end num" id="calc-difference">—</td></tr>
                                <tr><td class="text-muted-2">TDS</td><td class="text-end num" id="calc-tds">—</td></tr>
                                <tr><td class="text-muted-2">Advance payable</td><td class="text-end num" id="calc-advance-payable">—</td></tr>
                                <tr><td class="text-muted-2">Balance payable</td><td class="text-end num fw-650" id="calc-balance">—</td></tr>
                            </tbody>
                        </table>
                        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check2-circle me-1"></i> Save cost and sell</button>
                        <div class="form-text mt-2" style="font-size:.74rem;">Saving books the trip freight as the job's transport expense for this truck, waiting for approval.</div>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        (function () {
            const qty = @json($qty);
            const $ = (id) => document.getElementById(id);
            const num = (id) => { const v = parseFloat($(id).value); return Number.isFinite(v) ? v : null; };
            const money = (v) => v === null ? '—' : '₹ ' + v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const show = (key, v) => {
                const el = $('calc-' + key);
                el.textContent = money(v);
                el.classList.toggle('text-danger', v !== null && v < 0);
            };

            function tdsRate() {
                if ($('tds_declaration_received').checked) return 0;
                const option = $('transporter_id').selectedOptions[0];
                const vendorRate = parseFloat(option?.dataset.tds || '0');
                if (vendorRate > 0) return vendorRate;
                const pan = option?.dataset.pan || '';
                // No PAN on the vendor: the server also checks the owner PAN on the truck before falling back to 20%.
                if (pan.length < 4) return 20;
                return ['P', 'H'].includes(pan[3]) ? 1 : 2;
            }

            const quoted = { ratePerMt: @json($quoted['rate_per_mt'] ?? null), sell: @json($quoted['sell'] ?? null) };

            function update() {
                $('transporter-pan').textContent = $('transporter_id').selectedOptions[0]?.dataset.pan || '—';
                const freight = num('trip_freight');
                const bid = num('bid_rate_per_mt');
                // The quoted rate gives back the quotation's exact sell (a per-vehicle rate spread over the weight rounds otherwise).
                const sell = bid !== null && quoted.ratePerMt !== null && Math.abs(bid - quoted.ratePerMt) < 0.005 ? quoted.sell
                    : (bid !== null && qty ? Math.round(bid * qty * 100) / 100 : null);
                show('sell', sell);
                show('cost', freight);

                if (freight === null) {
                    ['tds', 'advance-payable', 'balance', 'booking-rate', 'difference', 'gain-loss'].forEach((k) => show(k, null));
                    return;
                }

                const tds = Math.round(freight * tdsRate() / 100);
                const advancePct = num('advance_percent');
                show('tds', tds);
                show('advance-payable', advancePct === null ? null : freight * advancePct / 100 - tds);
                show('balance', freight - (num('advance_paid') || 0) - (num('debit_amount') || 0) - tds);

                const booking = qty ? Math.round(freight / qty * 100) / 100 : null;
                const difference = booking !== null && bid !== null ? Math.round((bid - booking) * 100) / 100 : null;
                show('booking-rate', booking);
                show('difference', difference);
                show('gain-loss', sell !== null && freight !== null && qty ? sell - freight : (difference !== null ? difference * qty : null));
            }

            document.querySelectorAll('[data-money]').forEach((el) => ['input', 'change'].forEach((e) => el.addEventListener(e, update)));
            update();
        })();
    </script>
    @include('jobs._quick-add', ['quickOnly' => ['transporter']])
@endpush
