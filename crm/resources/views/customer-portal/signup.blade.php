@extends('layouts.app')

@section('title', 'Sign-up: ' . $signup->company_name)

@section('content')
    @include('customer-portal._tabs')

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header">
                    <h2>{{ $signup->company_name }}</h2>
                    <span class="badge-soft badge-{{ ['unverified' => 'grey', 'pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$signup->status] ?? 'grey' }}">{{ $signup->statusLabel() }}</span>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            @foreach ([
                                'GSTIN' => $signup->gstin, 'PAN' => $signup->pan,
                                'Udyam (MSME)' => $signup->udyam_no ? $signup->udyam_no . ($signup->msme_category ? ' (' . ucfirst($signup->msme_category) . ')' : '') : null, 'IEC' => $signup->iec,
                                'Address' => trim($signup->address . ', ' . $signup->city . ($signup->stateLabel() ? ', ' . $signup->stateLabel() : '') . ' ' . $signup->pincode, ', '),
                                'Country' => $signup->country?->name ?? 'India',
                                'Contact' => $signup->contact_name, 'Email' => $signup->email, 'Mobile' => $signup->mobile,
                                'Email confirmed' => $signup->email_verified_at ? \App\Support\Format::date($signup->email_verified_at) . ' ' . $signup->email_verified_at->format('H:i') : 'Not yet',
                                'Terms accepted' => $signup->terms_accepted_at ? $signup->terms_accepted_at->format('d M Y H:i') . ' from ' . $signup->terms_ip . ' (version ' . $signup->terms_version . ')' : '-',
                                'Signed up' => $signup->created_at->format('d M Y H:i'),
                            ] as $label => $value)
                                <tr><td class="text-muted-2" style="width:34%;">{{ $label }}</td><td class="num">{{ filled($value) ? $value : '-' }}</td></tr>
                            @endforeach
                            <tr>
                                <td class="text-muted-2">KYC documents</td>
                                <td>
                                    @forelse (array_filter(['gst_certificate' => 'GST certificate', 'pan_card' => 'PAN card'], fn ($l, $f) => $signup->{$f . '_path'}, ARRAY_FILTER_USE_BOTH) as $file => $label)
                                        <a data-download href="{{ route('customer-portal.signups.kyc', [$signup, $file]) }}" class="me-3"><i class="bi bi-download"></i> {{ $label }}</a>
                                    @empty
                                        <span class="text-muted-2">None uploaded</span>
                                    @endforelse
                                </td>
                            </tr>
                            @if ($signup->decided_at)
                                <tr><td class="text-muted-2">Decided</td><td>{{ $signup->decided_at->format('d M Y H:i') }} by {{ $signup->decidedBy?->name }}@if ($signup->rejection_reason)<div class="text-danger" style="font-size:.84rem;">{{ $signup->rejection_reason }}</div>@endif</td></tr>
                            @endif
                            @if ($signup->customer)
                                <tr><td class="text-muted-2">Customer</td><td><strong>{{ $signup->customer->name }}</strong> {{ $signup->linked_existing ? '(linked to the existing customer)' : '(created on approval)' }}</td></tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            @if ($signup->status === 'pending')
                {{-- GSTIN is public: approving onto an existing customer hands this person its data, so the approver checks first. --}}
                @if ($existing)
                    <div class="card mb-3 border-warning">
                        <div class="card-header"><h2><i class="bi bi-exclamation-triangle text-warning me-1"></i> Existing customer</h2></div>
                        <div class="card-body" style="font-size:.88rem;">
                            <p class="mb-2">Approving gives this person access to <strong>{{ $existing->name }}</strong>:
                                <strong>{{ $exposure['jobs'] }}</strong> {{ \Illuminate\Support\Str::plural('shipment', $exposure['jobs']) }} and
                                <strong>₹ {{ \App\Support\Format::money($exposure['outstanding']) }}</strong> outstanding, with all its documents and invoices.</p>
                            <p class="mb-2">Anyone can find a company's GSTIN, so check the person really works there before approving.</p>
                            <ul class="mb-2 ps-3">
                                <li>On file: {{ $existing->email ?: 'no email' }} &middot; {{ $existing->phone ?: 'no phone' }}</li>
                                <li>Email domain:
                                    @if ($domainMatches === true)<span class="text-success"><i class="bi bi-check-circle"></i> matches the one on file</span>
                                    @elseif ($domainMatches === false)<span class="text-danger"><i class="bi bi-x-circle"></i> different from the one on file. Call the customer to confirm.</span>
                                    @else<span class="text-muted-2">nothing on file to compare</span>@endif
                                </li>
                            </ul>
                            @if ($existingLogins->isNotEmpty())
                                <p class="mb-1">Logins it already has ({{ $existingLogins->count() }} of {{ \App\Services\Portal\PortalLogins::max() }}):</p>
                                <ul class="mb-2 ps-3">
                                    @foreach ($existingLogins as $other)
                                        <li>{{ $other->name }} &middot; {{ $other->email }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            @if ($loginsFull)
                                <div class="alert alert-danger py-2 mb-0">{{ $existing->name }} already has the most portal logins allowed, so this request can only be rejected. Deactivate one of its logins first, or raise the limit in Settings &rsaquo; Customer portal.</div>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="alert alert-info" style="font-size:.86rem;">No customer with this GSTIN yet. Approving creates <strong>{{ $signup->company_name }}</strong> as a new, approved customer and gives the login to it.</div>
                @endif

                @can('customer_portal.approve')
                    @unless ($loginsFull)
                        <form method="POST" action="{{ route('customer-portal.signups.approve', $signup) }}" class="card mb-3">
                            @csrf
                            <div class="card-body">
                                @if ($existing)
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="checkbox" name="confirmed_representative" value="1" id="confirmed_representative" required>
                                        <label class="form-check-label" for="confirmed_representative">I have confirmed that {{ $signup->contact_name }} represents {{ $existing->name }}.</label>
                                    </div>
                                @endif
                                <button class="btn btn-success w-100"><i class="bi bi-check-lg me-1"></i> Approve and email them</button>
                            </div>
                        </form>
                    @endunless

                    <form method="POST" action="{{ route('customer-portal.signups.reject', $signup) }}" class="card">
                        @csrf
                        <div class="card-body">
                            <label class="form-label" for="reason">Reject, with a reason the applicant will see <span class="text-danger">*</span></label>
                            <textarea id="reason" name="reason" rows="2" class="form-control mb-2 @error('reason') is-invalid @enderror" required>{{ old('reason') }}</textarea>
                            @error('reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <button class="btn btn-outline-danger w-100"><i class="bi bi-x-lg me-1"></i> Reject</button>
                        </div>
                    </form>
                @else
                    <div class="alert alert-secondary" style="font-size:.86rem;">Only an administrator can approve or reject customer sign-ups.</div>
                @endcan
            @elseif ($signup->status === 'unverified')
                <div class="alert alert-secondary" style="font-size:.86rem;">The applicant has not confirmed their email yet. It comes up for approval once they do.</div>
            @endif
        </div>
    </div>
@endsection
