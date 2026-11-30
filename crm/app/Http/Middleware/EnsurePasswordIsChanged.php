<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Holds a user on the change-password screen until they have replaced the
 * password they were issued with.
 */
class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $exempt = $request->routeIs('password.change', 'password.update', 'logout');

        if ($user && $user->must_change_password && ! $exempt) {
            return redirect()->route('password.change')
                ->with('warning', 'Please set a new password before continuing.');
        }

        return $next($request);
    }
}
