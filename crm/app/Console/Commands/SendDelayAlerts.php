<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\PortalNotification;
use App\Services\Push\AppPush;
use App\Services\Mail\JobMailer;
use App\Services\Mail\MailValues;
use App\Services\Mail\PortalMailer;
use App\Services\Mail\TemplatedMail;
use App\Support\CustomerView;
use Illuminate\Console\Command;
use Throwable;

/**
 * Each morning, tells every customer with a portal login which of their trucks, containers or wagons are behind their
 * planned dates. Nothing is sent when nothing is late. Every login gets a bell notice and a phone push (the push follows
 * its own choices); the email follows the login's choices and the "Delayed shipments alert" template's switch (it starts
 * off, like every email that goes to a customer unasked).
 */
class SendDelayAlerts extends Command
{
    protected $signature = 'siam:send-delay-alerts';

    protected $description = 'Email customers with a portal login about their shipments that are behind schedule';

    public function handle(TemplatedMail $mail, JobMailer $jobMailer, MailValues $values): int
    {
        // The bell and the phone push go out regardless; only the email follows the template's switch.
        $emailOn = (bool) $jobMailer->automatic('portal.delay_alert', false);

        if (! $emailOn) {
            $this->line('The "Delayed shipments alert" email is switched off. No emails will be sent; bell and phone alerts still go.');
        }

        $sent = 0;

        foreach (Customer::where('is_active', true)->get() as $customer) {
            $logins = PortalMailer::customerLogins($customer->id);
            if ($logins->isEmpty()) {
                continue;
            }

            $jobIds = Job::query()->open()->where(fn ($q) => $q->where('customer_id', $customer->id)->orWhere('billing_to_customer_id', $customer->id))->select('id');
            $late = JobVehicle::whereIn('job_id', $jobIds)->whereNotIn('status', ['delivered', 'cancelled'])->with(['job', 'milestones'])->get()
                ->map(fn (JobVehicle $u) => [$u, CustomerView::overdueSteps($u)->first()])
                ->filter(fn ($pair) => $pair[1] !== null);

            if ($late->isEmpty()) {
                continue;
            }

            $table = $values->table(['Shipment', 'Truck / container / wagon', 'Waiting for', 'Was due'], $late->map(fn ($pair) => [
                $pair[0]->job->job_no, $pair[0]->vehicle_no, $pair[1]->name, $pair[1]->planned_date->format('d M Y'),
            ])->all());

            foreach ($logins as $user) {
                // The bell always gets it; the phone follows the login's push choices (checked inside AppPush).
                try {
                    $notification = PortalNotification::create([
                        'user_id' => $user->id, 'customer_id' => $customer->id, 'template_key' => 'portal.delay_alert',
                        'title' => 'A shipment is running late', 'url' => route('portal.reports.status'),
                    ]);
                    AppPush::send($user, 'portal.delay_alert', null, $notification->url);
                } catch (Throwable $e) {
                    report($e);
                }

                // A login that switched delay alerts off on its profile gets no email.
                if (! $emailOn || in_array('delays', (array) $user->portal_mail_off, true)) {
                    continue;
                }

                $mail->send('portal.delay_alert', $user->email, $user->name, [
                    'name' => $user->name, 'customer' => $customer->name, 'count' => (string) $late->count(), 'table' => $table,
                    'link' => route('portal.reports.status'), 'company' => $values->company(),
                ], $customer);
                $sent++;
            }

            $this->line("{$customer->name}: {$late->count()} late");
        }

        $this->info("{$sent} delay alert(s) sent.");

        return self::SUCCESS;
    }
}
