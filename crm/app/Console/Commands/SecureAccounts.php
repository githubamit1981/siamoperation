<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Replaces the shared demo password on the seeded accounts before go-live.
 *
 * The demo accounts sign in with a published password so the system can be
 * tried straight away. Run this on the live server so none of them keeps it.
 */
class SecureAccounts extends Command
{
    protected $signature = 'siam:secure-accounts
        {--only-force-change : Keep the current passwords and only require a change at next sign-in}
        {--email=* : Limit to these accounts (default: the seeded demo accounts, @example.com; on a live install pass your real admin addresses here)}';

    protected $description = 'Give the seeded demo accounts random passwords (or force a change) so the published one stops working';

    /** The accounts created by AccessControlSeeder. */
    public const SEEDED = [
        'admin@example.com',
        'finance@example.com',
        'road.admin@example.com',
        'sea.admin@example.com',
        'air.admin@example.com',
        'rail.admin@example.com',
    ];

    public function handle(): int
    {
        $emails = $this->option('email') ?: self::SEEDED;
        $users = User::whereIn('email', $emails)->get();

        if ($users->isEmpty()) {
            $this->info('No matching accounts found. Nothing to do.');

            return self::SUCCESS;
        }

        // A seeded account that was renamed or removed is not silently skipped: the person running this must know, because
        // an account left out still has the shared password.
        $missing = array_values(array_diff(array_map('strtolower', $emails), $users->pluck('email')->map(fn ($e) => strtolower($e))->all()));

        if ($missing !== []) {
            $this->warn('Not found (renamed or removed?): ' . implode(', ', $missing) . '. If an account was renamed, run this again with --email=<its new address> so it is secured too.');
        }

        $onlyForce = (bool) $this->option('only-force-change');

        if (! $this->option('no-interaction')) {
            $what = $onlyForce ? 'require a password change for' : 'reset the password of';

            if (! $this->confirm("This will {$what} {$users->count()} account(s). Continue?")) {
                $this->warn('Cancelled. No account was changed.');

                return self::FAILURE;
            }
        }

        $rows = [];

        foreach ($users as $user) {
            if ($onlyForce) {
                $user->forceFill(['must_change_password' => true])->save();
                $rows[] = [$user->email, '(unchanged)', 'must change at next sign-in'];

                continue;
            }

            $password = Str::password(16);

            $user->forceFill([
                'password' => Hash::make($password),
                'must_change_password' => true,
                'password_changed_at' => now(),
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();

            $rows[] = [$user->email, $password, 'must change at next sign-in'];
        }

        $this->table(['Account', 'New password', 'Next sign-in'], $rows);

        if (! $onlyForce) {
            $this->warn('These passwords are shown once. Hand them over securely; each user must change theirs on first sign-in.');
        }

        return self::SUCCESS;
    }
}
