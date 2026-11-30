<?php

namespace App\Services\Mail;

use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The admin addresses in Settings > Email ("mail.admin_copy") get their own copy of every email the system sends, with
 * who it went to, when, which record and who sent it on top, and a short note when an email fails or is skipped.
 *
 * A copy is a separate message, so the customer never sees these addresses, and it is sent straight with Mail (not
 * through TemplatedMail) so it never lands in the email log or copies itself. A copy that cannot be sent is only
 * written to the application log: it must never stop or fail the real email.
 */
class AdminCopy
{
    /**
     * Emails carrying a personal sign-in or password link. The admins are told one went out, but never get the message
     * itself: the link would let whoever reads the copy into that person's account.
     */
    public const PRIVATE = ['password.reset', 'portal.invitation', 'portal.verify_email', 'user.welcome'];

    /** The addresses in a comma-separated list: valid ones only, lower case, each once. */
    public static function parse(string $value): array
    {
        return collect(preg_split('/[,;\s]+/', $value, -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($email) => mb_strtolower(trim($email)))
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()->values()->all();
    }

    /** @return string[] */
    public static function recipients(): array
    {
        return self::parse((string) Setting::get('mail.admin_copy', ''));
    }

    /** A copy of an email that has just gone out, with its attachment. */
    public static function sent(NotificationLog $log): void
    {
        self::deliver($log, '[Copy] ' . $log->subject, 'Sent', true);
    }

    /** An email that failed for good, or was skipped because nobody could be addressed. */
    public static function problem(NotificationLog $log): void
    {
        self::deliver($log, ($log->status === 'skipped' ? '[Not sent - skipped] ' : '[Not sent - failed] ') . $log->subject,
            $log->status === 'skipped' ? 'Skipped: not sent' : 'Failed: not delivered', false);
    }

    private static function deliver(NotificationLog $log, string $subject, string $outcome, bool $withMessage): void
    {
        // The person it was meant for is not copied twice when they are also on the admin list.
        $to = array_values(array_diff(self::recipients(), [mb_strtolower((string) $log->to_email)]));

        if ($to === []) {
            return;
        }

        $private = in_array($log->template_key, self::PRIVATE, true);
        $withMessage = $withMessage && ! $private;

        try {
            $preface = view('emails.partials.admin-copy-details', [
                'log' => $log,
                'outcome' => $outcome,
                'private' => $private,
                'template' => NotificationTemplate::where('key', $log->template_key)->value('name') ?? $log->template_key,
                'record' => self::record($log),
            ])->render();

            Mail::send('emails.templated', [
                'subject' => $subject,
                'preface' => $preface,
                'body' => $withMessage ? (string) $log->body : '',
            ], function ($message) use ($to, $subject, $log, $withMessage) {
                $message->to($to)->subject($subject);

                if ($withMessage && $log->attachment_path && Storage::disk('local')->exists($log->attachment_path)) {
                    $message->attachData(Storage::disk('local')->get($log->attachment_path), $log->attachment_name ?? 'attachment', [
                        'mime' => $log->attachment_mime ?? 'application/octet-stream',
                    ]);
                }
            });
        } catch (Throwable $e) {
            Log::warning('Admin copy of an email could not be sent', ['notification_log_id' => $log->id, 'error' => $e->getMessage()]);
        }
    }

    /** The record the email is about, as a label and (where it has a page) a link: "Quotation QT2627/0012". */
    private static function record(NotificationLog $log): ?array
    {
        $model = $log->related_type && $log->related_id ? $log->related : null;

        if (! $model) {
            return null;
        }

        $number = collect(['job_no', 'invoice_no', 'quotation_no', 'lr_no', 'bill_no', 'receipt_no', 'name'])
            ->map(fn ($field) => $model->getAttribute($field))->first(fn ($value) => filled($value)) ?? '#' . $model->getKey();

        $route = [
            \App\Models\Job::class => 'jobs.show',
            \App\Models\Invoice::class => 'invoices.show',
            \App\Models\Quotation::class => 'quotations.show',
            \App\Models\LrRegister::class => 'lr.show',
            \App\Models\VendorBill::class => 'vendor-bills.show',
            \App\Models\Receipt::class => 'receipts.show',
        ][$model::class] ?? null;

        return [
            'label' => \Illuminate\Support\Str::headline(class_basename($model)) . ' ' . $number,
            'link' => $route && \Illuminate\Support\Facades\Route::has($route) ? route($route, $model) : null,
        ];
    }
}
