@extends('layouts.portal')

@section('title', 'Queries')

@section('content')
    <div class="page-head">
        <div><h1>Queries &amp; claims</h1><p>Questions about a shipment, delays, shortages or damage, and our replies.</p></div>
        <a href="{{ route('portal.queries.create') }}" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i> New query</a>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Query</th><th class="d-none d-md-table-cell">Shipment</th><th class="d-none d-md-table-cell">Last update</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($queries as $query)
                        <tr>
                            <td><a href="{{ route('portal.queries.show', $query->id) }}" class="table-link"><span class="num text-muted-2">{{ $query->reference() }}</span> {{ $query->subject }}</a><div class="text-muted-2" style="font-size:.74rem;">{{ $query->typeLabel() }}</div></td>
                            <td class="d-none d-md-table-cell num">{{ $query->job?->job_no ?? '—' }}@if ($query->unit)<div class="text-muted-2" style="font-size:.74rem;">{{ $query->unit->vehicle_no }}</div>@endif</td>
                            <td class="d-none d-md-table-cell num">{{ $query->last_message_at?->format('d M Y H:i') }}</td>
                            <td><span class="badge-soft badge-{{ ['open' => 'amber', 'answered' => 'blue', 'closed' => 'grey'][$query->status] }}">{{ ['open' => 'With us', 'answered' => 'We replied', 'closed' => 'Closed'][$query->status] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted-2 py-5">No queries yet. Use "New query" to ask us anything about a shipment.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body pt-3">{{ $queries->links() }}</div>
    </div>
@endsection
