@extends('layouts.customer-auth')

@section('title', 'Email confirmed')

@section('content')
    @if ($signup->status === \App\Models\CustomerSignup::APPROVED)
        <div class="cp-eyebrow"><i class="bi bi-check2-circle"></i> Account request</div>
        <h1 class="cp-title">Your account is ready</h1>
        <p class="cp-subtitle">Your account has already been approved. You can sign in now.</p>
        <a href="{{ route('customer.login') }}" class="btn btn-primary w-100">Sign in</a>
    @elseif ($signup->status === \App\Models\CustomerSignup::REJECTED)
        <div class="cp-eyebrow"><i class="bi bi-info-circle"></i> Account request</div>
        <h1 class="cp-title">Account request</h1>
        <p class="cp-subtitle">This account request was not approved. Please contact us if you think this is a mistake.</p>
    @else
        <div class="cp-eyebrow"><i class="bi bi-check2-circle"></i> Account request</div>
        <h1 class="cp-title">Email confirmed</h1>
        <p class="cp-subtitle">
            Thank you, {{ $signup->contact_name }}. Your request for <strong>{{ $signup->company_name }}</strong> is now with our team.
            We will email you at {{ $signup->email }} as soon as it is approved, usually within one working day.
        </p>
    @endif
    <div class="cp-alt"><a href="{{ route('customer.login') }}">Customer sign in</a></div>
@endsection
