<?php

namespace App\Services\Push;

use App\Jobs\SendPushMessage;
use App\Models\AppDevice;
use App\Models\PortalNotification;
use App\Models\User;
use App\Support\ActionQueue;
use App\Support\PasswordFingerprint;
use Throwable;

/** Pushes one event to the phones a person is signed in on, unless they have switched that push off. */
class AppPush
{
    /** Never throws: a push problem must not break the action that caused it. */
    public static function send(User $user, string $key, ?string $reference, ?string $url): void
    {
        try {
            if (! config('push.enabled')) {
                return;
            }

            $off = (array) ($user->push_off ?? []);
            $group = PushLines::group($key);

            if (in_array('all', $off, true) || ($group !== null && in_array($group, $off, true))) {
                return;
            }

            // A login that can no longer sign in, or a phone that ran on an older password, gets nothing.
            if (! $user->canSignIn()) {
                return;
            }

            $fingerprint = PasswordFingerprint::of($user);
            $devices = AppDevice::active()->where('user_id', $user->id)->whereNotNull('push_token')->get()
                ->filter(fn (AppDevice $d) => hash_equals((string) $d->password_fingerprint, $fingerprint));

            if ($devices->isEmpty()) {
                return;
            }

            $line = PushLines::for($key, $reference);
            $badge = self::badge($user);

            foreach ($devices as $device) {
                SendPushMessage::dispatch($device->id, $line, $url, $badge);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function badge(User $user): int
    {
        if ($user->isPortalUser()) {
            return PortalNotification::where('user_id', $user->id)->whereNull('read_at')->count();
        }

        return (int) collect(ActionQueue::for($user))->sum('count');
    }
}
