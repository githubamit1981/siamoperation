<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a user out after a stretch of inactivity, so a screen left open on a
 * shared desk does not stay signed in. The limit is a setting; 0 turns it off.
 */
class IdleTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $minutes = (int) Setting::get('security.idle_timeout_minutes', 30);
        $last = $request->session()->get('last_activity_at');

        if ($minutes > 0 && $last && now()->timestamp - $last > $minutes * 60) {
            // A customer is sent back to the customer sign-in page.
            $customer = Auth::user()?->role?->slug === \App\Models\Role::CUSTOMER;

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route($customer ? 'customer.login' : 'login')->with('info', 'You were signed out after a period of inactivity. Please sign in again.');
        }

        $request->session()->put('last_activity_at', now()->timestamp);

        return $next($request);
    }
}
