<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A backup every night, and a restore test every Sunday so a backup is never just assumed to work.
// The server must run `php artisan schedule:run` every minute (see docs/RUNBOOK.md).
Schedule::command('siam:backup --scheduled')->dailyAt('02:00')->withoutOverlapping();
// Works through queued email (and any other queued job) every minute. On a server with a supervisor-run
// `queue:work` this simply finds nothing to do; on a plain host it is what actually delivers the mail.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping();

// Customers who subscribed get their status report each morning.
Schedule::command('siam:send-dsr')->dailyAt(config('siam.dsr_time', '08:00'))->withoutOverlapping();
Schedule::command('siam:backup-verify')->weeklyOn(0, '03:00')->withoutOverlapping();

// A heartbeat, so "is the scheduler actually running?" has an answer (see `siam:mail-check` and the delivery log).
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::put('scheduler.last_run', now()->toIso8601String(), now()->addDay()))->name('scheduler-heartbeat')->everyMinute();

// The monthly totals behind the milestone turnaround report (last month and this month; the first run builds them all).
Schedule::command('siam:build-milestone-stats')->dailyAt('01:30')->withoutOverlapping();

// The bell and dashboard counts of staff using the site, counted here so their pages never wait for them.
Schedule::command('siam:refresh-action-queues')->everyMinute()->withoutOverlapping()->runInBackground();

// Reminders to customers (invoice due soon, overdue, quotation about to lapse) and each staff member's morning digest.
Schedule::command('siam:send-reminders')->dailyAt('09:00')->withoutOverlapping();
Schedule::command('siam:send-digest')->dailyAt('08:30')->withoutOverlapping();
// Customers with a portal login hear about their shipments running behind schedule (only while that email is switched on).
Schedule::command('siam:send-delay-alerts')->dailyAt('08:15')->withoutOverlapping();
