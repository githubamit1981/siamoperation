<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    /** Account locks for this long after too many failed attempts. */
    private const MAX_ATTEMPTS = 5;
    private const LOCK_MINUTES = 15;

    public function show(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if ($user && $user->locked_until && $user->locked_until->isFuture()) {
            $this->log($request, $user, false, 'account locked');

            throw ValidationException::withMessages([
                'email' => "This account is locked until {$user->locked_until->format('H:i')}. Contact your administrator.",
            ]);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            if ($user) {
                $user->increment('failed_login_attempts');

                if ($user->failed_login_attempts >= self::MAX_ATTEMPTS) {
                    // forceFill: the lockout fields are deliberately not mass-assignable, so update() would drop them.
                    $user->forceFill([
                        'locked_until' => now()->addMinutes(self::LOCK_MINUTES),
                        'failed_login_attempts' => 0,
                    ])->save();
                }
            }

            $this->log($request, $user, false, 'invalid credentials');

            // A customer who signed up but has no login yet is told where the request stands (only with the right password).
            $pending = $user ? null : \App\Http\Controllers\Portal\CustomerAccountController::pendingMessage($credentials['email'], $credentials['password']);

            throw ValidationException::withMessages([
                'email' => $pending ?? 'Those credentials do not match our records.',
            ]);
        }

        if (! Auth::user()->canSignIn()) {
            Auth::logout();
            $this->log($request, $user, false, 'account inactive');

            throw ValidationException::withMessages([
                'email' => 'This account has been deactivated.',
            ]);
        }

        // A correct password is only the first step for an account with two-step sign-in.
        if (Auth::user()->hasTwoFactor()) {
            $id = Auth::id();
            Auth::logout();
            $request->session()->regenerate();
            $request->session()->put('two_factor', ['user_id' => $id, 'remember' => $request->boolean('remember'), 'attempts' => 0]);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();
        $this->completeSignIn($request, Auth::user());

        if (Auth::user()->must_change_password) {
            return redirect()->route('password.change')
                ->with('warning', 'Please set a new password before continuing.');
        }

        return redirect()->intended(route(Auth::user()->isPortalUser() ? 'portal.home' : 'dashboard'));
    }

    /** Everything that happens once a person is really in: counters reset, the sign-in recorded, other sessions closed if asked. */
    public function completeSignIn(Request $request, User $user): void
    {
        // A customer signing in from a browser this account has never used is told, unless it is their very first sign-in.
        if ($user->role?->slug === \App\Models\Role::CUSTOMER) {
            $agent = substr((string) $request->userAgent(), 0, 500);
            $before = LoginLog::where('user_id', $user->id)->where('successful', true);

            if ((clone $before)->exists() && ! (clone $before)->where('user_agent', $agent)->exists()) {
                app(\App\Services\Mail\PortalMailer::class)->newSignIn($user, \App\Support\Device::describe($agent), (string) $request->ip());
            }
        }

        \App\Services\Auth\SignInBookkeeping::record($request, $user);

        $this->log($request, $user, true);

        // The app registers this phone once the person is fully in; the flag stays until it has (see AppDeviceController).
        if (\App\Http\Middleware\DetectAppClient::platform($request)) {
            session()->put('app_register_pending', true);
        }
    }

    public function destroy(Request $request): RedirectResponse
    {
        LoginLog::where('user_id', Auth::id())
            ->whereNull('logged_out_at')
            ->latest()
            ->limit(1)
            ->update(['logged_out_at' => now()]);

        // Signing out inside the app signs that phone out too.
        $deviceId = $request->session()->get('app_device_id');
        if ($deviceId && \App\Http\Middleware\DetectAppClient::platform($request) && Auth::id()) {
            \App\Models\AppDevice::where('user_id', Auth::id())->whereNull('revoked_at')->find($deviceId)?->revoke();
        }

        // A customer goes back to the customer sign-in page, not the staff one.
        $customer = Auth::user()?->role?->slug === \App\Models\Role::CUSTOMER;

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($customer ? 'customer.login' : 'login')->with('success', 'You have been signed out.');
    }

    private function log(Request $request, ?User $user, bool $successful, ?string $reason = null): void
    {
        LoginLog::create([
            'user_id' => $user?->id,
            'email' => $request->input('email'),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'successful' => $successful,
            'failure_reason' => $reason,
            'logged_in_at' => $successful ? now() : null,
        ]);
    }
}
