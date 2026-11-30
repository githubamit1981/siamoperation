<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/** Recognises the company mobile app by the User-Agent suffix it adds, so pages can adapt when shown inside it. */
class DetectAppClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $platform = self::platform($request);

        $request->attributes->set('app_platform', $platform);
        View::share('inApp', $platform !== null);

        return $next($request);
    }

    /** 'android', 'ios', or null for an ordinary browser. */
    public static function platform(Request $request): ?string
    {
        return preg_match('/\bSiamApp\/[\d.]+ \((android|ios)\)/', (string) $request->userAgent(), $m) ? $m[1] : null;
    }
}
