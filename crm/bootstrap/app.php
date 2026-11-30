<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'password.changed' => \App\Http\Middleware\EnsurePasswordIsChanged::class,
        ]);

        $middleware->appendToGroup('web', \App\Http\Middleware\SecurityHeaders::class);
        // A password changed or reset anywhere signs that account out of every other session (and remember-me cookie);
        // the session that made the change stays signed in.
        $middleware->appendToGroup('web', \App\Http\Middleware\EndSessionOnPasswordChange::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureAccountActive::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\IdleTimeout::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureTwoFactorEnrolled::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\DetectAppClient::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\PortalGate::class);

        // Someone not signed in who opens a customer-portal page (say, from an email) gets the customer sign-in page.
        $middleware->redirectGuestsTo(fn (\Illuminate\Http\Request $request) => $request->is('portal', 'portal/*') ? route('customer.login') : route('login'));

        // Staff opening the customer sign-in page (the "Customer Login" menu link) share this browser's staff session, so
        // the page cannot show; they get a page with the link to open in a private window instead of a silent bounce.
        $middleware->redirectUsersTo(fn (\Illuminate\Http\Request $request) => $request->is('customer', 'customer/*') && $request->user() && ! $request->user()->isPortalUser()
            ? route('customer-login.info') : route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A sign-in or password form left open too long (or one whose session changed because someone signed in or
        // out in another tab) would show a bare "419 Page expired". Send the person back to that page to try again.
        // (By the time this runs, Laravel has turned the token mismatch into an HTTP 419.)
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            $forms = [
                'customer/login' => 'customer.login', 'customer/signup' => 'customer.signup',
                'customer/forgot-password' => 'customer.password.request', 'customer/reset-password' => 'customer.login',
                'login' => 'login', 'forgot-password' => 'password.request', 'reset-password' => 'login',
            ];

            foreach ($forms as $path => $route) {
                if ($request->isMethod('post') && $request->is($path)) {
                    return redirect()->route($route)
                        ->withInput($request->only('email'))
                        ->with('warning', 'The page had expired, so nothing was sent. Please try again.'
                            . ' If you are signed in to another account in this browser, sign out first or use a private window.');
                }
            }

            return null;
        });
    })->create();
