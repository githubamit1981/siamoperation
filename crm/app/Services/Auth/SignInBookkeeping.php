<?php

namespace App\Services\Auth;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** What every completed sign-in does to the account, however the person got in (password, 2FA or the app's resume). */
class SignInBookkeeping
{
    public static function record(Request $request, User $user): void
    {
        // forceFill: the lockout fields are deliberately not mass-assignable, so update() would drop them.
        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        // With "one session at a time" on, signing in here signs the person out everywhere else.
        if (Setting::get('security.single_session', false) && config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }
    }
}
