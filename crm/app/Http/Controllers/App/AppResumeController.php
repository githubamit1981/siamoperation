<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Middleware\DetectAppClient;
use App\Http\Middleware\EndSessionOnPasswordChange;
use App\Models\AppDevice;
use App\Models\LoginLog;
use App\Models\User;
use App\Services\Auth\SignInBookkeeping;
use App\Support\PasswordFingerprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AppResumeController extends Controller
{
    /**
     * A phone registered after a full sign-in (password and 2FA) trades its resume token, once the person has passed
     * the fingerprint / Face ID check on the phone, for a fresh web session. Every refusal looks the same.
     */
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(DetectAppClient::platform($request), 403, 'This is only available in the company app.');

        $deviceId = $request->input('device_id');
        $token = $request->input('resume_token');

        $device = is_numeric($deviceId) && is_string($token) && $token !== ''
            ? AppDevice::active()->with('user.role')->find((int) $deviceId)
            : null;
        $user = $device?->user;

        if (! $device || ! $user
            || ! $device->matchesToken($token)
            || ! hash_equals((string) $device->password_fingerprint, PasswordFingerprint::of($user))
            || ! $user->canSignIn()
            || ($user->locked_until && $user->locked_until->isFuture())) {
            $this->log($request, $user, false, 'app resume refused');

            return response()->json(['error' => 'resume_refused'], 401);
        }

        // Rotate first, conditionally on the hash just checked: of two racing resumes only one wins.
        $oldHash = $device->resume_token_hash;
        $newToken = $device->issueResumeToken();
        $rotated = AppDevice::whereKey($device->id)->where('resume_token_hash', $oldHash)
            ->update(['resume_token_hash' => $device->resume_token_hash, 'last_seen_at' => now()]);

        if ($rotated !== 1) {
            $this->log($request, $user, false, 'app resume refused');

            return response()->json(['error' => 'resume_refused'], 401);
        }

        Auth::login($user);
        $request->session()->regenerate();
        // The new session counts as just signed in for the idle timeout and the password-change check.
        $request->session()->put('last_activity_at', now()->timestamp);
        $request->session()->put(EndSessionOnPasswordChange::KEY, [$user->getAuthIdentifier(), PasswordFingerprint::of($user)]);

        $request->session()->put('app_device_id', $device->id);

        // The same per-sign-in rules as any other sign-in (counters, last login, one session at a time).
        SignInBookkeeping::record($request, $user);
        $this->log($request, $user, true, 'app resume');

        return response()->json(['resume_token' => $newToken, 'redirect' => route('home')]);
    }

    private function log(Request $request, ?User $user, bool $successful, ?string $reason = null): void
    {
        LoginLog::create([
            'user_id' => $user?->id,
            'email' => $user?->email,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'successful' => $successful,
            'failure_reason' => $reason,
            'logged_in_at' => $successful ? now() : null,
        ]);
    }
}
