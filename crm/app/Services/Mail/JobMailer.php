<?php

namespace App\Services\Mail;

use App\Models\ComplianceException;
use App\Models\Customer;
use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\NotificationTemplate;
use App\Models\Quotation;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use App\Services\Push\AppPush;
use App\Services\Push\PushLines;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Throwable;

/**
 * The emails the system sends by itself when something happens to a job or a record around it. Each event asks the same
 * three questions before anything goes out: is the master switch on, is this email switched on and set to send
 * automatically (emails to customers and suppliers start off), and is there anyone to send it to. If nobody can be
 * addressed the miss is written to the delivery log as "skipped", so a missing email address is visible rather than silent.
 *
 * A failure here is reported but never allowed to break the screen that caused it: the job is saved either way.
 */
class JobMailer
{
    /** Milestones that tell a customer something worth an email; the rest stay in the daily status report. */
    public const NOTIFY_MILESTONES = ['release', 'customs_clearance', 'bnd_entry'];

    private static int $silenced = 0;

    /** Above zero while a customer is answering from an emailed link: no one is signed in, but a person did act. */
    private static int $external = 0;

    public function __construct(private readonly TemplatedMail $mail, private readonly MailValues $values)
    {
    }

    /** Runs a piece of work (a data load, an import) without any automatic email going out. */
    public static function silently(callable $work): mixed
    {
        self::$silenced++;

        try {
            return $work();
        } finally {
            self::$silenced--;
        }
    }

    /** Runs the work as an outside person's action (for example a customer accepting a quotation online), so the emails it causes still go. */
    public static function onBehalfOfSomeoneOutside(callable $work): mixed
    {
        self::$external++;

        try {
            return $work();
        } finally {
            self::$external--;
        }
    }

    // ------------------------------------------------------------------------------------------------ gates and recipients

    /**
     * The template, if the system may send it on its own right now. An email that reacts to a change needs a person behind
     * the change: a seeder, an import or a data load moving records about must not email anyone. The morning runs, which
     * have no person by design, ask with $requireActor false.
     */
    public function automatic(string $key, bool $requireActor = true): ?NotificationTemplate
    {
        if (self::$silenced > 0 || ! Setting::get('mail.automatic', true) || ($requireActor && ! auth()->check() && self::$external === 0)) {
            return null;
        }

        $template = NotificationTemplate::where('key', $key)->first();

        return $template && $template->is_active && $template->auto_send ? $template : null;
    }

    /** A person's usable address, or null. */
    public function address(Model $party): ?string
    {
        $email = $party instanceof Customer ? ($party->email ?: $party->dsr_email) : ($party->email ?? null);
        $email = trim((string) $email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** Active staff who hold a permission, leaving out the person who did the thing. @return Collection<int, User> */
    public function staffWith(string $permission, ?User $except = null): Collection
    {
        return User::query()->with('role')->where('is_active', true)->whereNull('customer_id')->whereNull('vendor_id')->whereNotNull('email')
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))->get()
            ->filter(fn (User $u) => $u->hasPermission($permission))->values();
    }

    /** Sends to an outside party, or records why it could not (a missing address is logged as skipped). */
    public function sendTo(string $key, ?Model $party, array $values, ?Model $related, ?array $attachment = null): void
    {
        $address = $party ? $this->address($party) : null;

        if (! $address) {
            $this->mail->skip($key, 'No usable email address on ' . ($party ? ($party->name ?? class_basename($party)) : 'the record') . '. Add one on the master record.', $party?->name ?? null, $related);

            return;
        }

        $this->mail->send($key, $address, $party->name ?? null, $values, $related, auth()->id(), $attachment);
    }

    /** Sends the same email to each staff member. @param Collection<int, User> $users */
    private function toStaff(string $key, Collection $users, array $values, ?Model $related): void
    {
        $reference = PushLines::referenceOf($related);
        // The phone alert depends only on the person's push choices, not on the email's switches (but not during a silent data load).
        if (self::$silenced === 0) {
            foreach ($users as $user) {
                $this->guard(fn () => AppPush::send($user, $key, $reference, isset($values['link']) ? (string) $values['link'] : null));
            }
        }

        if (! $this->automatic($key)) {
            return;
        }

        if ($users->isEmpty()) {
            $this->mail->skip($key, 'Nobody with the right to act on this has an email address.', null, $related);

            return;
        }

        foreach ($users as $user) {
            $this->mail->send($key, $user->email, $user->name, $values, $related);
        }
    }

    private function guard(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }

    // ------------------------------------------------------------------------------------------------ events

    public function jobStatusChanged(Job $job, ?string $from): void
    {
        $this->guard(function () use ($job) {
            match ($job->status) {
                'confirmed' => $this->automatic('job.confirmed') && $this->sendTo('job.confirmed', $job->customer, $this->values->forJob($job), $job),
                'delivered' => $this->automatic('shipment.delivered') && $this->sendTo('shipment.delivered', $job->customer, $this->values->forJobWithTable($job), $job),
                'cancelled' => $this->automatic('job.cancelled') && $this->sendTo('job.cancelled', $job->customer, $this->values->forJob($job), $job),
                'billing_pending' => $this->toStaff('job.ready_to_bill', $this->staffWith('invoices.create', auth()->user()), $this->values->forJob($job), $job),
                default => null,
            };
        });
    }

    public function milestoneCompleted(JobMilestone $milestone): void
    {
        if (! in_array($milestone->code, self::NOTIFY_MILESTONES, true)) {
            return;
        }

        $this->guard(function () use ($milestone) {
            if (! $this->automatic('shipment.update')) {
                return;
            }

            $vehicle = $milestone->jobVehicle()->with('job.customer')->first();

            if ($vehicle) {
                $this->sendTo('shipment.update', $vehicle->job->customer, $this->values->forVehicle($vehicle, $milestone), $vehicle->job);
            }
        });
    }

    public function expenseChanged(ExpenseEntry $expense): void
    {
        $this->guard(function () use ($expense) {
            $actor = auth()->user();

            if ($expense->status === 'submitted') {
                $this->toStaff('expense.submitted', $this->staffWith('expenses.approve', $actor), $this->values->forExpense($expense, $expense->creator), $expense);
            }

            if (in_array($expense->status, ['approved', 'rejected'], true) && $expense->creator && $expense->creator->id !== $actor?->id) {
                $this->toStaff('expense.decided', collect([$expense->creator]), $this->values->forExpense($expense, $actor, $expense->status, (string) $expense->rejection_reason), $expense);
            }
        });
    }

    public function vendorBillSubmitted(VendorBill $bill): void
    {
        $this->guard(function () use ($bill) {
            $this->toStaff('vendor_bill.submitted', $this->staffWith('vendor_bills.approve', auth()->user()), $this->values->forVendorBill($bill, auth()->user()), $bill);
        });
    }

    public function vendorPaid(VendorPayment $payment): void
    {
        $this->guard(function () use ($payment) {
            if ($this->automatic('vendor.payment_advice')) {
                $this->sendTo('vendor.payment_advice', $payment->vendor, $this->values->forVendorPayment($payment), $payment);
            }
        });
    }

    public function receiptRecorded(Receipt $receipt): void
    {
        $this->guard(function () use ($receipt) {
            if ($this->automatic('receipt.acknowledgement')) {
                $this->sendTo('receipt.acknowledgement', $receipt->customer, $this->values->forReceipt($receipt), $receipt);
            }
        });
    }

    public function complianceRaised(ComplianceException $finding): void
    {
        $this->guard(function () use ($finding) {
            $job = $finding->job;

            if ($finding->was_overridden || ! $job) {
                return;
            }

            $values = [
                'job_no' => $job->job_no, 'customer' => $job->customer?->name ?? '-', 'rule' => (string) $finding->rule_code, 'message' => $this->values->text($finding->message),
                'severity' => (string) $finding->severity, 'link' => route('compliance.screen', $job), 'company' => $this->values->company($job->billingEntity),
            ];
            $this->toStaff('compliance.hold', $this->staffWith('compliance.approve', auth()->user()), $values, $job);
        });
    }

    public function complianceSignedOff(Job $job, User $by, ?string $note): void
    {
        $this->guard(function () use ($job, $by, $note) {
            $creator = $job->creator;

            if (! $creator || $creator->id === $by->id) {
                return;
            }

            $values = ['job_no' => $job->job_no, 'customer' => $job->customer?->name ?? '-', 'user' => $by->name, 'note' => $this->values->text($note, ''), 'link' => route('jobs.show', $job), 'company' => $this->values->company($job->billingEntity)];
            $this->toStaff('compliance.signed_off', collect([$creator]), $values, $job);
        });
    }

    public function quotationDecided(Quotation $quotation): void
    {
        if ($quotation->direction !== 'sale' || ! in_array($quotation->status, ['approved', 'rejected'], true)) {
            return;
        }

        $this->guard(function () use ($quotation) {
            $values = $this->values->forQuotation($quotation, (string) $quotation->rejection_reason);

            if ($quotation->creator && $quotation->creator->id !== auth()->id()) {
                $this->toStaff('quotation.decided', collect([$quotation->creator]), $values + ['decision' => $quotation->status, 'link' => route('quotations.show', $quotation)], $quotation);
            }

            if ($quotation->status === 'approved' && $this->automatic('quotation.accepted')) {
                $this->sendTo('quotation.accepted', $quotation->customer, $values, $quotation);
            }
        });
    }

    /** A customer asked for a booking from the portal: tell the staff who can act on it, for the modes they work in. */
    public function bookingRequested(\App\Models\BookingRequest $request): void
    {
        $this->guard(function () use ($request) {
            $staff = $this->staffWith('jobs.create')->filter(fn (User $u) => ! $u->isOperationScoped() || in_array($request->operation_type, $u->allowedOperationTypes(), true));

            $values = [
                'customer' => $request->customer?->name ?? '-', 'route' => $request->loading_point . ' to ' . $request->delivery_point, 'cargo' => $request->cargo_description,
                'mode' => $request->modeLabel() . ', ' . $request->shipment_type, 'vehicles' => (string) $request->vehicles_needed,
                'ready_on' => $request->ready_on?->format('d M Y') ?? 'not given', 'contact' => trim(($request->contact_name ?? '') . ' ' . ($request->contact_phone ?? '')) ?: '-',
                'note' => $this->values->text($request->notes, ''), 'link' => route('booking-requests.index'), 'company' => $this->values->company(),
            ];

            $this->toStaff('booking.requested', $staff, $values, $request);
        });
    }

    public function userCreated(User $user): void
    {
        $this->guard(function () use ($user) {
            if ($this->automatic('user.welcome')) {
                $this->mail->send('user.welcome', $user->email, $user->name, $this->values->forUser($user), $user, auth()->id());
            }
        });
    }

    /** The vendor a transporter request or rate enquiry goes to. */
    public function vendorFor(Job $job): ?Vendor
    {
        return $job->transporter ?? $job->vehicles()->with('transporter')->get()->pluck('transporter')->filter()->first();
    }
}
