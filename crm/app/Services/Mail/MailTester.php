<?php

namespace App\Services\Mail;

use App\Jobs\DeliverTemplatedMail;
use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The "send me a test email" tool: proves the mail account works (sent straight away, so a wrong password or blocked port shows up as
 * the server's own message) and that the queue and scheduler carry mail (sent the way every real email goes, then watched in the log).
 */
class MailTester
{
    public const DIRECT = 'system.test.direct';

    public const QUEUED = 'system.test.queued';

    /** What the mail setup is, with no secrets: what an administrator needs to check against the mail account. */
    public function settings(): array
    {
        $mailer = (string) config('mail.default');
        $smtp = config('mail.mailers.smtp', []);

        return [
            'mailer' => $mailer,
            'delivers' => ! in_array($mailer, ['log', 'array'], true),
            'host' => $mailer === 'smtp' ? ($smtp['host'] ?? null) : null,
            'port' => $mailer === 'smtp' ? ($smtp['port'] ?? null) : null,
            'encryption' => $mailer === 'smtp' ? ($smtp['scheme'] ?? ($smtp['encryption'] ?? null)) : null,
            'username' => $mailer === 'smtp' ? ($smtp['username'] ?? null) : null,
            'from' => (string) config('mail.from.address'),
            'from_name' => (string) config('mail.from.name'),
            'queue' => (string) config('queue.default'),
            'app_url' => (string) config('app.url'),
        ];
    }

    /** Sends at once, bypassing the queue. A failure is returned as the log entry's error, never thrown. */
    public function sendDirect(string $to, User $by): NotificationLog
    {
        $log = $this->log(self::DIRECT, $to, $by, 'straight away, without the queue');

        try {
            Mail::send('emails.templated', ['body' => $log->body, 'subject' => $log->subject], fn ($message) => $message->to($to)->subject($log->subject));
            $log->update(['status' => 'sent', 'sent_at' => now()]);
        } catch (Throwable $e) {
            $log->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
        }

        return $log->fresh();
    }

    /** Puts a test email on the queue exactly as a real email is, so the queue worker and the scheduler are tested as well. */
    public function sendQueued(string $to, User $by): NotificationLog
    {
        $log = $this->log(self::QUEUED, $to, $by, 'through the queue, the way every real email goes');
        DeliverTemplatedMail::dispatch($log->id);

        return $log;
    }

    /** @return \Illuminate\Support\Collection<int, NotificationLog> */
    public function recent(int $limit = 10)
    {
        return NotificationLog::whereIn('template_key', [self::DIRECT, self::QUEUED])->latest('id')->limit($limit)->get();
    }

    private function log(string $key, string $to, User $by, string $how): NotificationLog
    {
        $settings = $this->settings();
        $subject = 'Test email from ' . config('app.name') . ' (' . now()->format('d M Y, H:i') . ')';
        $body = implode("\n\n", [
            'This is a test email from ' . config('app.name') . '.',
            'If you can read this, the mail account is working and the message reached ' . $to . '.',
            'Sent ' . $how . ', requested by ' . $by->name . ' on ' . now()->format('d M Y \a\t H:i') . '.',
            'Sent from ' . $settings['from'] . ' through ' . $settings['mailer'] . ($settings['host'] ? ' at ' . $settings['host'] . ':' . $settings['port'] : '') . '. Site address: ' . $settings['app_url'] . '.',
        ]);

        return NotificationLog::create([
            'template_key' => $key, 'to_email' => $to, 'to_name' => null, 'subject' => $subject, 'body' => $body, 'status' => 'queued', 'sent_by' => $by->id,
        ]);
    }
}
