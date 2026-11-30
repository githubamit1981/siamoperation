<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Forgotten-password reset by email. The reply never says whether an address has an account, so the form cannot be
 * used to find out who works here; and a reset also clears a lockout, which is what a locked-out person needs.
 */
class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        // The status is deliberately ignored: the answer is the same whether or not the address is known.
        Password::sendResetLink($data);

        return back()->with('info', 'If that address belongs to an account, a reset link is on its way. It is valid for one hour.');
    }

    public function form(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()->symbols()],
        ]);

        $status = Password::reset($data, function (User $user, string $password) use ($request) {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
                'must_change_password' => false,
                'password_changed_at' => now(),
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();

            ActivityLog::create([
                'user_id' => $user->id,
                'event' => 'password_reset',
                'auditable_type' => User::class,
                'auditable_id' => $user->id,
                'description' => $user->email,
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
            ]);

            event(new PasswordReset($user));
        });

        // A customer signs in again on the customer page.
        $customer = User::where('email', $data['email'])->first()?->role?->slug === \App\Models\Role::CUSTOMER;

        return $status === Password::PASSWORD_RESET
            ? redirect()->route($customer ? 'customer.login' : 'login')->with('success', 'Your password has been reset. Sign in with the new one.')
            : back()->withInput($request->only('email'))->withErrors(['email' => 'This reset link is invalid or has expired. Ask for a new one.']);
    }
}
