<?php

namespace App\Services\Mail;

use App\Jobs\DeliverTemplatedMail;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Sends one of the editable emails and keeps a record of it (`F-SYS-06`).
 *
 * The message is written to the delivery log first, then sent straight away, in the same request, so it leaves
 * immediately in the normal case. If the mail server is slow or down (the connection has a short timeout so this
 * cannot hang the screen for long), the attempt is left `queued` and handed to the background queue instead, so
 * it still goes out once the mail server, or the scheduler, is working again — nothing is lost either way. An
 * attachment is stored under
 * `storage/app/mail-attachments` until it has gone out, because a queued job cannot carry a large file itself.
 */
class TemplatedMail
{
    /**
     * @param  array<string, mixed>  $values  placeholder values
     * @param  array{name: string, mime: string, data: string}|null  $attachment
     */
    public function send(string $templateKey, string $toEmail, ?string $toName, array $values, ?Model $related = null, ?int $sentBy = null, ?array $attachment = null): NotificationLog
    {
        $template = NotificationTemplate::where('key', $templateKey)->first();

        if (! $template || ! $template->is_active) {
            throw new RuntimeException('This email is switched off or has no template. Check Master data > Email templates.');
        }

        $message = $template->render($values);
        $path = null;

        if ($attachment) {
            $path = 'mail-attachments/' . bin2hex(random_bytes(8)) . '-' . preg_replace('/[^A-Za-z0-9._-]/', '_', $attachment['name']);
            \Illuminate\Support\Facades\Storage::disk('local')->put($path, $attachment['data']);
        }

        $log = NotificationLog::create([
            'template_key' => $templateKey,
            'to_email' => $toEmail,
            'to_name' => $toName,
            'subject' => $message['subject'],
            'related_type' => $related ? $related::class : null,
            'related_id' => $related?->getKey(),
            'attachment_name' => $attachment['name'] ?? null,
            'attachment_path' => $path,
            'attachment_mime' => $attachment['mime'] ?? null,
            'body' => $message['body'],
            'status' => 'queued',
            'sent_by' => $sentBy,
        ]);

        try {
            (new DeliverTemplatedMail($log->id))->handle();
        } catch (\Throwable) {
            // The immediate attempt failed (mail server down, timed out, ...). $log is still 'queued': hand it
            // to the background queue so the scheduler retries it once the server, or the mail host, is back.
            DeliverTemplatedMail::dispatch($log->id);
        }

        return $log->refresh();
    }

    /** Records an email that could not be sent because nobody could be addressed, so "why did nothing go?" has an answer. */
    public function skip(string $templateKey, string $reason, ?string $toName = null, ?Model $related = null): NotificationLog
    {
        $log = NotificationLog::create([
            'template_key' => $templateKey,
            'to_email' => null,
            'to_name' => $toName,
            'subject' => NotificationTemplate::where('key', $templateKey)->value('name') ?? $templateKey,
            'related_type' => $related ? $related::class : null,
            'related_id' => $related?->getKey(),
            'status' => 'skipped',
            'error' => $reason,
        ]);

        AdminCopy::problem($log);

        return $log;
    }

    /** Retries a failed email, immediately if possible, falling back to the queue as in send(). */
    public function retry(NotificationLog $log): void
    {
        $log->update(['status' => 'queued', 'error' => null]);

        try {
            (new DeliverTemplatedMail($log->id))->handle();
        } catch (\Throwable) {
            DeliverTemplatedMail::dispatch($log->id);
        }
    }
}
