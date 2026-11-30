@extends('layouts.customer-auth')

@section('title', 'Check your email')

@section('content')
    <div class="cp-eyebrow"><i class="bi bi-envelope-check"></i> Almost there</div>
    <h1 class="cp-title">Check your email</h1>
    <p class="cp-subtitle">
        We have sent a confirmation link{{ $email ? ' to ' . $email : '' }}. Open it to confirm your address;
        after that our team reviews your request and emails you once your account is approved.
    </p>
    <div class="alert alert-info mb-0">
        Did not get it? Check your spam folder. The link is valid for {{ \App\Http\Controllers\Portal\CustomerAccountController::VERIFY_HOURS }} hours;
        if it has expired, simply sign up again with the same email.
    </div>
    <div class="cp-alt"><a href="{{ route('customer.login') }}">Back to sign in</a></div>
@endsection
