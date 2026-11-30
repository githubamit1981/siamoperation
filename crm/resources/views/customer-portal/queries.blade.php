@extends('layouts.app')

@section('title', 'Customer queries')

@section('content')
    @include('customer-portal._tabs')

    @include('customer-portal._filter', ['route' => 'customer-portal.queries', 'options' => ['open' => 'Waiting for us', 'answered' => 'Answered', 'closed' => 'Closed', 'all' => 'All']])

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Query</th><th>Customer</th><th class="d-none d-md-table-cell">Shipment</th><th class="d-none d-lg-table-cell">Last message</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($queries as $query)
                        <tr>
                            <td><span class="num text-muted-2">{{ $query->reference() }}</span> <strong>{{ $query->subject }}</strong><div><span class="badge-soft badge-{{ in_array($query->type, ['shortage', 'damage'], true) ? 'red' : 'blue' }}" style="font-size:.7rem;">{{ $query->typeLabel() }}</span></div></td>
                            <td>{{ $query->customer?->name }}</td>
                            <td class="d-none d-md-table-cell">
                                @if ($query->job)<a href="{{ route('jobs.show', $query->job) }}" class="table-link num">{{ $query->job->job_no }}</a>@endif
                                @if ($query->unit)<div class="text-muted-2 num" style="font-size:.74rem;">{{ $query->unit->vehicle_no }}</div>@endif
                            </td>
                            <td class="d-none d-lg-table-cell num">{{ $query->last_message_at?->format('d M H:i') }}</td>
                            <td><span class="badge-soft badge-{{ ['open' => 'amber', 'answered' => 'blue', 'closed' => 'grey'][$query->status] }}">{{ $query->statusLabel() }}</span></td>
                            <td class="text-end"><a href="{{ route('customer-portal.queries.show', $query) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty-state"><i class="bi bi-chat-dots"></i><p>No queries here.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $queries->links() }}</div>
@endsection
