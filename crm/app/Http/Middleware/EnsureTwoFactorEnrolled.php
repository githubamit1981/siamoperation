<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When Settings say two-step sign-in is required for Admin and Finance, holds those users on their profile
 * until an authenticator app is set up. Signing out and the setup screens themselves stay reachable.
 */
class EnsureTwoFactorEnrolled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->hasTwoFactor() || ! in_array($user->role?->slug, ['admin', 'finance'], true)) {
            return $next($request);
        }

        if (! Setting::get('security.require_2fa', false)) {
            return $next($request);
        }

        if ($request->routeIs('profile.edit', 'two-factor.*', 'logout', 'password.change', 'password.update')) {
            return $next($request);
        }

        return redirect()->route('profile.edit')->withFragment('two-factor')
            ->with('warning', 'Your role requires two-step sign-in. Set up an authenticator app to continue.');
    }
}
