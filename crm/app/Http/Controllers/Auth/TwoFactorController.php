<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\User;
use App\Services\Auth\Totp;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Two-step sign-in with an authenticator app. Optional per person, and switchable to "required" for the Admin and
 * Finance roles in Settings. Setup is a two-stage handshake (a secret, then a first correct code) so a person can
 * never lock themselves out by scanning nothing; eight one-time recovery codes cover a lost phone.
 */
class TwoFactorController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(private Totp $totp)
    {
    }

    // ---- sign-in challenge (before the session is authenticated) ---------------------

    public function challenge(Request $request): View|RedirectResponse
    {
        return $request->session()->has('two_factor.user_id')
            ? view('auth.two-factor-challenge')
            : redirect()->route('login');
    }

    public function verify(Request $request): RedirectResponse
    {
        $userId = $request->session()->get('two_factor.user_id');
        $user = $userId ? User::find($userId) : null;

        if (! $user || ! $user->hasTwoFactor()) {
            $request->session()->forget('two_factor');

            return redirect()->route('login');
        }

        $request->validate(['code' => ['required', 'string', 'max:32']]);

        $attempts = (int) $request->session()->get('two_factor.attempts', 0);

        if ($attempts >= self::MAX_ATTEMPTS) {
            $request->session()->forget('two_factor');

            return redirect()->route('login')->withErrors(['email' => 'Too many wrong codes. Sign in again.']);
        }

        if (! $this->accepts($user, $request->input('code'))) {
            $request->session()->put('two_factor.attempts', $attempts + 1);

            throw ValidationException::withMessages(['code' => 'That code is not right. Check the app and try again, or use a recovery code.']);
        }

        $remember = (bool) $request->session()->get('two_factor.remember', false);
        $request->session()->forget('two_factor');

        Auth::login($user, $remember);
        $request->session()->regenerate();
        app(LoginController::class)->completeSignIn($request, $user);

        return $user->must_change_password
            ? redirect()->route('password.change')->with('warning', 'Please set a new password before continuing.')
            : redirect()->intended(route($user->isPortalUser() ? 'portal.home' : 'dashboard'));
    }

    // ---- setup and management (signed in) --------------------------------------------

    public function setup(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactor()) {
            return back()->with('error', 'Two-step sign-in is already on.');
        }

        // A fresh secret each time, so an abandoned setup never leaves a usable one behind.
        $user->forceFill(['two_factor_secret' => $this->totp->generateSecret(), 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();

        return redirect()->route('profile.edit')->withFragment('two-factor');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate(['code' => ['required', 'string', 'max:16']]);

        if (! $user->two_factor_secret || $user->two_factor_confirmed_at) {
            return back()->with('error', 'Start the setup first.');
        }

        if (! $this->totp->verify($user->two_factor_secret, $request->input('code'))) {
            return redirect()->route('profile.edit')->withFragment('two-factor')->withErrors(['code' => 'That code did not match. Make sure the phone clock is right and try the next code.']);
        }

        $codes = $this->totp->recoveryCodes();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $codes])->save();

        return redirect()->route('profile.edit')->withFragment('two-factor')
            ->with('success', 'Two-step sign-in is on. Save your recovery codes now: they are shown only this once.')
            ->with('recovery_codes', $codes);
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->requirePassword($request);

        abort_unless($user->hasTwoFactor(), 404);

        $codes = $this->totp->recoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return redirect()->route('profile.edit')->withFragment('two-factor')
            ->with('success', 'New recovery codes made. The old ones no longer work.')
            ->with('recovery_codes', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->requirePassword($request);

        if (\App\Models\Setting::get('security.require_2fa', false) && in_array($user->role?->slug, ['admin', 'finance'], true)) {
            return back()->with('error', 'Two-step sign-in is required for your role, so it cannot be switched off.');
        }

        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

        return redirect()->route('profile.edit')->withFragment('two-factor')->with('success', 'Two-step sign-in is off.');
    }

    /** The QR code for the pending secret, drawn as SVG so it needs no image library. */
    public static function qrSvg(User $user, Totp $totp): string
    {
        $uri = $totp->uri($user->two_factor_secret, $user->email, config('app.name', 'Operations'));

        return (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd())))->writeString($uri);
    }

    private function accepts(User $user, string $input): bool
    {
        $input = strtolower(trim($input));

        if ($this->totp->verify($user->two_factor_secret, $input)) {
            return true;
        }

        // A recovery code works once and is then removed.
        $codes = $user->two_factor_recovery_codes ?? [];
        $hit = array_search($input, $codes, true);

        if ($hit === false) {
            return false;
        }

        unset($codes[$hit]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

        return true;
    }

    private function requirePassword(Request $request): void
    {
        $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check($request->input('password'), $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'That is not your current password.']);
        }
    }
}
