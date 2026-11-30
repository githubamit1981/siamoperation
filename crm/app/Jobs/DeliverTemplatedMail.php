<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Delivers one logged email and records the outcome. Retried a few times before it is marked failed. */
class DeliverTemplatedMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(public int $logId)
    {
    }

    public function handle(): void
    {
        $log = NotificationLog::find($this->logId);

        if (! $log) {
            return;
        }

        Mail::send('emails.templated', ['body' => $log->body, 'subject' => $log->subject], function ($message) use ($log) {
            $message->to($log->to_email, $log->to_name)->subject($log->subject);

            if ($log->attachment_path && Storage::disk('local')->exists($log->attachment_path)) {
                $message->attachData(Storage::disk('local')->get($log->attachment_path), $log->attachment_name ?? 'attachment', [
                    'mime' => $log->attachment_mime ?? 'application/octet-stream',
                ]);
            }
        });

        $log->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);

        // The admin addresses in Settings get their copy, with the attachment, before the file is cleared away.
        \App\Services\Mail\AdminCopy::sent($log);

        // The file is only needed until the mail has gone; a failed one keeps it for a retry.
        if ($log->attachment_path) {
            Storage::disk('local')->delete($log->attachment_path);
        }
    }

    public function failed(Throwable $e): void
    {
        NotificationLog::whereKey($this->logId)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);

        if ($log = NotificationLog::find($this->logId)) {
            \App\Services\Mail\AdminCopy::problem($log);
        }
    }
}
