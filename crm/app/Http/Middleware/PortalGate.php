<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the two audiences apart. A portal user (a customer's or a transporter's account) can only reach the portal
 * and the few account screens; a member of staff can never open a portal page. This is a wall on the route, on top
 * of the fact that a portal role carries no internal permissions and every portal query is scoped to the account's
 * own customer or transporter.
 */
class PortalGate
{
    /** Routes a portal user may use besides the portal itself. */
    private const SHARED = ['profile.*', 'password.*', 'two-factor.*', 'logout', 'tracking.public', 'customer.terms', 'customer.invitation', 'customer.invitation.store', 'customer.geo.states', 'customer.geo.cities', 'app.*', 'privacy'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $onPortal = $request->routeIs('portal.*');

        if ($user->isPortalUser()) {
            if ($onPortal || $request->routeIs(...self::SHARED)) {
                return $next($request);
            }

            // Anything unnamed or internal goes home to the portal.
            return redirect()->route('portal.home');
        }

        abort_if($onPortal, 403, 'This area is for customer and transporter accounts.');

        return $next($request);
    }
}
