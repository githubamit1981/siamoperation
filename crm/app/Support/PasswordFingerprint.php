<?php

namespace App\Support;

use App\Models\User;

/** A keyed hash of an account's current password: it changes whenever the password does, and reveals nothing about it. */
class PasswordFingerprint
{
    public static function of(User $user): string
    {
        return hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key'));
    }
}
