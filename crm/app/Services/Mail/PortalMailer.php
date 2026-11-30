<?php

namespace App\Services\Mail;

use App\Models\CustomerSignup;
use App\Models\CustomerUpload;
use App\Models\Invoice;
use App\Models\PortalQuery;
use App\Models\PortalQueryMessage;
use App\Models\Role;
use App\Models\User;
use App\Services\Push\AppPush;
use App\Services\Push\PushLines;
use Illuminate\Support\Collection;
use Throwable;

/**
 * The customer portal's emails: account sign-up and approval, queries, uploads and invoice disputes. Each goes through
 * the email templates (so wording is edited under Master data > Email templates) and honours each template's on/off.
 * A failure to send is logged but never breaks what the person was doing.
 */
class PortalMailer
{
    /**
     * What a customer login can switch off on its profile, and which emails each choice covers. Account and security
     * emails (invitation, password changed, new sign-in) are not in here: they always go.
     */
    public const PREFERENCES = [
        'shipments' => ['label' => 'Shipment booked, and each truck / container delivered with its proof of delivery', 'keys' => ['portal.shipment_booked', 'portal.unit_delivered']],
        'delays' => ['label' => 'Morning alert when a shipment is running late', 'keys' => ['portal.delay_alert']],
        'documents' => ['label' => 'A document we need from you', 'keys' => ['portal.document_requested']],
        'quotations' => ['label' => 'A new quotation waiting for your answer', 'keys' => ['portal.quotation_waiting']],
        'invoices' => ['label' => 'A new invoice (with the PDF attached)', 'keys' => ['portal.invoice_issued']],
        'replies' => ['label' => 'Our replies: queries, documents you sent, disputes and payments', 'keys' => ['portal.query_answered', 'portal.upload_reviewed', 'portal.dispute_resolved', 'portal.payment_reviewed']],
    ];

    public function __construct(private TemplatedMail $mail, private JobMailer $jobMailer, private MailValues $values)
    {
    }

    /** The preference that covers an email, if the customer may switch it off. */
    public static function preferenceFor(string $key): ?string
    {
        foreach (self::PREFERENCES as $preference => $meta) {
            if (in_array($key, $meta['keys'], true)) {
                return $preference;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------------------------------------ invitations and security

    /** Staff invite an existing customer: a link to set a password, valid for some days. */
    public function invitation(User $user, string $link, int $days, ?User $invitedBy): void
    {
        $this->guard(fn () => $this->toAddress('portal.invitation', $user->email, $user->name, [
            'name' => $user->name, 'customer' => $user->customer?->name ?? '-', 'email' => $user->email, 'link' => $link, 'days' => (string) $days,
            'invited_by' => $invitedBy?->name ?? 'our team',
        ], $user));
    }

    public function passwordChanged(User $user): void
    {
        $this->outside(fn () => $this->toAddress('account.password_changed', $user->email, $user->name, [
            'name' => $user->name, 'when' => now()->timezone($user->timezone ?: config('app.timezone'))->format('d M Y, H:i'),
            'link' => route('customer.password.request'),
        ], $user));
    }

    public function newSignIn(User $user, string $device, string $ip): void
    {
        $this->outside(fn () => $this->toAddress('account.new_sign_in', $user->email, $user->name, [
            'name' => $user->name, 'when' => now()->timezone($user->timezone ?: config('app.timezone'))->format('d M Y, H:i'),
            'device' => $device, 'ip' => $ip, 'link' => route('customer.password.request'),
        ], $user));
    }

    // ------------------------------------------------------------------------------------------------ shipments, quotations, invoices

    public function shipmentBooked(\App\Models\Job $job): void
    {
        $this->guard(fn () => $this->toCustomer('portal.shipment_booked', $job->customer_id, fn (User $u) => [
            'name' => $u->name, 'link' => route('portal.track.show', $job->id),
        ] + $this->values->forJob($job), $job));
    }

    public function unitDelivered(\App\Models\JobVehicle $unit): void
    {
        $job = $unit->job;
        $this->guard(fn () => $this->toCustomer('portal.unit_delivered', $job?->customer_id, fn (User $u) => [
            'name' => $u->name, 'job_no' => $job->job_no, 'vehicle_no' => $unit->vehicle_no ?: '-', 'received_by' => $unit->pod_received_by ?: '-',
            'delivered_at' => $unit->pod_received_at?->format('d M Y, H:i') ?? '-',
            'condition' => ['ok' => 'in good order', 'shortage' => 'with a shortage noted', 'damage' => 'with damage noted'][$unit->pod_condition] ?? 'as recorded',
            'route' => $this->values->forJob($job)['route'], 'link' => route('portal.job', $job->id),
        ], $unit));
    }

    public function quotationWaiting(\App\Models\Quotation $quotation): void
    {
        $this->guard(fn () => $this->toCustomer('portal.quotation_waiting', $quotation->customer_id, fn (User $u) => [
            'name' => $u->name, 'number' => $quotation->quotation_no,
            'total' => ($quotation->currency?->code ?? 'INR') . ' ' . \App\Support\Format::money($quotation->grand_total),
            'valid_until' => $quotation->valid_until?->format('d M Y') ?? '-', 'link' => route('portal.quotations', ['show' => 'waiting']),
        ], $quotation));
    }

    /** A new invoice, with its PDF, to each customer login that wants it. */
    public function invoiceIssued(Invoice $invoice): void
    {
        $this->guard(function () use ($invoice) {
            $invoice->load(['customer.state', 'customer.country', 'billingEntity.state', 'billingEntity.bank', 'billingEntity.country', 'job', 'currency', 'lines']);
            $pdf = null;
            $attachment = function () use ($invoice, &$pdf) {
                $pdf ??= \Barryvdh\DomPDF\Facade\Pdf::loadView('invoices.print', ['invoice' => $invoice, 'pdf' => true])->setPaper('a4')->output();

                return ['name' => 'Invoice ' . str_replace(['/', '\\'], '-', (string) $invoice->invoice_no) . '.pdf', 'mime' => 'application/pdf', 'data' => $pdf];
            };

            $this->toCustomer('portal.invoice_issued', $invoice->customer_id, fn (User $u) => [
                'name' => $u->name, 'number' => $invoice->invoice_no ?? '-', 'total' => '₹ ' . \App\Support\Format::money($invoice->grand_total_inr),
                'due_date' => $invoice->due_date?->format('d M Y') ?? '-', 'job_no' => $invoice->job?->job_no ?? '-', 'link' => route('portal.invoices'),
            ], $invoice, $attachment);
        });
    }

    public function documentRequested(\App\Models\CustomerDocumentRequest $request): void
    {
        $this->guard(fn () => $this->toCustomer('portal.document_requested', $request->customer_id, fn (User $u) => [
            'name' => $u->name, 'document' => $request->title, 'job_no' => $request->job?->job_no ?? '-',
            'due' => $request->due_on ? 'by ' . $request->due_on->format('d M Y') : 'as soon as you can', 'note' => $request->note ?? '',
            'link' => route('portal.job', $request->job_id) . '#send-document',
        ], $request));
    }

    // ------------------------------------------------------------------------------------------------ payment advices

    public function paymentAdvised(\App\Models\PaymentAdvice $advice): void
    {
        $this->guard(fn () => $this->toStaff('portal.payment_advised', $this->jobMailer->staffWith('receipts.create'), [
            'customer' => $advice->customer?->name ?? '-', 'amount' => '₹ ' . \App\Support\Format::money($advice->amount), 'reference' => $advice->reference_no,
            'paid_on' => $advice->paid_on?->format('d M Y') ?? '-', 'invoice' => $advice->invoice?->invoice_no ?? 'on account',
            'link' => route('customer-portal.payments'),
        ], $advice));
    }

    public function paymentReviewed(\App\Models\PaymentAdvice $advice): void
    {
        $confirmed = $advice->status === 'confirmed';
        $this->guard(fn () => $this->toCustomer('portal.payment_reviewed', $advice->customer_id, fn (User $u) => [
            'name' => $u->name, 'amount' => '₹ ' . \App\Support\Format::money($advice->amount), 'reference' => $advice->reference_no,
            'decision' => $confirmed ? 'received and recorded' : 'not matched yet', 'reason' => $confirmed ? '' : 'Reason: ' . ($advice->rejection_reason ?: '-'),
            'link' => route('portal.invoices'),
        ], $advice));
    }

    // ------------------------------------------------------------------------------------------------ accounts

    public function verifyEmail(CustomerSignup $signup, string $link, int $hours): void
    {
        $this->outside(fn () => $this->toAddress('portal.verify_email', $signup->email, $signup->contact_name, [
            'name' => $signup->contact_name, 'customer' => $signup->company_name, 'link' => $link, 'hours' => (string) $hours,
        ], $signup));
    }

    public function signupWaiting(CustomerSignup $signup): void
    {
        $this->outside(function () use ($signup) {
            $existing = $signup->existingCustomer();
            $this->toStaff('portal.signup_waiting', $this->jobMailer->staffWith('customer_portal.approve'), [
                'customer' => $signup->company_name, 'contact' => $signup->contact_name, 'email' => $signup->email, 'gstin' => $signup->gstin ?: '-',
                'existing' => $existing ? "already a customer ({$existing->name}); approving gives this person access to its shipments and invoices" : 'a new customer',
                'link' => route('customer-portal.signups.show', $signup),
            ], $signup);
        });
    }

    public function approved(CustomerSignup $signup): void
    {
        $this->guard(fn () => $this->toAddress('portal.approved', $signup->email, $signup->contact_name, [
            'name' => $signup->contact_name, 'customer' => $signup->customer?->name ?? $signup->company_name, 'email' => $signup->email,
            'link' => route('customer.login'),
        ], $signup));
    }

    public function rejected(CustomerSignup $signup): void
    {
        $this->guard(fn () => $this->toAddress('portal.rejected', $signup->email, $signup->contact_name, [
            'name' => $signup->contact_name, 'customer' => $signup->company_name, 'reason' => $signup->rejection_reason ?: '-',
        ], $signup));
    }

    // ------------------------------------------------------------------------------------------------ queries

    public function queryRaised(PortalQuery $query, PortalQueryMessage $message): void
    {
        $this->guard(fn () => $this->toStaff('portal.query_raised', $this->jobMailer->staffWith('customer_portal.edit'), [
            'customer' => $query->customer?->name ?? '-', 'reference' => $query->reference(), 'type' => $query->typeLabel(), 'subject' => $query->subject,
            'job_no' => $query->job?->job_no ?? 'their account', 'message' => $message->body, 'link' => route('customer-portal.queries.show', $query),
        ], $query));
    }

    public function queryAnswered(PortalQuery $query, PortalQueryMessage $message): void
    {
        $this->guard(fn () => $this->toCustomer('portal.query_answered', $query->customer_id, fn (User $u) => [
            'name' => $u->name, 'reference' => $query->reference(), 'subject' => $query->subject, 'job_no' => $query->job?->job_no ?? 'your account',
            'message' => $message->body, 'link' => route('portal.queries.show', $query),
        ], $query));
    }

    // ------------------------------------------------------------------------------------------------ uploads

    public function uploadReceived(CustomerUpload $upload): void
    {
        $this->guard(fn () => $this->toStaff('portal.upload_received', $this->jobMailer->staffWith('customer_portal.edit'), [
            'customer' => $upload->customer?->name ?? '-', 'job_no' => $upload->job?->job_no ?? 'company documents (KYC)', 'document' => $upload->title,
            'link' => route('customer-portal.uploads'),
        ], $upload));
    }

    public function uploadReviewed(CustomerUpload $upload): void
    {
        $accepted = $upload->status === 'accepted';
        $this->guard(fn () => $this->toCustomer('portal.upload_reviewed', $upload->customer_id, fn (User $u) => [
            'name' => $u->name, 'document' => $upload->title, 'job_no' => $upload->job?->job_no ?? 'company documents (KYC)', 'decision' => $accepted ? 'accepted' : 'not accepted',
            'reason' => $accepted ? '' : 'Reason: ' . ($upload->rejection_reason ?: '-'),
            // A company document is followed on the profile; a shipment's on the shipment.
            'link' => $upload->job_id ? route('portal.job', $upload->job_id) : route('profile.edit') . '#company-documents',
        ], $upload));
    }

    // ------------------------------------------------------------------------------------------------ disputes

    public function disputeRaised(Invoice $invoice): void
    {
        $this->guard(fn () => $this->toStaff('portal.dispute_raised', $this->jobMailer->staffWith('invoices.edit'), [
            'customer' => $invoice->customer?->name ?? '-', 'number' => $invoice->invoice_no ?? '-', 'total' => '₹ ' . \App\Support\Format::money($invoice->grand_total_inr),
            'reason' => $invoice->dispute_reason ?? '-', 'link' => route('invoices.show', $invoice),
        ], $invoice));
    }

    public function disputeResolved(Invoice $invoice): void
    {
        $this->guard(fn () => $this->toCustomer('portal.dispute_resolved', $invoice->customer_id, fn (User $u) => [
            'name' => $u->name, 'number' => $invoice->invoice_no ?? '-', 'decision' => $invoice->dispute_status === 'accepted' ? 'accepted' : 'not accepted',
            'note' => $invoice->dispute_resolution ?? '', 'link' => route('portal.invoices'),
        ], $invoice));
    }

    // ------------------------------------------------------------------------------------------------ helpers

    /** The customer's portal logins. */
    public static function customerLogins(int $customerId): Collection
    {
        return User::query()->where('customer_id', $customerId)->where('is_active', true)->whereNotNull('email')
            ->whereHas('role', fn ($q) => $q->where('slug', Role::CUSTOMER))->get();
    }

    /** To each of the customer's logins, leaving out any that switched this kind of email off. */
    private function toCustomer(string $key, ?int $customerId, callable $values, $related, ?callable $attachment = null): void
    {
        if (! $customerId) {
            return;
        }

        // The portal bell gets every event, even while the email is switched off or the person has opted out of it.
        $this->guard(fn () => $this->notifyBell($key, $customerId, $values, $related));

        if (! $this->jobMailer->automatic($key)) {
            return;
        }

        $preference = self::preferenceFor($key);

        foreach (self::customerLogins($customerId) as $user) {
            if ($preference && in_array($preference, (array) $user->portal_mail_off, true)) {
                continue;
            }

            $this->mail->send($key, $user->email, $user->name, $values($user) + ['company' => $this->values->company()], $related, null, $attachment ? $attachment() : null);
        }
    }

    /** One bell notice per login of the customer: the email's subject line, opening what the email links to. */
    private function notifyBell(string $key, int $customerId, callable $values, $related = null): void
    {
        $reference = PushLines::referenceOf($related);
        $template = \App\Models\NotificationTemplate::where('key', $key)->first();

        foreach (self::customerLogins($customerId) as $user) {
            $filled = $values($user) + ['company' => $this->values->company()];
            $title = $template ? $template->render($filled)['subject'] : ucfirst(str_replace(['portal.', '_'], ['', ' '], $key));

            $notification = \App\Models\PortalNotification::create([
                'user_id' => $user->id, 'customer_id' => $customerId, 'template_key' => $key,
                'title' => mb_substr(strip_tags($title), 0, 255), 'url' => isset($filled['link']) ? mb_substr((string) $filled['link'], 0, 500) : null,
            ]);

            // The phone hears about it too (its own on/off is checked inside); a push problem never stops the other logins.
            $this->guard(fn () => AppPush::send($user, $key, $reference, $notification->url));
        }
    }

    private function toStaff(string $key, Collection $staff, array $values, $related): void
    {
        // The phone alert does not depend on the email's automatic switch.
        $reference = PushLines::referenceOf($related);
        foreach ($staff as $user) {
            $this->guard(fn () => AppPush::send($user, $key, $reference, isset($values['link']) ? (string) $values['link'] : null));
        }

        if (! $this->jobMailer->automatic($key)) {
            return;
        }

        if ($staff->isEmpty()) {
            $this->mail->skip($key, 'Nobody with the right to act on this has an email address.', null, $related);

            return;
        }

        foreach ($staff as $user) {
            $this->mail->send($key, $user->email, $user->name, $values + ['company' => $this->values->company()], $related);
        }
    }

    private function toAddress(string $key, string $email, ?string $name, array $values, $related): void
    {
        if ($this->jobMailer->automatic($key)) {
            $this->mail->send($key, $email, $name, $values + ['company' => $this->values->company()], $related);
        }
    }

    /** For emails caused by someone not signed in (a sign-up, an email confirmation): they still go. */
    private function outside(callable $work): void
    {
        $this->guard(fn () => JobMailer::onBehalfOfSomeoneOutside($work));
    }

    private function guard(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
