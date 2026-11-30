@extends('layouts.app')

@section('title', 'Booking requests')

@section('content')
    <div class="page-head">
        <div>
            <h1>Booking requests</h1>
            <p>Bookings and quotation requests customers have sent from their portal. Start a job from a booking or a quotation from a quotation request, or decline it with a reason the customer will see.</p>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3 d-flex flex-wrap gap-2">
            @foreach (['new' => 'Waiting', 'converted' => 'Booked', 'quoted' => 'Quoted', 'declined' => 'Declined', 'all' => 'All'] as $value => $label)
                <a href="{{ route('booking-requests.index', ['status' => $value]) }}" class="btn btn-sm {{ $status === $value ? 'btn-primary' : 'btn-outline-secondary' }}">
                    {{ $label }} @if ($value !== 'all')<span class="num">({{ $counts[$value] ?? 0 }})</span>@endif
                </a>
            @endforeach
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Customer</th><th>Movement</th><th class="d-none d-md-table-cell">Cargo</th><th class="d-none d-lg-table-cell">Ready</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($requests as $req)
                        <tr>
                            <td>@if ($req->isQuote())<span class="badge-soft badge-blue">Quotation request</span><br>@endif<strong>{{ $req->customer?->name }}</strong><div class="text-muted-2" style="font-size: .74rem;">@shortdate($req->created_at)@if ($req->contact_name) &middot; {{ $req->contact_name }} {{ $req->contact_phone }}@endif</div></td>
                            <td>{{ $req->loading_point }} &rarr; {{ $req->delivery_point }}<div class="text-muted-2" style="font-size: .74rem;">{{ $req->modeLabel() }}, {{ ucfirst($req->shipment_type) }}, {{ $req->vehicles_needed }} {{ \Illuminate\Support\Str::plural('vehicle', $req->vehicles_needed) }}</div></td>
                            <td class="d-none d-md-table-cell">{{ $req->cargo_description }}@if ($req->weight)<div class="text-muted-2" style="font-size: .74rem;">{{ rtrim(rtrim(number_format((float) $req->weight, 3), '0'), '.') }} {{ $req->weight_type }}</div>@endif @if ($req->expected_volume)<div class="text-muted-2" style="font-size: .74rem;">Volume: {{ $req->expected_volume }}</div>@endif @if ($req->notes)<div class="text-muted-2" style="font-size: .74rem;">{{ \Illuminate\Support\Str::limit($req->notes, 80) }}</div>@endif
                                @foreach ($req->files as $file)<div style="font-size: .74rem;"><a data-download href="{{ route('booking-requests.file', $file->id) }}"><i class="bi bi-paperclip"></i>{{ $file->original_name }}</a></div>@endforeach</td>
                            <td class="d-none d-lg-table-cell num">{{ $req->ready_on ? \App\Support\Format::date($req->ready_on) : '-' }}</td>
                            <td>
                                <span class="badge-soft badge-{{ ['new' => 'amber', 'converted' => 'green', 'quoted' => 'green', 'declined' => 'red'][$req->status] ?? 'grey' }}">{{ \App\Models\BookingRequest::STATUSES[$req->status] }}</span>
                                @if ($req->job)<div><a href="{{ route('jobs.show', $req->job) }}" class="table-link num" style="font-size: .78rem;">{{ $req->job->job_no }}</a></div>@endif
                                @if ($req->quotation)<div><a href="{{ route('quotations.show', $req->quotation) }}" class="table-link num" style="font-size: .78rem;">{{ $req->quotation->quotation_no }}</a></div>@endif
                                @if ($req->response_note)<div class="text-muted-2" style="font-size: .74rem;">{{ $req->response_note }}</div>@endif
                            </td>
                            <td class="text-end">
                                @if ($req->status === 'new')
                                    @if ($req->isQuote())
                                        @can('quotations.create')
                                            <a href="{{ route('quotations.create', ['booking_request' => $req->id]) }}" class="btn btn-sm btn-primary">Start quotation</a>
                                        @endcan
                                    @endif
                                    @can('jobs.create')
                                        @unless ($req->isQuote())<a href="{{ route('jobs.create', ['booking_request' => $req->id]) }}" class="btn btn-sm btn-primary">Create job</a>@endunless
                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#decline-{{ $req->id }}">Decline</button>
                                        <div class="modal fade" id="decline-{{ $req->id }}" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog"><form class="modal-content text-start" method="POST" action="{{ route('booking-requests.decline', $req) }}">
                                                @csrf
                                                <div class="modal-header"><h5 class="modal-title">Decline this request</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                                <div class="modal-body"><label class="form-label" for="note-{{ $req->id }}">Reason (the customer will see it)</label><textarea id="note-{{ $req->id }}" name="response_note" rows="3" class="form-control" required minlength="5" maxlength="500"></textarea></div>
                                                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger" type="submit">Decline</button></div>
                                            </form></div>
                                        </div>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted-2 py-5">No requests here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $requests->links() }}</div>
@endsection
