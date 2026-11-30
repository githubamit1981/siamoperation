@extends('layouts.app')

@section('title', 'Customer sign-ups')

@section('content')
    @include('customer-portal._tabs')

    @include('customer-portal._filter', ['route' => 'customer-portal.signups', 'options' => ['pending' => 'Waiting for approval', 'unverified' => 'Email not confirmed', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All']])

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Company</th><th>Contact</th><th class="d-none d-md-table-cell">GSTIN / PAN</th><th class="d-none d-lg-table-cell">Signed up</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($signups as $signup)
                        @php $existing = $signup->existingCustomer(); @endphp
                        <tr>
                            <td>
                                <strong>{{ $signup->company_name }}</strong>
                                @if ($existing && $signup->status === 'pending')
                                    <div><span class="badge-soft badge-amber" style="font-size:.7rem;"><i class="bi bi-exclamation-triangle"></i> Existing customer: {{ $existing->name }}</span></div>
                                @endif
                            </td>
                            <td>{{ $signup->contact_name }}<div class="text-muted-2" style="font-size:.74rem;">{{ $signup->email }} &middot; {{ $signup->mobile }}</div></td>
                            <td class="d-none d-md-table-cell num">{{ $signup->gstin ?: '-' }}<div class="text-muted-2" style="font-size:.74rem;">{{ $signup->pan }}</div></td>
                            <td class="d-none d-lg-table-cell num">@shortdate($signup->created_at)</td>
                            <td><span class="badge-soft badge-{{ ['unverified' => 'grey', 'pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$signup->status] ?? 'grey' }}">{{ $signup->statusLabel() }}</span></td>
                            <td class="text-end"><a href="{{ route('customer-portal.signups.show', $signup) }}" class="btn btn-sm btn-outline-primary">{{ $signup->status === 'pending' ? 'Review' : 'Open' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty-state"><i class="bi bi-person-plus"></i><p>No sign-ups here.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $signups->links() }}</div>
@endsection
