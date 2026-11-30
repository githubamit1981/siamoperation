@extends('layouts.app')

@section('title', 'Customer documents')

@section('content')
    @include('customer-portal._tabs')

    @include('customer-portal._filter', ['route' => 'customer-portal.uploads', 'options' => ['submitted' => 'To review', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'all' => 'All']])

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Document</th><th>Customer</th><th>Shipment</th><th class="d-none d-lg-table-cell">Sent</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($uploads as $upload)
                        <tr>
                            <td>
                                <a data-download href="{{ route('customer-portal.uploads.file', $upload) }}"><i class="bi bi-file-earmark-arrow-down"></i> <strong>{{ $upload->title }}</strong></a>
                                <div class="text-muted-2" style="font-size:.74rem;">{{ $upload->documentType?->name ?? 'Other' }} &middot; {{ $upload->original_name }} &middot; {{ number_format(($upload->size_bytes ?? 0) / 1024) }} KB</div>
                                @if ($upload->note)<div class="text-muted-2" style="font-size:.74rem;">"{{ $upload->note }}"</div>@endif
                            </td>
                            <td>{{ $upload->customer?->name }}<div class="text-muted-2" style="font-size:.74rem;">{{ $upload->uploadedBy?->name }}</div></td>
                            <td>
                                @if ($upload->job)
                                    <a href="{{ route('jobs.show', $upload->job) }}" class="table-link num">{{ $upload->job->job_no }}</a>
                                @else
                                    {{-- A company (KYC) document: accepting files it on the customer's record. --}}
                                    <span class="badge-soft badge-blue">Company KYC</span>
                                    @if ($upload->expires_on)<div class="text-muted-2" style="font-size: .74rem;">valid till @shortdate($upload->expires_on)</div>@endif
                                @endif
                            </td>
                            <td class="d-none d-lg-table-cell num">{{ $upload->created_at->format('d M H:i') }}</td>
                            <td>
                                <span class="badge-soft badge-{{ ['submitted' => 'amber', 'accepted' => 'green', 'rejected' => 'red'][$upload->status] }}">{{ $upload->statusLabel() }}</span>
                                @if ($upload->reviewedBy)<div class="text-muted-2" style="font-size:.72rem;">{{ $upload->reviewedBy->name }}</div>@endif
                                @if ($upload->rejection_reason)<div class="text-danger" style="font-size:.72rem;">{{ $upload->rejection_reason }}</div>@endif
                            </td>
                            <td class="text-end" style="min-width: 220px;">
                                @if ($upload->status === 'submitted')
                                    @can('customer_portal.edit')
                                        <form method="POST" action="{{ route('customer-portal.uploads.accept', $upload) }}" class="d-inline">@csrf<button class="btn btn-sm btn-success"><i class="bi bi-check-lg"></i> Accept</button></form>
                                        <form method="POST" action="{{ route('customer-portal.uploads.reject', $upload) }}" class="d-inline-flex gap-1 mt-1">
                                            @csrf
                                            <input name="reason" class="form-control form-control-sm" placeholder="Reason" required>
                                            <button class="btn btn-sm btn-outline-danger">Reject</button>
                                        </form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty-state"><i class="bi bi-file-earmark-arrow-up"></i><p>No documents here.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $uploads->links() }}</div>
@endsection
