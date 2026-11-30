<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user()->load(['role', 'designation', 'operationTypes']),
            'qr' => $request->user()->two_factor_secret && ! $request->user()->two_factor_confirmed_at
                ? \App\Http\Controllers\Auth\TwoFactorController::qrSvg($request->user(), app(\App\Services\Auth\Totp::class))
                : null,
            'twoFactorRequired' => (bool) \App\Models\Setting::get('security.require_2fa', false) && in_array($request->user()->role?->slug, ['admin', 'finance'], true),
            'timezones' => ['Asia/Kolkata', 'Asia/Dhaka', 'Asia/Kathmandu', 'Asia/Thimphu', 'UTC', 'Europe/Amsterdam', 'Asia/Singapore', 'Asia/Shanghai'],
            'recentLogins' => $request->user()->loginLogs()->latest()->limit(10)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'phone' => ['nullable', 'string', 'max:30'],
            'timezone' => ['required', 'timezone:all'],
        ]);

        $request->user()->update($data);

        return back()->with('success', 'Your profile has been updated.');
    }

    /** Which phone alerts this person wants: a choice per group for a customer login, one switch for everyone else. */
    public function pushPreferences(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate(['on' => ['nullable', 'array'], 'on.*' => ['string']]);

        if ($user->role?->slug === \App\Models\Role::CUSTOMER) {
            $groups = array_keys(\App\Services\Mail\PortalMailer::PREFERENCES);
            $on = array_intersect((array) $request->input('on', []), $groups);
            $off = array_values(array_diff($groups, $on));
        } else {
            $off = $request->boolean('phone') ? [] : ['all'];
        }

        $user->update(['push_off' => $off]);

        return back()->with('success', 'Your phone alert choices are saved.');
    }
}
