<?php

namespace App\Http\Middleware;

use App\Support\PasswordFingerprint;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a session out once its account's password has been changed somewhere else (another browser, a reset link, an
 * administrator). The session remembers a fingerprint of the password it signed in with; the session that makes the
 * change picks up the new fingerprint at the end of that same request, so it stays in.
 *
 * Laravel's own AuthenticateSession does much the same but ties the session to the first account that used it, which
 * would throw out anyone who signs in to another account in the same browser.
 */
class EndSessionOnPasswordChange
{
    public const KEY = 'auth_password_fingerprint';

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user && $request->hasSession()) {
            [$userId, $fingerprint] = $request->session()->get(self::KEY, [null, null]);

            // Same account, different password: it was changed elsewhere.
            if ($userId === $user->getAuthIdentifier() && ! hash_equals((string) $fingerprint, PasswordFingerprint::of($user))) {
                $customer = $user->role?->slug === \App\Models\Role::CUSTOMER;

                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    abort(401, 'Your password was changed. Please sign in again.');
                }

                return redirect()->route($customer ? 'customer.login' : 'login')
                    ->with('warning', 'Your password was changed, so you have been signed out. Please sign in with the new password.');
            }
        }

        $response = $next($request);

        // Remember the password this session now runs on (new sign-ins and the session that changed it included).
        if ($request->hasSession() && ($current = Auth::user())) {
            $request->session()->put(self::KEY, [$current->getAuthIdentifier(), PasswordFingerprint::of($current)]);
        }

        return $response;
    }

}
