<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\NotificationLog;
use App\Models\Quotation;
use App\Models\Setting;
use App\Services\Mail\JobMailer;
use App\Services\Mail\MailComposer;
use App\Services\Mail\MailValues;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * The morning reminders to customers: an invoice about to fall due, an invoice already overdue, and a quotation about to
 * lapse. Each goes out only if its email is switched on for automatic sending; a customer is never sent the same
 * reminder twice for the same document (overdue notices repeat on a set interval, at most four times).
 */
class SendReminders extends Command
{
    protected $signature = 'siam:send-reminders {--dry-run : List what would be sent without sending}';

    protected $description = 'Email payment and quotation reminders to customers';

    private const MAX_OVERDUE_NOTICES = 4;

    public function handle(JobMailer $mailer, MailValues $values, MailComposer $composer): int
    {
        $ahead = (int) Setting::get('mail.reminder_days', 3);
        $repeat = (int) Setting::get('mail.overdue_repeat_days', 7);
        $today = now()->toDateString();
        $sent = 0;

        // An invoice the customer has disputed gets no reminder until Finance resolves the dispute.
        $unpaid = fn () => Invoice::query()->receivable()->whereIn('type', ['tax', 'debit_note'])->whereColumn('paid_amount', '<', 'grand_total_inr')
            ->where(fn ($q) => $q->whereNull('dispute_status')->orWhere('dispute_status', '!=', 'open'))->with('customer');

        if ($ahead > 0 && $mailer->automatic('invoice.reminder', false)) {
            foreach ($unpaid()->whereBetween('due_date', [$today, now()->addDays($ahead)->toDateString()])->get() as $invoice) {
                if ($this->previous('invoice.reminder', $invoice)->exists()) {
                    continue;
                }

                $sent += $this->send('invoice.reminder', $invoice, $invoice->customer, $values->forInvoice($invoice), $composer->invoicePdf($invoice), $mailer);
            }
        }

        if ($mailer->automatic('invoice.overdue', false)) {
            foreach ($unpaid()->whereDate('due_date', '<', $today)->get() as $invoice) {
                $notices = $this->previous('invoice.overdue', $invoice);

                if ($notices->count() >= self::MAX_OVERDUE_NOTICES || ($notices->exists() && $notices->max('created_at') > now()->subDays($repeat))) {
                    continue;
                }

                $sent += $this->send('invoice.overdue', $invoice, $invoice->customer, $values->forInvoice($invoice), $composer->invoicePdf($invoice), $mailer);
            }
        }

        if ($ahead > 0 && $mailer->automatic('quotation.reminder', false)) {
            $due = Quotation::query()->where('direction', 'sale')->where('status', 'sent')->whereBetween('valid_until', [$today, now()->addDays($ahead)->toDateString()])->with('customer')->get();

            foreach ($due as $quotation) {
                if (! $this->previous('quotation.reminder', $quotation)->exists()) {
                    $sent += $this->send('quotation.reminder', $quotation, $quotation->customer, $values->forQuotation($quotation), null, $mailer);
                }
            }
        }

        // A job still on its way past its expected arrival date: tell the customer once for each arrival date.
        if ($mailer->automatic('shipment.delayed', false)) {
            $late = \App\Models\Job::query()->whereIn('status', ['confirmed', 'in_transit', 'under_clearance'])->whereNotNull('eta')->whereDate('eta', '<', $today)
                ->where(fn ($q) => $q->whereNull('delay_notified_for')->orWhereRaw('date(delay_notified_for) <> date(eta)'))->with('customer')->get();

            foreach ($late as $job) {
                $sent += $this->send('shipment.delayed', $job, $job->customer, $values->forJob($job), null, $mailer);

                if (! $this->option('dry-run')) {
                    $job->forceFill(['delay_notified_for' => $job->eta])->save();
                }
            }
        }

        $this->info(($this->option('dry-run') ? 'Would send ' : 'Queued ') . "{$sent} reminder(s).");

        return self::SUCCESS;
    }

    /** Earlier attempts for this document; a "skipped" one (no address) does not count, so it is tried again once an address exists. */
    private function previous(string $key, Model $related)
    {
        return NotificationLog::query()->where('template_key', $key)->where('related_type', $related::class)->where('related_id', $related->getKey())->where('status', '!=', 'skipped');
    }

    private function send(string $key, Model $related, ?Model $party, array $values, ?array $attachment, JobMailer $mailer): int
    {
        if ($this->option('dry-run')) {
            $this->line("{$key}: " . ($related->invoice_no ?? $related->quotation_no ?? $related->job_no) . ' to ' . ($party?->name ?? '(nobody)'));

            return 1;
        }

        try {
            $mailer->sendTo($key, $party, $values, $related, $attachment);

            return 1;
        } catch (\Throwable $e) {
            $this->error("{$key}: {$e->getMessage()}");

            return 0;
        }
    }
}
