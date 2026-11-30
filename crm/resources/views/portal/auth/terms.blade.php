@extends('layouts.customer-auth')

@section('title', 'Terms of use and privacy notice')

{{--
    STARTING DRAFT. Have this reviewed by Example Logistics' legal adviser before the portal goes live, and change
    CustomerSignup::TERMS_VERSION whenever the wording changes, so each customer's recorded consent says which version they accepted.
--}}
@section('width', '760px')

@section('content')
    <div class="cp-eyebrow"><i class="bi bi-shield-check"></i> Terms &amp; privacy</div>
    <h1 class="cp-title">Terms of use and privacy notice</h1>
    <p class="text-muted-2" style="font-size:.8rem;">Version {{ \App\Models\CustomerSignup::TERMS_VERSION }}</p>

    <div style="font-size:.88rem; line-height:1.55;">
        <h6 class="mt-3">Using the customer portal</h6>
        <ul>
            <li>The portal is for the company named on the account, to follow its shipments with Example Logistics Private Limited and to exchange the documents that go with them.</li>
            <li>Keep your password to yourself. You are responsible for what is done with your account; tell us at once if you think someone else has used it.</li>
            <li>Shipment status, dates and documents are shown as recorded by our team. They are information, not a guarantee of delivery times; the terms of your quotation and the consignment note apply to each shipment.</li>
            <li>Upload only documents your company is entitled to share with us. We may decline any document.</li>
            <li>We may suspend an account that is misused, and we may change the portal or these terms; the version you accepted is recorded with your account.</li>
        </ul>

        <h6 class="mt-3">Your personal data</h6>
        <ul>
            <li><strong>What we collect:</strong> your name, work email, mobile number, and your company's address, GSTIN, PAN, IEC and any KYC documents you upload; and a record of your sign-ins and of what you download or upload.</li>
            <li><strong>Why:</strong> to verify and run your company's account, to contact you about your shipments, documents and invoices, and to keep the portal secure.</li>
            <li><strong>Who sees it:</strong> Example Logistics staff who handle your account, and service providers that host our systems or send our emails on our behalf. We do not sell it.</li>
            <li><strong>How long:</strong> while your company's account is active, and afterwards for as long as the law requires us to keep business and tax records.</li>
            <li><strong>Your rights:</strong> you may ask to see, correct or erase your personal data, withdraw this consent, or raise a grievance, by writing to us. Withdrawing consent closes the account.</li>
        </ul>
        <p class="mb-0">Contact: Example Logistics Private Limited, Kolkata, India.</p>
    </div>

    <div class="cp-alt"><a href="{{ route('customer.signup') }}">Back to sign-up</a> &middot; <a href="{{ route('customer.login') }}">Sign in</a></div>
@endsection
