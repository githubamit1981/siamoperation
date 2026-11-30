@extends(auth()->user()->isPortalUser() ? 'layouts.portal' : 'layouts.app')

@section('title', 'My profile')

@section('content')
    <div class="page-head">
        <div>
            <h1>My profile</h1>
            <p>{{ $user->email }}</p>
        </div>
        <a href="{{ route('password.change') }}" class="btn btn-outline-secondary">
            <i class="bi bi-key me-1"></i> Change password
        </a>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h2>Details</h2></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('profile.update') }}" novalidate>
                        @csrf @method('PUT')
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="name">Full name</label>
                                <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}"
                                       class="form-control @error('name') is-invalid @enderror" required>
                                @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="phone">Phone</label>
                                <input id="phone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="timezone">Time zone</label>
                                <select id="timezone" name="timezone" class="form-select" required>
                                    @foreach ($timezones as $tz)
                                        <option value="{{ $tz }}" @selected(old('timezone', $user->timezone) === $tz)>{{ $tz }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text" style="font-size: .74rem;">Dates are stored in UTC and shown in this zone.</div>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary mt-3">
                            <i class="bi bi-check-lg me-1"></i> Save
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header"><h2>Access</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            <tr><td class="text-muted-2">Role</td><td class="fw-650">{{ $user->role?->name ?? '—' }}</td></tr>
                            <tr><td class="text-muted-2">Designation</td><td>{{ $user->designation?->name ?? '—' }}</td></tr>
                            <tr>
                                <td class="text-muted-2">Operation scope</td>
                                <td>
                                    @if ($user->operationTypes->isEmpty())
                                        All modes
                                    @else
                                        {{ $user->operationTypes->pluck('operation_type')->map(fn ($t) => ucfirst($t))->join(', ') }}
                                    @endif
                                </td>
                            </tr>
                            <tr><td class="text-muted-2">Permissions</td><td class="num">{{ $user->resolvedPermissions()->count() }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            @php $phones = $user->appDevices()->active()->orderByDesc('last_seen_at')->get(); @endphp
            @if ($phones->isNotEmpty())
                <div class="card mb-3" id="phones">
                    <div class="card-header"><h2>Your phones</h2></div>
                    <div class="list-group list-group-flush">
                        @foreach ($phones as $phone)
                            <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                <div>
                                    <div class="fw-650">{{ $phone->device_name }}</div>
                                    <div class="text-muted-2" style="font-size: .8rem;">{{ ucfirst($phone->platform) }} &middot; app {{ $phone->app_version }} &middot; last seen {{ $phone->last_seen_at?->diffForHumans() ?? 'never' }}</div>
                                </div>
                                <form method="POST" action="{{ route('app.devices.destroy', $phone) }}" data-confirm="Sign {{ $phone->device_name }} out of the app?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Sign out</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($user->isPortalUser())
                @php $pendingDeletion = \App\Models\AccountDeletionRequest::where('user_id', $user->id)->where('status', 'pending')->exists(); @endphp
                <div class="card mb-3" id="delete-account">
                    <div class="card-header"><h2>Delete my account</h2></div>
                    <div class="card-body">
                        @if ($pendingDeletion)
                            <p class="mb-0">Your request is with our team. We will close your login and confirm.</p>
                        @else
                            <form method="POST" action="{{ route('profile.delete-request') }}" data-confirm="Ask us to close your account?">
                                @csrf
                                <p class="text-muted-2" style="font-size:.84rem;">Our team will close your login. Invoices and shipment records are kept, as the law requires.</p>
                                <label class="form-label" for="delete-reason">Reason (optional)</label>
                                <textarea id="delete-reason" name="reason" rows="2" maxlength="1000" class="form-control mb-2"></textarea>
                                <button type="submit" class="btn btn-outline-danger">Request account deletion</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card mb-3" id="phone-alerts">
                <div class="card-header"><h2>Phone alerts</h2></div>
                <form method="POST" action="{{ route('profile.push-preferences') }}" class="card-body">
                    @csrf
                    @if ($user->role?->slug === \App\Models\Role::CUSTOMER)
                        <p class="text-muted-2" style="font-size:.84rem;">Choose what the company app on your phone alerts you about.</p>
                        @foreach (\App\Services\Mail\PortalMailer::PREFERENCES as $key => $meta)
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="on[]" value="{{ $key }}" id="push-{{ $key }}" @checked(! in_array($key, (array) $user->push_off, true) && ! in_array('all', (array) $user->push_off, true))>
                                <label class="form-check-label" for="push-{{ $key }}" style="font-size:.88rem;">{{ $meta['label'] }}</label>
                            </div>
                        @endforeach
                    @else
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" name="phone" value="1" id="push-phone" @checked(! in_array('all', (array) $user->push_off, true))>
                            <label class="form-check-label" for="push-phone" style="font-size:.88rem;">Send alerts to my phone</label>
                        </div>
                    @endif
                    <button class="btn btn-primary btn-sm mt-2" type="submit"><i class="bi bi-phone me-1"></i> Save phone alerts</button>
                </form>
            </div>

            @if ($user->role?->slug === \App\Models\Role::CUSTOMER)
                <div class="card mb-3" id="emails">
                    <div class="card-header"><h2>Emails from us</h2></div>
                    <form method="POST" action="{{ route('portal.mail-preferences') }}" class="card-body">
                        @csrf
                        <p class="text-muted-2" style="font-size:.84rem;">Choose what we email you about. Sign-in and password notices always go, to keep your account safe.</p>
                        @foreach (\App\Services\Mail\PortalMailer::PREFERENCES as $key => $meta)
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="on[]" value="{{ $key }}" id="mail-{{ $key }}" @checked(! in_array($key, (array) $user->portal_mail_off, true))>
                                <label class="form-check-label" for="mail-{{ $key }}" style="font-size:.88rem;">{{ $meta['label'] }}</label>
                            </div>
                        @endforeach
                        <button class="btn btn-primary btn-sm mt-2" type="submit"><i class="bi bi-envelope-check me-1"></i> Save email choices</button>
                    </form>
                </div>

                {{-- The company's status report: shared by every login of this customer, and shown to staff on the customer record. --}}
                @php
                    $company = $user->customer;
                    $addresses = $company ? collect(old('recipients', $company->dsrRecipients()))->pad(5, '')->take(5) : collect();
                @endphp
                @if ($company)
                    <div class="card mb-3" id="status-report">
                        <div class="card-header">
                            <h2>Status report</h2>
                            <span class="badge-soft badge-{{ $company->dsr_daily ? 'green' : 'grey' }}">{{ $company->dsr_daily ? ($company->dsr_frequency === 'weekly' ? 'Weekly' : 'Daily') : 'Off' }}</span>
                        </div>
                        <form method="POST" action="{{ route('portal.status-report') }}" class="card-body">
                            @csrf
                            <p class="text-muted-2" style="font-size:.84rem;">Where each of your trucks and containers stands, by email. It is sent only while something is on the move. These choices apply to everyone at {{ $company->name }}.</p>
                            @if ($errors->has('recipients') || $errors->has('recipients.*') || $errors->has('weekday'))
                                <div class="alert alert-danger py-2" style="font-size:.84rem;">{{ $errors->first('recipients') ?: ($errors->first('recipients.*') ?: $errors->first('weekday')) }}</div>
                            @endif
                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" role="switch" name="subscribed" value="1" id="dsr-on" @checked(old('subscribed', $company->dsr_daily))>
                                <label class="form-check-label" for="dsr-on">Send us the status report</label>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label" for="dsr-frequency">How often</label>
                                    <select id="dsr-frequency" name="frequency" class="form-select form-select-sm">
                                        <option value="daily" @selected(old('frequency', $company->dsr_frequency) !== 'weekly')>Every day</option>
                                        <option value="weekly" @selected(old('frequency', $company->dsr_frequency) === 'weekly')>Once a week</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="dsr-weekday">Day (weekly)</label>
                                    <select id="dsr-weekday" name="weekday" class="form-select form-select-sm">
                                        @foreach (\App\Models\Customer::WEEKDAYS as $day => $label)
                                            <option value="{{ $day }}" @selected((int) old('weekday', $company->dsr_weekday ?: 1) === $day)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <label class="form-label">Send to (up to 5 addresses)</label>
                            @foreach ($addresses as $i => $address)
                                <input type="email" name="recipients[]" value="{{ $address }}" class="form-control form-control-sm mb-1" maxlength="191"
                                       placeholder="{{ $i === 0 ? 'Main address' : 'Another address (optional)' }}" aria-label="Address {{ $i + 1 }}">
                            @endforeach
                            <button class="btn btn-primary btn-sm mt-2" type="submit"><i class="bi bi-calendar-check me-1"></i> Save status report</button>
                        </form>
                    </div>

                    {{-- Company (KYC) documents: what we hold, when each runs out, and sending a renewed one for review. --}}
                    @php
                        $kycTypes = \App\Models\DocumentType::where('for_parties', true)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
                        $onFile = $company->documents()->with('documentType:id,name')->latest('id')->get()->unique('document_type_id');
                        $sent = \App\Models\CustomerUpload::where('customer_id', $company->id)->whereNull('job_id')->latest('id')->limit(5)->get();
                    @endphp
                    <div class="card mb-3" id="company-documents">
                        <div class="card-header"><h2>Company documents (KYC)</h2></div>
                        <div class="card-body">
                            @if ($onFile->isNotEmpty())
                                <ul class="list-unstyled mb-3" style="font-size: .86rem;">
                                    @foreach ($onFile as $doc)
                                        @php $expired = $doc->expires_on && $doc->expires_on->isPast(); $soon = $doc->expires_on && ! $expired && $doc->expires_on->lte(now()->addDays(30)); @endphp
                                        <li class="d-flex justify-content-between gap-2 py-1 border-bottom">
                                            <span>{{ $doc->documentType?->name ?? $doc->title }}</span>
                                            <span class="{{ $expired ? 'text-danger fw-650' : ($soon ? 'text-warning fw-650' : 'text-muted-2') }}">
                                                {{ $doc->expires_on ? ($expired ? 'expired ' : 'valid till ') . $doc->expires_on->format('d M Y') : 'on file' }}
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="text-muted-2" style="font-size: .84rem;">No company documents on file yet.</p>
                            @endif

                            @if ($sent->isNotEmpty())
                                <div class="mb-3" style="font-size: .82rem;">
                                    <div class="fw-650 mb-1">Sent by you</div>
                                    @foreach ($sent as $upload)
                                        <div>{{ $upload->title }} &middot; @shortdate($upload->created_at)
                                            <span class="badge-soft badge-{{ ['submitted' => 'amber', 'accepted' => 'green', 'rejected' => 'red'][$upload->status] ?? 'grey' }}">{{ \App\Models\CustomerUpload::STATUSES[$upload->status] ?? $upload->status }}</span>
                                            @if ($upload->status === 'rejected' && $upload->rejection_reason)<div class="text-danger">{{ $upload->rejection_reason }}</div>@endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            <form method="POST" action="{{ route('portal.company-documents.store') }}" enctype="multipart/form-data">
                                @csrf
                                @if ($errors->has('document_type_id') || $errors->has('file') || $errors->has('expires_on'))
                                    <div class="alert alert-danger py-2" style="font-size:.84rem;">{{ $errors->first('document_type_id') ?: ($errors->first('file') ?: $errors->first('expires_on')) }}</div>
                                @endif
                                <div class="fw-650 mb-2" style="font-size: .86rem;">Send a new or renewed document</div>
                                <div class="mb-2">
                                    <label class="form-label" for="kyc-type">Document <span class="text-danger">*</span></label>
                                    <select id="kyc-type" name="document_type_id" class="form-select form-select-sm" required>
                                        <option value="">Choose…</option>
                                        @foreach ($kycTypes as $type)<option value="{{ $type->id }}" @selected(old('document_type_id') == $type->id)>{{ $type->name }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label" for="kyc-file">File <span class="text-danger">*</span></label>
                                    <input id="kyc-file" type="file" name="file" class="form-control form-control-sm" required accept=".pdf,.jpg,.jpeg,.png,.xlsx,.xls,.doc,.docx">
                                </div>
                                <div class="row g-2 mb-2">
                                    <div class="col-6"><label class="form-label" for="kyc-expires">Valid till</label><input id="kyc-expires" type="date" name="expires_on" value="{{ old('expires_on') }}" class="form-control form-control-sm" min="{{ now()->addDay()->toDateString() }}"></div>
                                    <div class="col-6"><label class="form-label" for="kyc-note">Note</label><input id="kyc-note" name="note" value="{{ old('note') }}" class="form-control form-control-sm" maxlength="500"></div>
                                </div>
                                <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-upload me-1"></i> Send for review</button>
                            </form>
                        </div>
                    </div>
                @endif
            @endif

            <div class="card mb-3" id="two-factor">
                <div class="card-header">
                    <h2>Two-step sign-in</h2>
                    <span class="badge-soft badge-{{ $user->hasTwoFactor() ? 'green' : 'grey' }}">{{ $user->hasTwoFactor() ? 'On' : 'Off' }}</span>
                </div>
                <div class="card-body">
                    @if (session('recovery_codes'))
                        <div class="alert alert-warning">
                            <strong>Save these recovery codes now.</strong> Each works once if you lose your phone. They are not shown again.
                            <div class="row g-1 mt-2 num" style="font-size: .92rem;">
                                @foreach (session('recovery_codes') as $code)
                                    <div class="col-6">{{ $code }}</div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($user->hasTwoFactor())
                        <p class="text-muted-2">Signing in needs a code from your authenticator app as well as your password.@if ($twoFactorRequired) Your role requires this, so it cannot be turned off.@endif</p>
                        <p class="text-muted-2 mb-3" style="font-size: .85rem;">{{ count($user->two_factor_recovery_codes ?? []) }} recovery {{ \Illuminate\Support\Str::plural('code', count($user->two_factor_recovery_codes ?? [])) }} left.</p>

                        <form method="POST" action="{{ route('two-factor.recovery') }}" class="row g-2 align-items-end mb-3">
                            @csrf
                            <div class="col-md-8"><label class="form-label" for="tf-pass-1">Your password</label><input id="tf-pass-1" type="password" name="password" class="form-control @error('password') is-invalid @enderror" required autocomplete="current-password">@error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror</div>
                            <div class="col-md-4 d-grid"><button class="btn btn-outline-secondary" type="submit">New recovery codes</button></div>
                        </form>

                        @unless ($twoFactorRequired)
                            <form method="POST" action="{{ route('two-factor.disable') }}" class="row g-2 align-items-end" data-confirm="Turn off two-step sign-in?">
                                @csrf @method('DELETE')
                                <div class="col-md-8"><label class="form-label" for="tf-pass-2">Your password</label><input id="tf-pass-2" type="password" name="password" class="form-control" required autocomplete="current-password"></div>
                                <div class="col-md-4 d-grid"><button class="btn btn-outline-danger" type="submit">Turn off</button></div>
                            </form>
                        @endunless
                    @elseif ($qr)
                        <p class="text-muted-2">Scan this with an authenticator app (Google Authenticator, Microsoft Authenticator, Authy), then enter the six-digit code it shows.</p>
                        <div class="d-flex flex-wrap gap-3 align-items-center mb-3">
                            <div style="width: 200px; height: 200px; background: #fff; padding: 4px; border: 1px solid var(--border); border-radius: 8px;">{!! $qr !!}</div>
                            <div class="text-muted-2" style="font-size: .82rem; max-width: 18rem;">Cannot scan? Enter this key by hand:<div class="num fw-650 mt-1" style="word-break: break-all; color: var(--text);">{{ $user->two_factor_secret }}</div></div>
                        </div>
                        <form method="POST" action="{{ route('two-factor.confirm') }}" class="row g-2 align-items-end">
                            @csrf
                            <div class="col-md-6"><label class="form-label" for="tf-code">Code from the app</label><input id="tf-code" type="text" name="code" class="form-control @error('code') is-invalid @enderror" inputmode="numeric" autocomplete="one-time-code" maxlength="8" required>@error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror</div>
                            <div class="col-md-6 d-grid"><button class="btn btn-primary" type="submit">Confirm and turn on</button></div>
                        </form>
                    @else
                        <p class="text-muted-2">Add a second step to signing in: a code from an authenticator app on your phone.@if ($twoFactorRequired) <strong>Your role requires it.</strong>@endif</p>
                        <form method="POST" action="{{ route('two-factor.setup') }}">@csrf<button class="btn btn-primary" type="submit"><i class="bi bi-shield-lock me-1"></i> Set up</button></form>
                    @endif
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h2>Recent sign-ins</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            @forelse ($recentLogins as $log)
                                <tr>
                                    <td style="font-size: .8rem;">{{ \App\Support\Format::dt($log->created_at, 'd M Y H:i') }}</td>
                                    <td class="num text-muted-2" style="font-size: .78rem;">{{ $log->ip_address }}</td>
                                    <td class="text-end">
                                        <span class="badge-soft badge-{{ $log->successful ? 'green' : 'red' }}">
                                            {{ $log->successful ? 'OK' : 'Failed' }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="text-center text-muted-2 py-3">No sign-ins recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
