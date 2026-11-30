@extends('layouts.customer-auth')

@section('title', 'Create a customer account')

@section('width', '720px')

@section('top-link')
    <a href="{{ route('customer.login') }}">Sign in</a>
@endsection

@section('content')
    <div class="cp-eyebrow"><i class="bi bi-person-plus"></i> New customer</div>
    <h1 class="cp-title">Create a customer account</h1>
    <p class="cp-subtitle mb-3">Tell us about your company. It takes about two minutes.</p>

    {{-- What happens after pressing the button, so nobody wonders why they cannot sign in straight away. --}}
    <div class="d-flex flex-wrap gap-2 mb-4" style="font-size:.8rem;">
        @foreach (['Your details', 'Confirm your email', 'Our team approves'] as $i => $step)
            <span class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill" style="background: var(--cp-teal-soft); color: var(--cp-teal-dark);">
                <strong>{{ $i + 1 }}</strong> {{ $step }}
            </span>
            @if (! $loop->last)<i class="bi bi-chevron-right align-self-center text-muted"></i>@endif
        @endforeach
    </div>

    @if ($errors->any())
        <div class="alert alert-danger d-flex gap-2" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><span>Please check the highlighted fields.</span></div>
    @endif

    <form method="POST" action="{{ route('customer.signup.store') }}" enctype="multipart/form-data" novalidate>
        @csrf
        {{-- Left empty by people; a bot fills it in. --}}
        <div style="position:absolute;left:-9999px;" aria-hidden="true">
            <label for="website">Website</label>
            <input id="website" type="text" name="website" tabindex="-1" autocomplete="off">
        </div>

        <div class="cp-section">Company</div>
        <div class="row g-2 mb-3">
            <div class="col-12">
                <label class="form-label" for="company_name">Company name <span class="text-danger">*</span></label>
                <input id="company_name" name="company_name" value="{{ old('company_name') }}" class="form-control @error('company_name') is-invalid @enderror" required>
                @error('company_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="gstin">GSTIN</label>
                <input id="gstin" name="gstin" value="{{ old('gstin') }}" maxlength="15" class="form-control text-uppercase @error('gstin') is-invalid @enderror" placeholder="15 characters">
                @error('gstin') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="pan">PAN</label>
                <input id="pan" name="pan" value="{{ old('pan') }}" maxlength="10" class="form-control text-uppercase @error('pan') is-invalid @enderror">
                @error('pan') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-12 form-text mt-0" style="font-size:.76rem;">For a company in India, enter the GSTIN, or the PAN if it has no GSTIN. Not needed for a company abroad.</div>
            <div class="col-md-6">
                <label class="form-label" for="udyam_no">Udyam (MSME) number <span class="text-muted-2 fw-normal">(if registered)</span></label>
                <input id="udyam_no" name="udyam_no" value="{{ old('udyam_no') }}" maxlength="30" class="form-control text-uppercase @error('udyam_no') is-invalid @enderror" placeholder="UDYAM-WB-10-0039729">
                @error('udyam_no') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="msme_category">MSME category</label>
                <select id="msme_category" name="msme_category" class="form-select @error('msme_category') is-invalid @enderror">
                    <option value="">Select</option>
                    @foreach (\App\Support\TaxIds::MSME_CATEGORIES as $value => $label)
                        <option value="{{ $value }}" @selected(old('msme_category') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('msme_category') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-12">
                <label class="form-label" for="address">Address <span class="text-danger">*</span></label>
                <input id="address" name="address" value="{{ old('address') }}" class="form-control @error('address') is-invalid @enderror" required>
                @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="f-country_id">Country <span class="text-danger">*</span></label>
                <select id="f-country_id" name="country_id" class="form-select @error('country_id') is-invalid @enderror" required>
                    @foreach ($countries as $country)
                        <option value="{{ $country->id }}" data-iso2="{{ $country->iso2 }}" @selected((int) old('country_id', $defaultCountryId) === $country->id)>{{ $country->name }}</option>
                    @endforeach
                </select>
                @error('country_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="f-country_state">State / province</label>
                <input id="f-country_state" name="country_state" value="{{ old('country_state') }}" maxlength="191" autocomplete="off"
                       data-geo="state" data-geo-country-field="f-country_id" class="form-control @error('country_state') is-invalid @enderror" placeholder="Click to choose, or type">
                <input type="hidden" name="country_state_geocode" data-geo-code-for="f-country_state" value="{{ old('country_state_geocode') }}">
                @error('country_state') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="f-city">City <span class="text-danger">*</span></label>
                <input id="f-city" name="city" value="{{ old('city') }}" maxlength="120" autocomplete="off" required
                       data-geo="city" data-geo-country-field="f-country_id" data-geo-state-field="f-country_state" class="form-control @error('city') is-invalid @enderror" placeholder="Click to choose, or type">
                @error('city') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="pincode">PIN / postal code</label>
                <input id="pincode" name="pincode" value="{{ old('pincode') }}" maxlength="20" class="form-control">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="iec">IEC <span class="text-muted-2">(importers / exporters)</span></label>
                <input id="iec" name="iec" value="{{ old('iec') }}" class="form-control">
            </div>
        </div>

        <div class="cp-section">Contact person and sign-in</div>
        <div class="row g-2 mb-3">
            <div class="col-md-6">
                <label class="form-label" for="contact_name">Your name <span class="text-danger">*</span></label>
                <input id="contact_name" name="contact_name" value="{{ old('contact_name') }}" class="form-control @error('contact_name') is-invalid @enderror" required>
                @error('contact_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="mobile">Mobile <span class="text-danger">*</span></label>
                <input id="mobile" name="mobile" value="{{ old('mobile') }}" inputmode="tel" class="form-control @error('mobile') is-invalid @enderror" required>
                @error('mobile') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-12">
                <label class="form-label" for="email">Business email <span class="text-danger">*</span></label>
                <div class="cp-field"><i class="bi bi-envelope"></i>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" class="form-control @error('email') is-invalid @enderror" placeholder="you@yourcompany.com" required></div>
                @error('email') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="password">Password <span class="text-danger">*</span></label>
                <div class="cp-field"><i class="bi bi-lock"></i>
                    <input id="password" type="password" name="password" autocomplete="new-password" class="form-control pe-5 @error('password') is-invalid @enderror" required>
                    <button type="button" class="cp-eye" data-cp-eye="password" aria-label="Show password"><i class="bi bi-eye"></i></button></div>
                @error('password') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="password_confirmation">Repeat password <span class="text-danger">*</span></label>
                <div class="cp-field"><i class="bi bi-lock-fill"></i>
                    <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" class="form-control" required></div>
            </div>
            <div class="col-12 form-text mt-0" style="font-size:.76rem;">At least 10 characters, with letters, numbers and a symbol.</div>
        </div>

        <div class="cp-section">KYC documents <span class="text-lowercase">(optional, speeds up approval)</span></div>
        <div class="row g-2 mb-3">
            <div class="col-md-6">
                <label class="form-label" for="gst_certificate">GST certificate</label>
                <input id="gst_certificate" type="file" name="gst_certificate" accept=".pdf,.jpg,.jpeg,.png" class="form-control @error('gst_certificate') is-invalid @enderror">
                @error('gst_certificate') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="pan_card">PAN card</label>
                <input id="pan_card" type="file" name="pan_card" accept=".pdf,.jpg,.jpeg,.png" class="form-control @error('pan_card') is-invalid @enderror">
                @error('pan_card') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-12 form-text mt-0" style="font-size:.76rem;">PDF, JPG or PNG, up to 200 KB each.</div>
        </div>

        <div class="form-check mb-4">
            <input class="form-check-input @error('terms') is-invalid @enderror" type="checkbox" name="terms" value="1" id="terms" @checked(old('terms'))>
            <label class="form-check-label" for="terms">
                I agree to the <a href="{{ route('customer.terms') }}" target="_blank">terms of use and privacy notice</a>, and to my details being used to manage my company's account.
            </label>
            @error('terms') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
        </div>

        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-person-check me-1"></i> Create account</button>
    </form>

    <div class="cp-alt">Already have an account? <a href="{{ route('customer.login') }}">Sign in</a></div>
@endsection

@push('scripts')
    @include('portal.auth._eye')
    @include('partials.geo-lookup', ['stateUrl' => route('customer.geo.states'), 'cityUrl' => route('customer.geo.cities')])
@endpush
