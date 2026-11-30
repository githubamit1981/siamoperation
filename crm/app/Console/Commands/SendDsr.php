<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\JobVehicle;
use App\Services\Mail\TemplatedMail;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Emails each subscribed customer the vehicles still in progress on their jobs, with the milestone each has reached.
 * Customers subscribe by ticking "Daily status report" and giving an address on their master record, or from their portal
 * profile, choosing daily or weekly (on a day) and up to five addresses. A customer with nothing in progress is skipped
 * rather than sent an empty report. Runs every day; a weekly subscriber is sent only on their day.
 */
class SendDsr extends Command
{
    protected $signature = 'siam:send-dsr {--customer= : Send to one customer id only} {--dry-run : List who would be emailed without sending}';

    protected $description = 'Email the daily status report to subscribed customers';

    public function handle(TemplatedMail $mail): int
    {
        // Each customer chooses daily, or weekly on a day; asking for one customer by id sends regardless.
        $customers = Customer::query()
            ->where('is_active', true)->where('dsr_daily', true)->whereNotNull('dsr_email')
            ->when($this->option('customer'), fn ($q, $id) => $q->whereKey($id))
            ->get()
            ->filter(fn (Customer $c) => $this->option('customer') || $c->dsrDueOn(now()));

        $sent = 0;

        foreach ($customers as $customer) {
            $vehicles = JobVehicle::query()
                ->whereHas('job', fn ($j) => $j->where('customer_id', $customer->id))
                ->whereIn('status', \App\Models\JobVehicle::MOVING_STATUSES)
                ->with(['job.loadingPoint', 'job.deliveryPoint', 'milestones'])
                ->get();

            if ($vehicles->isEmpty()) {
                continue;
            }

            $recipients = $customer->dsrRecipients();

            if ($this->option('dry-run')) {
                $this->line("{$customer->name} <" . implode(', ', $recipients) . ">: {$vehicles->count()} vehicle(s)");
                $sent++;

                continue;
            }

            $values = [
                'customer' => $customer->name,
                'date' => now()->format('d M Y'),
                'count' => $vehicles->count(),
                'table' => $this->htmlTable($vehicles),
                'company' => config('app.name'),
            ];

            // One email per address, so each is logged (and can fail) on its own.
            foreach ($recipients as $to) {
                try {
                    $mail->send('dsr.daily', $to, $customer->name, $values, $customer);
                    $sent++;
                } catch (\Throwable $e) {
                    $this->error("{$customer->name} <{$to}>: {$e->getMessage()}");
                }
            }
        }

        $this->info(($this->option('dry-run') ? 'Would send ' : 'Queued ') . "{$sent} status report(s).");

        return self::SUCCESS;
    }

    /** One compact HTML table. Every value is escaped, because job and vehicle text is user-entered. */
    private function htmlTable($vehicles): string
    {
        $cell = 'style="border:1px solid #cbd5e1;padding:6px 8px;text-align:left;font-size:13px;"';
        $rows = $vehicles->map(function (JobVehicle $v) use ($cell) {
            $milestone = $v->currentMilestone();
            $since = $milestone?->actual_date ? $milestone->actual_date->format('d M') : '—';

            return '<tr>'
                . "<td {$cell}>" . e($v->job->job_no) . '</td>'
                . "<td {$cell}>" . e($v->displayVehicleNo()) . '</td>'
                . "<td {$cell}>" . e($v->lr_no ?: '—') . '</td>'
                . "<td {$cell}>" . e(Str::limit(($v->job->loadingPoint?->name ?? '—') . ' → ' . ($v->job->deliveryPoint?->name ?? '—'), 60)) . '</td>'
                . "<td {$cell}>" . e($milestone?->name ?? 'Not started') . '</td>'
                . "<td {$cell}>" . e($since) . '</td>'
                . '</tr>';
        })->implode('');

        $head = collect(['Job', 'Vehicle', 'LR', 'Route', 'Latest milestone', 'Since'])->map(fn ($h) => "<th {$cell}>{$h}</th>")->implode('');

        return '<table style="border-collapse:collapse;width:100%;"><tr>' . $head . '</tr>' . $rows . '</table>';
    }
}
