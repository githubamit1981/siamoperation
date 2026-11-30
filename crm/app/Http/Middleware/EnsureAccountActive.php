<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session of an account that has been deactivated, or whose customer or transporter company has been, while
 * it was signed in. Without this, switching a login off would only take effect at its next sign-in.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user || $user->canSignIn()) {
            return $next($request);
        }

        // A customer is sent back to the customer sign-in page.
        $customer = $user->role?->slug === \App\Models\Role::CUSTOMER;

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            abort(401, 'This account has been deactivated.');
        }

        return redirect()->route($customer ? 'customer.login' : 'login')
            ->with('warning', 'This account has been deactivated. Please contact us if you think this is a mistake.');
    }
}
