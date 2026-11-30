@extends('layouts.app')

@section('title', 'Detention — ' . $detention->jobVehicle?->vehicle_no)

@section('content')
    <div class="page-head">
        <div>
            <h1 class="num">{{ $detention->jobVehicle?->displayVehicleNo() }}</h1>
            <p>
                <a href="{{ route('jobs.show', $detention->job_id) }}" class="table-link num">{{ $detention->job?->job_no }}</a>
                &middot; {{ $detention->job?->customer?->name }}
                &middot; {{ $detention->jobVehicle?->vehicleType?->name }}
            </p>
        </div>
        <a href="{{ route('detention.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    @if ($detention->is_overridden)
        <div class="alert alert-warning d-flex gap-2 align-items-start">
            <i class="bi bi-pencil-square mt-1"></i>
            <div>
                <strong>Manually overridden.</strong>
                {{ $detention->override_reason }}
                <div class="text-muted-2 mt-1" style="font-size: .78rem;">
                    Approved by {{ $detention->approver?->name }} on {{ \App\Support\Format::dt($detention->approved_at, 'd M Y H:i') }}.
                </div>
            </div>
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-header">
            <h2>The clock</h2>
            <span class="text-muted-2" style="font-size: .78rem;">Both end days count</span>
        </div>
        <div class="card-body">
            <div class="row g-3 text-center">
                <div class="col-4">
                    <div class="stat-label">{{ str_replace('_', ' ', $detention->clock_start_code ?? 'start') }}</div>
                    <div class="fw-650">@shortdate($detention->clock_start_date)</div>
                </div>
                <div class="col-4">
                    <div class="stat-label">Elapsed</div>
                    <div class="num fw-650" style="font-size: 1.4rem; color: var(--siam-red);">{{ $detention->total_days }} days</div>
                </div>
                <div class="col-4">
                    <div class="stat-label">{{ str_replace('_', ' ', $detention->clock_end_code ?? 'end') }}</div>
                    <div class="fw-650">@shortdate($detention->clock_end_date)</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        @php
            $sides = [
                ['title' => 'Billable to customer', 'tone' => 'green', 'prefix' => 'billable', 'rule' => $detention->billableRule],
                ['title' => 'Payable to transporter', 'tone' => 'red', 'prefix' => 'payable', 'rule' => $detention->payableRule],
            ];
        @endphp

        @foreach ($sides as $side)
            @php $p = $side['prefix']; @endphp
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header">
                        <h2>{{ $side['title'] }}</h2>
                        <span class="badge-soft badge-{{ $side['tone'] }}">₹ @money($detention->{"{$p}_total"})</span>
                    </div>
                    <div class="table-wrap">
                        <table class="table">
                            <tbody>
                                <tr>
                                    <td class="text-muted-2">Rule applied</td>
                                    <td class="fw-650">{{ $side['rule']?->name ?? 'No rule matched — charged at zero' }}</td>
                                </tr>
                                <tr><td class="text-muted-2">Free days</td><td class="num">{{ $detention->{"{$p}_free_days"} }}</td></tr>
                                <tr><td class="text-muted-2">Chargeable days</td><td class="num fw-650">{{ $detention->{"{$p}_chargeable_days"} }}</td></tr>
                                <tr>
                                    <td class="text-muted-2">Slab 1</td>
                                    <td class="num">
                                        {{ $detention->{"{$p}_slab1_days"} }} d × ₹ @money($detention->{"{$p}_slab1_rate"}, 0)
                                        = <strong>₹ @money($detention->{"{$p}_slab1_amount"})</strong>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="text-muted-2">Slab 2 (to unloading)</td>
                                    <td class="num">
                                        {{ $detention->{"{$p}_slab2_days"} }} d × ₹ @money($detention->{"{$p}_slab2_rate"}, 0)
                                        = <strong>₹ @money($detention->{"{$p}_slab2_amount"})</strong>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="text-muted-2 fw-650">Total</td>
                                    <td class="num fw-650">₹ @money($detention->{"{$p}_total"})</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach

        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h2>Margin</h2></div>
                <div class="card-body text-center">
                    <div class="num fw-650 {{ $detention->detention_margin < 0 ? 'text-danger' : 'text-success' }}"
                         style="font-size: 2rem;">₹ @money($detention->detention_margin)</div>
                    <div class="text-muted-2">{{ number_format((float) $detention->detention_margin_percent, 2) }}% of the billable figure</div>
                    @if ($detention->calculated_at)
                        <div class="text-muted-2 mt-2" style="font-size: .76rem;">
                            Last calculated {{ \App\Support\Format::dt($detention->calculated_at, 'd M Y H:i') }}
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h2>Actions</h2></div>
                <div class="card-body">
                    @can('detention.edit')
                        <form method="POST" action="{{ route('detention.recalculate', $detention) }}" class="mb-3">
                            @csrf
                            <button type="submit" class="btn btn-outline-secondary w-100">
                                <i class="bi bi-arrow-clockwise me-1"></i> Recalculate from milestone dates
                            </button>
                        </form>
                    @endcan

                    @can('detention.approve')
                        @if ($detention->is_overridden)
                            <form method="POST" action="{{ route('detention.override.clear', $detention) }}"
                                  data-confirm="Clear the override and recalculate from the milestone dates?">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger w-100">
                                    <i class="bi bi-x-lg me-1"></i> Clear override
                                </button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('detention.override', $detention) }}">
                                @csrf
                                <div class="stat-label mb-2">Manual override</div>
                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <label class="form-label" for="billable_total">Billable</label>
                                        <input id="billable_total" type="number" step="0.01" name="billable_total"
                                               value="{{ (float) $detention->billable_total }}" class="form-control" required>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label" for="payable_total">Payable</label>
                                        <input id="payable_total" type="number" step="0.01" name="payable_total"
                                               value="{{ (float) $detention->payable_total }}" class="form-control" required>
                                    </div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label" for="override_reason">Reason (required)</label>
                                    <textarea id="override_reason" name="override_reason" rows="2" class="form-control"
                                              minlength="10" required placeholder="Why does this differ from the calculated figure?"></textarea>
                                </div>
                                <button type="submit" class="btn btn-accent w-100">Record override</button>
                            </form>
                        @endif
                    @else
                        <p class="text-muted-2 mb-0" style="font-size: .84rem;">
                            Overriding a detention figure needs Finance or Admin approval rights.
                        </p>
                    @endcan
                </div>
            </div>
        </div>
    </div>
@endsection
