@extends('layouts.app')

@section('title', 'Billing approvals')

@section('content')
    <div class="page-head">
        <div>
            <h1>Billing approvals</h1>
            <p>Jobs whose cost sheet margin is negative cannot be billed on a tax invoice until you approve. One approval covers the job, unless the loss grows later.</p>
        </div>
        <a href="{{ route('cost-sheets.index', ['only' => 'loss']) }}" class="btn btn-outline-secondary">
            <i class="bi bi-graph-down-arrow me-1"></i> All loss-making jobs
        </a>
    </div>

    <div class="card mb-3">
        <div class="card-header">
            <h2>Waiting for you</h2>
            <span class="badge-soft {{ $waiting->isEmpty() ? 'badge-green' : 'badge-red' }}">{{ $waiting->count() }}</span>
        </div>
        @forelse ($waiting as $row)
            @php
                $sheet = $row->job?->costSheet;
                $now = round((float) ($sheet?->grand_total_inr ?? 0), 2);
            @endphp
            <div class="card-body border-top">
                <div class="row g-3">
                    <div class="col-lg-7">
                        <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
                            <a href="{{ route('jobs.show', $row->job) }}" class="table-link num fw-650">{{ $row->job?->job_no }}</a>
                            <span class="text-muted-2">{{ $row->job?->customer?->name }}</span>
                        </div>
                        <div class="num" style="font-size: .9rem;">
                            Revenue ₹ @money($sheet?->revenue_total_inr) − cost ₹ @money($sheet?->cost_total_inr) =
                            <strong class="{{ $now < 0 ? 'text-danger' : 'text-success' }}">₹ @money($now)</strong>
                            @if ($sheet) ({{ round((float) $sheet->margin_percent, 1) }}%) @endif
                            @if (abs($now - (float) $row->margin_inr) > 1)
                                <span class="text-muted-2" style="font-size: .8rem;">· was ₹ @money($row->margin_inr) when asked</span>
                            @endif
                            @if ($now >= 0)
                                <span class="badge-soft badge-green ms-1">No longer a loss: no approval needed</span>
                            @endif
                        </div>
                        <div class="mt-1" style="font-size: .88rem;">
                            <i class="bi bi-chat-left-quote me-1 text-muted-2"></i>“{{ $row->request_note }}”
                            <span class="text-muted-2">— {{ $row->requester?->name ?? '—' }}, @shortdate($row->created_at)</span>
                        </div>
                        <div class="mt-2 d-flex gap-2 flex-wrap">
                            @if ($sheet)
                                <a href="{{ route('cost-sheets.show', $sheet) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calculator me-1"></i> Cost sheet</a>
                            @endif
                            <a href="{{ route('jobs.statement', $row->job) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-journal-text me-1"></i> Job statement</a>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <form method="POST" action="{{ route('billing-approvals.decide', $row->job) }}" class="row g-2">
                            @csrf
                            <div class="col-12">
                                <label class="form-label" for="note-{{ $row->id }}">Your note</label>
                                <input id="note-{{ $row->id }}" type="text" name="note" maxlength="500" class="form-control form-control-sm" required
                                       placeholder="Why it may (or may not) be billed at a loss">
                            </div>
                            <div class="col-6 d-grid">
                                <button type="submit" name="decision" value="approve" class="btn btn-sm btn-success"><i class="bi bi-check-lg me-1"></i> Approve</button>
                            </div>
                            <div class="col-6 d-grid">
                                <button type="submit" name="decision" value="reject" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg me-1"></i> Reject</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="card-body">
                <div class="empty-state">
                    <i class="bi bi-shield-check"></i>
                    <p>Nothing waiting. Requests appear here when someone asks to bill a loss-making job.</p>
                </div>
            </div>
        @endforelse
    </div>

    <div class="card">
        <div class="card-header"><h2>Recent decisions</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Job</th>
                        <th>Decision</th>
                        <th class="text-end">Margin approved</th>
                        <th class="d-none d-md-table-cell">Note</th>
                        <th class="d-none d-lg-table-cell">Asked by</th>
                        <th>Decided</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recent as $row)
                        <tr>
                            <td>
                                <a href="{{ route('jobs.show', $row->job) }}" class="table-link num">{{ $row->job?->job_no }}</a>
                                <div class="text-muted-2" style="font-size: .74rem;">{{ $row->job?->customer?->name }}</div>
                            </td>
                            <td><span class="badge-soft {{ $row->status === 'approved' ? 'badge-green' : 'badge-red' }}">{{ ucfirst($row->status) }}</span></td>
                            <td class="text-end num">₹ @money($row->margin_inr)</td>
                            <td class="d-none d-md-table-cell" style="font-size: .84rem;">{{ $row->decision_note }}</td>
                            <td class="d-none d-lg-table-cell text-muted-2" style="font-size: .82rem;">
                                {{ $row->requester?->name ?? '—' }}
                                @if ($row->request_note && $row->requested_by !== $row->decided_by)<div title="{{ $row->request_note }}">“{{ \Illuminate\Support\Str::limit($row->request_note, 60) }}”</div>@endif
                            </td>
                            <td class="text-muted-2" style="font-size: .82rem;">{{ $row->decider?->name }}<div>@shortdate($row->decided_at)</div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted-2 py-4">No decisions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
