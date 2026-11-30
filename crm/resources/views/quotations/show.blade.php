@extends('layouts.app')

@section('title', $quotation->quotation_no)

@section('content')
    <div class="page-head">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <h1 class="mb-0 num">{{ $quotation->quotation_no }}</h1>
                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($quotation->status) }}">
                    {{ $quotation->statusLabel() }}
                </span>
                @if ($quotation->version > 1)
                    <span class="badge-soft badge-grey">Version {{ $quotation->version }}</span>
                @endif
                <span class="badge-soft badge-grey">
                    {{ $quotation->direction === 'purchase' ? 'Rate enquiry' : 'Customer quotation' }}
                </span>
            </div>
            <p>
                {{ $quotation->customer?->name ?? $quotation->vendor?->name }}
                &middot; @shortdate($quotation->quotation_date)
                @if ($quotation->valid_until) &middot; valid to @shortdate($quotation->valid_until) @endif
            </p>
        </div>
        <div class="d-flex gap-2 no-print">
            @if ($quotation->canConvertToJob())
                @can('jobs.create')
                    <a href="{{ route('quotations.convert.form', $quotation) }}" class="btn btn-accent">
                        <i class="bi bi-arrow-right-circle me-1"></i> Convert to job
                    </a>
                @endcan
            @endif
            <a href="{{ route('quotations.print', $quotation) }}" target="_blank" class="btn btn-outline-secondary">
                <i class="bi bi-printer me-1"></i> Print
            </a>
            <a data-download href="{{ route('quotations.pdf', $quotation) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1"></i> PDF</a>
            @if (! in_array($quotation->status, ['converted', 'expired'], true))
                @can('quotations.edit')
                    <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#email-modal">
                        <i class="bi bi-envelope me-1"></i> Email
                    </button>
                @endcan
            @endif
            @if ($quotation->direction === 'sale')
                @include('partials.email-menu', ['context' => 'quotation', 'model' => $quotation, 'label' => 'Follow up'])
            @endif
            @can('quotations.edit')
                @if (in_array($quotation->status, ['draft', 'rejected'], true))
                    <a href="{{ route('quotations.edit', $quotation) }}" class="btn btn-outline-secondary">
                        <i class="bi bi-pencil me-1"></i> Edit
                    </a>
                @endif
            @endcan
        </div>
    </div>

    @if ($quotation->sent_at)
        <div class="text-muted-2 mb-3" style="font-size: .85rem;">
            <i class="bi bi-envelope-check me-1"></i> Sent {{ \App\Support\Format::dt($quotation->sent_at, 'd M Y, H:i') }}.
            @if ($quotation->viewed_at) <span class="text-success fw-650">Opened by the customer {{ \App\Support\Format::dt($quotation->viewed_at, 'd M Y, H:i') }}.</span> @else Not opened yet. @endif
        </div>
    @endif

    @if ($quotation->direction === 'sale')
        @can('quotations.edit')
            <div class="modal fade" id="email-modal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" method="POST" action="{{ route('quotations.email', $quotation) }}">
                        @csrf
                        <div class="modal-header"><h5 class="modal-title">Email {{ $quotation->quotation_no }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                        <div class="modal-body">
                            <label class="form-label" for="email-to">To</label>
                            <input id="email-to" type="email" name="to" class="form-control mb-3" required value="{{ $quotation->direction === 'purchase' ? $quotation->vendor?->email : $quotation->customer?->email }}">
                            <label class="form-label" for="email-note">Message (optional)</label>
                            <textarea id="email-note" name="note" rows="3" class="form-control"></textarea>
                            <div class="form-text">The PDF is attached and a link is included, so you can see when it is opened.@if ($quotation->status === 'draft') Sending a draft also marks it as sent.@endif</div>
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-accent">Send</button></div>
                    </form>
                </div>
            </div>
        @endcan
    @endif

    @if ($quotation->isExpired())
        <div class="alert alert-warning d-flex gap-2 align-items-center">
            <i class="bi bi-clock-history"></i>
            <div>This quotation is past its validity date. Revise it before sending the rates again.</div>
        </div>
    @endif

    @if ($quotation->jobs->isNotEmpty())
        <div class="alert alert-success d-flex gap-2 align-items-center">
            <i class="bi bi-check-circle"></i>
            <div>
                Converted to
                @foreach ($quotation->jobs as $job)
                    <a href="{{ route('jobs.show', $job) }}" class="fw-650">{{ $job->job_no }}</a>{{ ! $loop->last ? ', ' : '' }}
                @endforeach
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            @if ($quotation->status === 'draft' && in_array($quotation->operation_type, ['sea', 'air', 'rail'], true))
                @include('quotations._rate-cards')
            @endif
            <div class="card mb-3">
                @php $canChangeLines = auth()->user()->hasPermission('quotations.edit') && ! $lineBlocker; @endphp
                <div class="card-header">
                    <h2>{{ $quotation->direction === 'purchase' ? 'Cost Charges' : 'Sale Charges' }}</h2>
                    <div class="d-flex align-items-center gap-2">
                        @if ($canChangeLines)
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#line-add"><i class="bi bi-plus-lg me-1"></i>Add charge</button>
                        @endif
                        <span class="badge-soft badge-grey">{{ $quotation->currency?->code }}</span>
                    </div>
                </div>
                @if (auth()->user()->hasPermission('quotations.edit') && $quotation->jobs->where('status', '!=', 'cancelled')->isNotEmpty())
                    <div class="alert alert-{{ $lineBlocker ? 'warning' : 'info' }} rounded-0 border-0 border-bottom mb-0 py-2" style="font-size: .84rem;">
                        <i class="bi bi-{{ $lineBlocker ? 'lock' : 'lightning-charge' }} me-1"></i>
                        {{ $lineBlocker ?: 'A change to a charge here updates job ' . $quotation->jobs->where('status', '!=', 'cancelled')->pluck('job_no')->join(', ') . ' at once (its cost sheet and sell).' }}
                    </div>
                @endif
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Description</th>
                                <th class="d-none d-md-table-cell">Basis</th>
                                <th class="text-end">Qty</th>
                                <th class="text-end">Rate</th>
                                <th class="text-end">Amount</th>
                                @if ($canChangeLines)<th class="text-end" style="width: 90px;"></th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($quotation->lines as $line)
                                <tr>
                                    <td>
                                        <span class="fw-650">{{ $line->description }}</span>
                                        @if ($line->chargeHead)
                                            <div class="text-muted-2" style="font-size: .74rem;">{{ $line->chargeHead->name }}</div>
                                        @endif
                                        @if ($line->vehicleType)
                                            <span class="badge-soft badge-blue" style="font-size: .7rem;"><i class="bi bi-truck"></i> {{ $line->vehicleType->name }}</span>
                                        @endif
                                    </td>
                                    <td class="d-none d-md-table-cell text-muted-2" style="font-size: .8rem;">
                                        {{ ucfirst(str_replace('_', ' ', $line->basis)) }}
                                    </td>
                                    <td class="text-end num">{{ rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.') }}</td>
                                    <td class="text-end num">@money($line->rate)</td>
                                    <td class="text-end num fw-650">@money($line->amount)</td>
                                    @if ($canChangeLines)
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="icon-btn" title="Edit this charge" aria-label="Edit {{ $line->description }}" data-bs-toggle="modal" data-bs-target="#line-edit-{{ $line->id }}"><i class="bi bi-pencil"></i></button>
                                            @if (auth()->user()->isAdmin())
                                            <form method="POST" action="{{ route('quotation-lines.destroy', [$quotation, $line]) }}" class="d-inline" data-confirm="Remove {{ $line->description }} from this quotation?{{ $quotation->lines->count() === 1 ? ' It is the only charge, so the quotation total becomes nil until you add another.' : '' }}{{ $quotation->jobs->where('status', '!=', 'cancelled')->isNotEmpty() ? ' The job is updated at once.' : '' }}">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="icon-btn text-danger" title="Remove this charge" aria-label="Remove {{ $line->description }}"><i class="bi bi-trash"></i></button>
                                            </form>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="{{ $canChangeLines ? 6 : 5 }}" class="text-center text-muted-2 py-4">No lines on this quotation.</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr style="background: var(--surface-2);">
                                <td colspan="4" class="text-end fw-650">Total</td>
                                <td class="text-end num fw-650">
                                    {{ $quotation->currency?->code }} @money($quotation->grand_total)
                                </td>
                                @if ($canChangeLines)<td></td>@endif
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            @if ($canChangeLines)
                @include('quotations._line-modals')
            @endif

            @if ($quotation->terms)
                <div class="card mb-3">
                    <div class="card-header"><h2>Terms</h2></div>
                    <div class="card-body" style="white-space: pre-wrap;">{{ $quotation->terms }}</div>
                </div>
            @endif

            <div class="card">
                <div class="card-header"><h2>Status history</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            @forelse ($quotation->statusHistory as $entry)
                                <tr>
                                    <td class="text-muted-2" style="font-size: .8rem; width: 150px;">
                                        {{ \App\Support\Format::dt($entry->created_at, 'd M Y H:i') }}
                                    </td>
                                    <td>
                                        @if ($entry->from_status)
                                            <span class="text-muted-2">{{ \App\Models\Quotation::STATUSES[$entry->from_status] ?? $entry->from_status }}</span>
                                            <i class="bi bi-arrow-right mx-1" style="font-size: .7rem;"></i>
                                        @endif
                                        <span class="fw-650">{{ \App\Models\Quotation::STATUSES[$entry->to_status] ?? $entry->to_status }}</span>
                                        @if ($entry->reason)
                                            <div class="text-muted-2" style="font-size: .78rem;">{{ $entry->reason }}</div>
                                        @endif
                                    </td>
                                    <td class="text-muted-2 text-end" style="font-size: .78rem;">{{ $entry->changedBy?->name }}</td>
                                </tr>
                            @empty
                                <tr><td class="text-center text-muted-2 py-3">Nothing recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            {{-- Workflow actions --}}
            <div class="card mb-3 no-print">
                <div class="card-header"><h2>Workflow</h2></div>
                <div class="card-body d-grid gap-2">
                    @php
                        $next = match ($quotation->status) {
                            'draft' => [['sent', 'Mark as sent to the customer', 'primary', 'send']],
                            'sent' => [
                                ['approved', 'Customer approved', 'accent', 'check-lg'],
                                ['rejected', 'Customer rejected', 'outline-danger', 'x-lg'],
                            ],
                            'rejected' => [['sent', 'Send again', 'outline-secondary', 'send']],
                            default => [],
                        };
                    @endphp

                    @forelse ($next as [$status, $label, $variant, $icon])
                        @if ($status === 'rejected')
                            <button class="btn btn-{{ $variant }}" type="button"
                                    data-bs-toggle="modal" data-bs-target="#reject-modal">
                                <i class="bi bi-{{ $icon }} me-1"></i> {{ $label }}
                            </button>
                        @else
                            <form method="POST" action="{{ route('quotations.status', $quotation) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="{{ $status }}">
                                <button type="submit" class="btn btn-{{ $variant }} w-100">
                                    <i class="bi bi-{{ $icon }} me-1"></i> {{ $label }}
                                </button>
                            </form>
                        @endif
                    @empty
                        <p class="text-muted-2 mb-0" style="font-size: .84rem;">
                            No further workflow steps from {{ strtolower($quotation->statusLabel()) }}.
                        </p>
                    @endforelse

                    @can('quotations.create')
                        @if ($quotation->status !== 'converted')
                            <form method="POST" action="{{ route('quotations.revise', $quotation) }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-secondary w-100">
                                    <i class="bi bi-files me-1"></i> Create a revision
                                </button>
                            </form>
                        @endif
                    @endcan
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><h2>Details</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            @foreach ([
                                'Booking account' => $quotation->billingEntity?->name,
                                'Mode' => \App\Models\Job::OPERATION_TYPES[$quotation->operation_type] ?? null,
                                'Type' => ucfirst($quotation->shipment_type),
                                'Trade lane' => $quotation->tradeLane?->name,
                                'Cargo' => $quotation->cargo?->name,
                                'Vehicles' => $quotation->vehicleSummary(),
                                'Loading point' => $quotation->loading_point,
                                'Delivery point' => $quotation->delivery_point,
                                'Exchange rate' => $quotation->exchange_rate,
                            ] as $label => $value)
                                <tr>
                                    <td class="text-muted-2" style="width: 46%;">{{ $label }}</td>
                                    <td class="fw-650">{{ filled($value) ? $value : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @if ($versions->count() > 1)
                <div class="card">
                    <div class="card-header"><h2>Revisions</h2></div>
                    <div class="table-wrap">
                        <table class="table">
                            <tbody>
                                @foreach ($versions as $version)
                                    <tr>
                                        <td>
                                            <a href="{{ route('quotations.show', $version) }}"
                                               class="{{ $version->id === $quotation->id ? 'fw-650' : 'table-link' }} num">
                                                v{{ $version->version }} &middot; {{ $version->quotation_no }}
                                            </a>
                                        </td>
                                        <td class="text-end">
                                            <span class="badge-soft badge-{{ \App\Support\Format::statusTone($version->status) }}">
                                                {{ $version->statusLabel() }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="modal fade" id="reject-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('quotations.status', $quotation) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="rejected">
                <div class="modal-header">
                    <h5 class="modal-title">Record a rejection</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="reject-reason">Why was it rejected?</label>
                    <textarea id="reject-reason" name="reason" rows="3" class="form-control" required
                              placeholder="Price, transit time, lost to a competitor…"></textarea>
                    <div class="form-text" style="font-size: .74rem;">This feeds the win/loss report.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-accent">Record rejection</button>
                </div>
            </form>
        </div>
    </div>
@endsection
