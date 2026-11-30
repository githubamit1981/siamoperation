<?php

namespace App\Services\Mail;

use App\Models\Consignee;
use App\Models\Customer;
use App\Models\Job;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Answers "is email actually set up for the jobs and everything around them?". One list of checks, each ok, warn or fail,
 * shared by `php artisan siam:mail-check` and the delivery-log screen, so the command line and the page cannot disagree.
 */
class MailHealth
{
    /** How many minutes without the scheduler running before it is called stopped. */
    private const SCHEDULER_STALE_MINUTES = 5;

    /** @return array<int, array{level: string, area: string, label: string, detail: string}> */
    public function checks(): array
    {
        return array_merge($this->transport(), $this->delivery(), $this->templates(), $this->recipients());
    }

    public function worst(array $checks): string
    {
        $levels = array_column($checks, 'level');

        return in_array('fail', $levels, true) ? 'fail' : (in_array('warn', $levels, true) ? 'warn' : 'ok');
    }

    private function check(string $level, string $area, string $label, string $detail = ''): array
    {
        return compact('level', 'area', 'label', 'detail');
    }

    /** The mail account, the address emails come from, and the link inside them. */
    private function transport(): array
    {
        $rows = [];
        $mailer = config('mail.default');

        $rows[] = in_array($mailer, ['log', 'array'], true)
            ? $this->check('fail', 'Mail server', 'Mail is not connected', "The mailer is \"{$mailer}\", so emails are written to a file instead of being delivered. Set the SMTP account in the environment file (see the runbook).")
            : $this->check('ok', 'Mail server', 'Mail is connected', "Sending through {$mailer}" . ($mailer === 'smtp' ? ' at ' . config('mail.mailers.smtp.host') . ':' . config('mail.mailers.smtp.port') : '') . '.');

        $from = (string) config('mail.from.address');
        $rows[] = filter_var($from, FILTER_VALIDATE_EMAIL) && ! str_contains($from, 'example.com')
            ? $this->check('ok', 'Mail server', 'Sender address is set', "Emails come from {$from}.")
            : $this->check('fail', 'Mail server', 'Sender address is not set', 'MAIL_FROM_ADDRESS is empty or a placeholder, so mail servers are likely to reject the messages.');

        $url = (string) config('app.url');
        $rows[] = str_contains($url, 'localhost') || str_contains($url, '127.0.0.1')
            ? $this->check('warn', 'Mail server', 'Links in emails point at this computer', "APP_URL is {$url}. Links to jobs, quotations and the sign-in page in emails only work for the person on this computer. Set APP_URL to the live address before go-live.")
            : $this->check('ok', 'Mail server', 'Links in emails use the live address', $url);

        $rows[] = Setting::get('mail.automatic', true)
            ? $this->check('ok', 'Switches', 'Automatic emails are on', 'Each one is still switched on or off in Master data > Email templates.')
            : $this->check('warn', 'Switches', 'Automatic emails are switched off', 'Settings > Email > "Send automatic emails" is off, so no job event, reminder or digest goes out. Emails sent by hand still do.');

        return $rows;
    }

    /** The queue and scheduler that actually carry the mail, and how recent mail has fared. */
    private function delivery(): array
    {
        $rows = [];

        $oldest = DB::table('queue_jobs')->min('created_at');
        $waiting = DB::table('queue_jobs')->count();
        $minutes = $oldest ? (int) ((time() - (int) $oldest) / 60) : 0;

        $rows[] = $waiting > 0 && $minutes > 10
            ? $this->check('fail', 'Delivery', 'Mail is stuck in the queue', "{$waiting} task(s) have waited up to {$minutes} minutes. The queue worker is not running: schedule `php artisan schedule:run` every minute (see the runbook).")
            : $this->check('ok', 'Delivery', 'The mail queue is moving', $waiting ? "{$waiting} task(s) waiting, none for long." : 'Nothing waiting.');

        $beat = Cache::get('scheduler.last_run');
        $rows[] = ! $beat || now()->diffInMinutes($beat) > self::SCHEDULER_STALE_MINUTES
            ? $this->check('fail', 'Delivery', 'The scheduler is not running', ($beat ? 'It last ran ' . now()->parse($beat)->diffForHumans() . '. ' : 'It has never run. ') . 'Without it, queued mail, the daily status report, reminders and the morning digest never go out. Schedule `php artisan schedule:run` every minute.')
            : $this->check('ok', 'Delivery', 'The scheduler is running', 'Last ran ' . now()->parse($beat)->diffForHumans() . '.');

        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $rows[] = $failed
            ? $this->check('warn', 'Delivery', "{$failed} background task(s) failed", 'See `php artisan queue:failed`.')
            : $this->check('ok', 'Delivery', 'No failed background tasks');

        $week = NotificationLog::query()->where('created_at', '>=', now()->subDays(7))->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $lastError = NotificationLog::query()->where('status', 'failed')->latest('id')->value('error');
        $bad = (int) ($week['failed'] ?? 0);
        $rows[] = $bad > 0
            ? $this->check('warn', 'Delivery', "{$bad} email(s) failed in the last 7 days", 'Latest error: ' . mb_substr((string) $lastError, 0, 200))
            : $this->check('ok', 'Delivery', 'No email failed in the last 7 days', (int) ($week['sent'] ?? 0) . ' sent.');

        if ((int) ($week['skipped'] ?? 0) > 0) {
            $rows[] = $this->check('warn', 'Delivery', ((int) $week['skipped']) . ' email(s) were not sent for lack of an address', 'They are in the delivery log as "skipped". Add the address on the customer, supplier or consignee record.');
        }

        return $rows;
    }

    /** That every email in the catalog exists, is switched on, and uses only placeholders it has. */
    private function templates(): array
    {
        $rows = [];
        $templates = NotificationTemplate::query()->get()->keyBy('key');
        $missing = [];
        $off = [];
        $broken = [];

        foreach (MailCatalog::all() as $key => $definition) {
            $template = $templates[$key] ?? null;

            if (! $template) {
                $missing[] = $key;

                continue;
            }

            if (! $template->is_active) {
                $off[] = $key;
            }

            $unknown = array_diff(array_merge(MailCatalog::tokensIn($template->subject), MailCatalog::tokensIn($template->body)), $definition['placeholders']);

            if ($unknown) {
                $broken[] = $key . ' ({' . implode('}, {', $unknown) . '})';
            }
        }

        $rows[] = $missing
            ? $this->check('fail', 'Templates', count($missing) . ' email template(s) missing', 'Run `php artisan db:seed --class=NotificationTemplateSeeder`. Missing: ' . implode(', ', $missing))
            : $this->check('ok', 'Templates', 'All ' . count(MailCatalog::all()) . ' email templates exist');

        $rows[] = $broken
            ? $this->check('fail', 'Templates', 'A template uses a placeholder that does not exist', 'It would go out as literal text: ' . implode('; ', $broken))
            : $this->check('ok', 'Templates', 'Every template uses only valid placeholders');

        if ($off) {
            $rows[] = $this->check('warn', 'Templates', count($off) . ' email(s) are switched off', implode(', ', $off));
        }

        $automatic = collect(MailCatalog::all())->filter(fn ($d) => $d['auto']);
        $on = $automatic->filter(fn ($d, $key) => ($templates[$key] ?? null)?->auto_send)->count();
        $outside = $automatic->filter(fn ($d, $key) => $d['audience'] !== 'internal' && ! ($templates[$key] ?? null)?->auto_send)->count();
        $rows[] = $this->check('ok', 'Switches', "{$on} of {$automatic->count()} automatic emails are on", $outside ? "{$outside} email(s) to customers and suppliers are still switched off for automatic sending (they start off on purpose). Turn each on in Master data > Email templates when you are ready." : 'All are on.');

        return $rows;
    }

    /** Whether the people the job emails go to can actually be reached. */
    private function recipients(): array
    {
        $rows = [];
        $live = fn ($q) => $q->whereIn('status', Job::OPEN_STATUSES);

        $noEmail = fn ($q) => $q->where(fn ($w) => $w->whereNull('email')->orWhere('email', ''));

        $customers = Customer::query()->where('is_active', true)->whereHas('jobs', $live)->where(fn ($q) => $noEmail($q)->where(fn ($w) => $w->whereNull('dsr_email')->orWhere('dsr_email', '')))->pluck('name');
        $rows[] = $customers->isNotEmpty()
            ? $this->check('warn', 'Recipients', $customers->count() . ' customer(s) with open jobs have no email address', $customers->take(8)->implode(', ') . ($customers->count() > 8 ? ', ...' : '') . '. Job updates, invoices and reminders cannot reach them.')
            : $this->check('ok', 'Recipients', 'Every customer with an open job has an email address');

        $vendors = Vendor::query()->where('is_active', true)->where('is_transporter', true)->where(fn ($q) => $noEmail($q))->pluck('name');
        $rows[] = $vendors->isNotEmpty()
            ? $this->check('warn', 'Recipients', $vendors->count() . ' transporter(s) have no email address', $vendors->take(8)->implode(', ') . '. Vehicle requests and payment advices cannot reach them.')
            : $this->check('ok', 'Recipients', 'Every transporter has an email address');

        $consignees = Consignee::query()->where('is_active', true)->whereHas('jobs', $live)->where(fn ($q) => $noEmail($q))->count();
        $rows[] = $consignees > 0
            ? $this->check('warn', 'Recipients', "{$consignees} consignee(s) on open jobs have no email address", 'Pre-arrival notices cannot reach them.')
            : $this->check('ok', 'Recipients', 'Every consignee on an open job has an email address');

        $approvers = ['expenses.approve' => 'expense approval', 'vendor_bills.approve' => 'vendor bill approval', 'invoices.create' => 'billing', 'compliance.approve' => 'compliance'];
        $mailer = app(JobMailer::class);

        foreach ($approvers as $permission => $what) {
            if ($mailer->staffWith($permission)->isEmpty()) {
                $rows[] = $this->check('fail', 'Recipients', "Nobody with the right to do {$what} has an email address", "The internal emails for {$what} would have nobody to go to.");
            }
        }

        $unreachable = User::query()->where('is_active', true)->whereNull('customer_id')->whereNull('vendor_id')->where(fn ($q) => $q->whereNull('email_verified_at'))->count();
        if ($unreachable) {
            $rows[] = $this->check('warn', 'Recipients', "{$unreachable} active staff account(s) have an unverified address", 'Check the addresses on the Users screen.');
        }

        return $rows;
    }

    /**
     * Each email in the catalog with how it is set and when it last went out, for the coverage table.
     *
     * @return array<int, array<string, mixed>>
     */
    public function coverage(): array
    {
        $templates = NotificationTemplate::query()->get()->keyBy('key');
        $last = NotificationLog::query()->whereIn('status', ['sent', 'queued'])->selectRaw('template_key, MAX(created_at) AS at, COUNT(*) AS n')->groupBy('template_key')->get()->keyBy('template_key');

        return collect(MailCatalog::all())->map(function ($def, $key) use ($templates, $last) {
            $template = $templates[$key] ?? null;

            return [
                'key' => $key, 'name' => $def['name'], 'audience' => $def['audience'], 'trigger' => $def['trigger'], 'manual' => $def['manual'], 'auto' => $def['auto'],
                'exists' => (bool) $template, 'active' => (bool) $template?->is_active, 'automatic' => (bool) $template?->auto_send,
                'last' => $last[$key]->at ?? null, 'count' => (int) ($last[$key]->n ?? 0),
            ];
        })->values()->all();
    }
}
