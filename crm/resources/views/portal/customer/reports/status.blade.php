@extends('layouts.portal')

@section('title', 'Daily status')

@section('content')
    <div class="page-head">
        <div><h1>Daily status</h1><p>Every truck, container and wagon still on the move, as of {{ now()->format('d M Y, H:i') }}.</p></div>
        <div class="d-flex gap-2">
            <a data-download data-share href="{{ route('portal.reports.status', ['export' => 'xlsx']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1"></i> Excel</a>
            <a href="{{ route('portal.reports') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Reports</a>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Unit</th><th class="d-none d-md-table-cell">Route</th><th>Last step</th><th>Next step</th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr class="{{ $r['delayed'] ? 'table-danger' : '' }}">
                            <td><span class="fw-650 num">{{ $r['unit_no'] }}</span><div class="text-muted-2" style="font-size:.74rem;"><a href="{{ route('portal.job', $r['unit']->job_id) }}">{{ $r['job_no'] }}</a>@if ($r['lr_no']) &middot; LR {{ $r['lr_no'] }}@endif</div></td>
                            <td class="d-none d-md-table-cell" style="font-size:.84rem;">{{ $r['route'] ?: '—' }}</td>
                            <td style="font-size:.84rem;">{{ $r['last'] ?? 'Not started' }}@if ($r['last_on'])<div class="text-muted-2 num" style="font-size:.74rem;">{{ $r['last_on']->format('d M') }}</div>@endif</td>
                            <td style="font-size:.84rem;">{{ $r['next'] ?? '—' }}@if ($r['next_due'])<div class="num {{ $r['delayed'] ? 'text-danger' : 'text-muted-2' }}" style="font-size:.74rem;">due {{ $r['next_due']->format('d M') }}</div>@endif
                                @if ($r['delayed'])<div class="text-danger" style="font-size:.74rem;"><i class="bi bi-hourglass-split"></i> Behind schedule</div>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted-2 py-5">Nothing on the move right now.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
