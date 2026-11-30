@extends('layouts.app')

@section('title', 'Customer Login')

@php $url = route('customer.login'); @endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Customer Login</h1>
            <p>The page your customers use to sign in to the customer portal.</p>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-8">
            <div class="card mb-3">
                <div class="card-header"><h2><i class="bi bi-link-45deg me-1"></i> Customer sign-in address</h2></div>
                <div class="card-body">
                    <div class="input-group">
                        <input type="text" class="form-control" value="{{ $url }}" readonly id="customer-login-url" aria-label="Customer sign-in address">
                        <button type="button" class="btn btn-accent" data-copy-target="customer-login-url"><i class="bi bi-clipboard me-1"></i> <span>Copy link</span></button>
                    </div>
                    <p class="text-muted-2 mt-2 mb-0" style="font-size: .82rem;">Share this link with customers, or put it on the website.</p>
                </div>
            </div>

            <div class="dash-note dash-note--amber mb-3">
                <i class="bi bi-incognito"></i>
                <span>
                    <strong>This browser is signed in as staff ({{ auth()->user()->name }}), so the customer page cannot open here.</strong>
                    Signing in as a customer would sign you out of the staff side. To see the customer page, copy the link above and open it in a
                    <strong>private window</strong>, or in another browser:
                </span>
            </div>

            <div class="card">
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex gap-3 align-items-center"><i class="bi bi-browser-chrome fs-5"></i><span><strong>Chrome / Edge:</strong> press <kbd>Ctrl</kbd> + <kbd>Shift</kbd> + <kbd>N</kbd>, then paste the link</span></div>
                    <div class="list-group-item d-flex gap-3 align-items-center"><i class="bi bi-browser-firefox fs-5"></i><span><strong>Firefox:</strong> press <kbd>Ctrl</kbd> + <kbd>Shift</kbd> + <kbd>P</kbd>, then paste the link</span></div>
                    <div class="list-group-item d-flex gap-3 align-items-center"><i class="bi bi-browser-safari fs-5"></i><span><strong>Safari (Mac):</strong> press <kbd>&#8984;</kbd> + <kbd>Shift</kbd> + <kbd>N</kbd>, then paste the link</span></div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-copy-target]').forEach(function (button) {
            button.addEventListener('click', function () {
                var input = document.getElementById(button.getAttribute('data-copy-target'));
                var done = function () {
                    var label = button.querySelector('span');
                    label.textContent = 'Copied';
                    setTimeout(function () { label.textContent = 'Copy link'; }, 2000);
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(input.value).then(done);
                } else {
                    input.select();
                    document.execCommand('copy');
                    done();
                }
            });
        });
    </script>
@endpush
