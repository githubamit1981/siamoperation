<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\ActionQueue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Counts the bell and dashboard queue of every staff member who has used the site in the last half hour, so their pages
 * show it straight away instead of counting it themselves (on millions of rows that takes seconds). Runs every minute.
 */
class RefreshActionQueues extends Command
{
    protected $signature = 'siam:refresh-action-queues {--minutes=30 : Count for staff active within this many minutes}';

    protected $description = 'Refresh the bell counts and dashboard figures of active staff in the background';

    public function handle(): int
    {
        $since = now()->subMinutes((int) $this->option('minutes'))->timestamp;
        $active = config('session.driver') === 'database'
            ? DB::table(config('session.table', 'sessions'))->where('last_activity', '>=', $since)->whereNotNull('user_id')->distinct()->pluck('user_id')
            : User::where('last_login_at', '>=', now()->subMinutes((int) $this->option('minutes')))->pluck('id');

        $users = User::query()->with('role')->whereIn('id', $active)->where('is_active', true)->whereNull('customer_id')->whereNull('vendor_id')->get();

        foreach ($users as $user) {
            ActionQueue::refresh($user);

            if ($user->hasPermission('dashboard.view')) {
                \App\Support\DashboardData::refreshSummary($user);
            }
        }

        $this->info("Refreshed the bell and dashboard of {$users->count()} user(s).");

        return self::SUCCESS;
    }
}
