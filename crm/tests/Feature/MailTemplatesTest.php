<?php

namespace Tests\Feature;

use App\Models\ComplianceException;
use App\Models\Customer;
use App\Models\ExpenseEntry;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Quotation;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorBill;
use App\Services\Compliance\ComplianceSignOff;
use App\Services\Mail\JobMailer;
use App\Services\Mail\MailCatalog;
use App\Services\Mail\MailComposer;
use App\Services\Mail\MailHealth;
use App\Services\Mail\MailValues;
use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The catalog of emails, the events that send them, the by-hand sending screen, the morning runs and the health check. */
class MailTemplatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        // Automatic emails react to a person's action, so a person is signed in unless a test says otherwise.
        $this->actingAs($this->user('admin@example.com'));
    }

    private function user(string $email): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    /** Switches an email on for automatic sending, as Admin would. */
    private function auto(string ...$keys): void
    {
        NotificationTemplate::whereIn('key', $keys)->update(['is_active' => true, 'auto_send' => true]);
    }

    private function job(): Job
    {
        return Job::whereHas('vehicles')->with(['customer', 'vehicles'])->firstOrFail();
    }

    private function withEmail(Job $job, string $email = 'customer@example.org'): Job
    {
        $job->customer->forceFill(['email' => $email])->save();

        return $job->fresh(['customer', 'vehicles']);
    }

    private function logs(string $key)
    {
        return NotificationLog::where('template_key', $key)->get();
    }

    private function issuedInvoice(Job $job, array $extra = []): Invoice
    {
        return Invoice::create($extra + [
            'invoice_no' => 'T/' . random_int(1000, 9999), 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id,
            'type' => 'tax', 'invoice_date' => now()->subDays(20), 'due_date' => now()->addDays(2), 'grand_total' => 5000, 'grand_total_inr' => 5000,
            'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1, 'is_export' => false, 'is_lut' => false, 'is_zero_rated' => false,
        ]);
    }

    // ------------------------------------------------------------------------------------------------ the catalog

    public function test_every_default_uses_only_placeholders_it_declares_and_every_email_is_seeded(): void
    {
        foreach (MailCatalog::all() as $key => $def) {
            $used = array_merge(MailCatalog::tokensIn($def['subject']), MailCatalog::tokensIn($def['body']));

            $this->assertSame([], array_values(array_diff($used, $def['placeholders'])), "{$key} uses a placeholder it does not declare");
            $this->assertNotNull(NotificationTemplate::where('key', $key)->first(), "{$key} was not seeded");
        }

        $this->assertSame(count(MailCatalog::all()), NotificationTemplate::count());
    }

    public function test_emails_to_outside_parties_start_switched_off_and_internal_ones_on(): void
    {
        foreach (MailCatalog::all() as $key => $def) {
            $template = NotificationTemplate::where('key', $key)->first();

            // The only exceptions: the subscribed DSR, and the few account emails the customer portal cannot work without.
            if ($def['audience'] !== 'internal' && $key !== 'dsr.daily' && empty($def['essential'])) {
                $this->assertFalse($template->auto_send, "{$key} would email an outside party without anyone deciding to");
            }

            if (! empty($def['essential'])) {
                $this->assertTrue($template->auto_send, "{$key} is needed for customers to sign up and should start on");
                $this->assertContains($key, ['portal.verify_email', 'portal.approved', 'portal.rejected', 'portal.invitation', 'account.password_changed', 'account.new_sign_in'], 'only account emails may be essential');
            }

            if ($def['audience'] === 'internal' && $def['auto']) {
                $this->assertTrue($template->auto_send, "{$key} should be on for staff");
            }
        }
    }

    public function test_reseeding_keeps_wording_and_switches_that_someone_changed(): void
    {
        NotificationTemplate::where('key', 'job.confirmed')->update(['subject' => 'Our own subject {job_no}', 'auto_send' => true, 'is_active' => false]);

        $this->seed(NotificationTemplateSeeder::class);

        $template = NotificationTemplate::where('key', 'job.confirmed')->first();
        $this->assertSame('Our own subject {job_no}', $template->subject);
        $this->assertTrue($template->auto_send);
        $this->assertFalse($template->is_active);
    }

    public function test_a_placeholder_that_does_not_exist_is_refused_when_wording_is_saved(): void
    {
        $template = NotificationTemplate::where('key', 'invoice.overdue')->firstOrFail();

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $template->update(['body' => 'Dear {customer}, you owe {amout}.']);
    }

    public function test_every_manual_email_renders_with_no_placeholder_left_over(): void
    {
        $job = $this->withEmail($this->job());
        $composer = app(MailComposer::class);
        $vehicle = $job->vehicles->first();
        $invoice = $this->issuedInvoice($job);
        $credit = $this->issuedInvoice($job, ['type' => 'credit_note', 'against_invoice_id' => $invoice->id, 'invoice_no' => 'CN/1']);
        $receipt = \App\Models\Receipt::create(['receipt_no' => 'RC/1', 'customer_id' => $job->customer_id, 'receipt_date' => now(), 'amount' => 100, 'exchange_rate' => 1]);
        $sale = Quotation::create(['quotation_no' => 'Q/1', 'quotation_date' => now(), 'direction' => 'sale', 'customer_id' => $job->customer_id, 'operation_type' => 'road', 'shipment_type' => 'export', 'status' => 'sent', 'grand_total' => 100]);
        $purchase = Quotation::create(['quotation_no' => 'Q/2', 'quotation_date' => now(), 'direction' => 'purchase', 'vendor_id' => Vendor::firstOrFail()->id, 'operation_type' => 'road', 'shipment_type' => 'export', 'status' => 'draft', 'grand_total' => 100]);
        $payment = \App\Models\VendorPayment::create(['payment_no' => 'VP/1', 'vendor_id' => Vendor::firstOrFail()->id, 'payment_date' => now(), 'amount' => 100]);

        $records = ['job' => $job, 'vehicle' => $vehicle, 'invoice' => $invoice, 'receipt' => $receipt, 'vendor_payment' => $payment, 'customer' => $job->customer];
        $seen = [];

        // A job offers only the emails that fit its stage, so it is walked through every status.
        $jobKeys = collect(array_keys(Job::STATUSES))->flatMap(function ($status) use ($job, $composer) {
            $job->status = $status;

            return array_keys($composer->options('job', $job));
        })->unique();
        $job->status = $job->getOriginal('status');

        foreach ($records as $context => $model) {
            foreach ($context === 'job' ? $jobKeys : array_keys($composer->options($context, $model)) as $key) {
                $draft = $composer->draft($key, $model, 'A note');
                $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', $draft['subject'] . $draft['body'], "{$key} left a placeholder unfilled");
                $seen[] = $key;
            }
        }

        $debit = $this->issuedInvoice($job, ['type' => 'debit_note', 'against_invoice_id' => $invoice->id, 'invoice_no' => 'DN/1']);

        foreach ([['quotation', $sale], ['quotation', $purchase], ['invoice', $credit], ['invoice', $debit]] as [$context, $model]) {
            foreach (array_keys($composer->options($context, $model)) as $key) {
                $draft = $composer->draft($key, $model);
                $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', $draft['subject'] . $draft['body'], "{$key} left a placeholder unfilled");
                $seen[] = $key;
            }
        }

        // The draft invoice email has its own button on a draft (with the DRAFT-marked PDF), so it is rendered here directly.
        $draftMail = $composer->draft('invoice.draft', $invoice, 'A note');
        $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', $draftMail['subject'] . $draftMail['body'], 'invoice.draft left a placeholder unfilled');

        // The three with their own forms (with the PDF and the draft-to-sent step) are not in these menus.
        $expected = array_diff(array_keys(array_filter(MailCatalog::all(), fn ($d) => $d['manual'])), ['quotation.sent', 'invoice.sent', 'invoice.draft']);
        $this->assertSame([], array_values(array_diff($expected, $seen)), 'a manual email was never rendered by this test');
    }

    public function test_the_values_for_each_automatic_email_cover_every_placeholder_it_declares(): void
    {
        $job = $this->job();
        $values = app(MailValues::class);
        $admin = $this->user('admin@example.com');
        $expense = ExpenseEntry::create(['job_id' => $job->id, 'narration_text' => 'Toll', 'quantity' => 1, 'rate' => 10, 'basic_amount' => 10, 'total_amount' => 10, 'total_amount_inr' => 10, 'exchange_rate' => 1, 'status' => 'submitted', 'created_by' => $admin->id]);
        $bill = VendorBill::create(['vendor_id' => Vendor::firstOrFail()->id, 'job_id' => $job->id, 'bill_no' => 'B/1', 'bill_date' => now(), 'due_date' => now(), 'basic_amount' => 1, 'total_amount' => 1, 'payable_amount' => 1, 'paid_amount' => 0, 'status' => 'submitted', 'exchange_rate' => 1, 'cgst_amount' => 0, 'sgst_amount' => 0, 'igst_amount' => 0, 'tds_amount' => 0, 'debit_note_amount' => 0]);

        $cases = [
            'expense.submitted' => $values->forExpense($expense, $admin),
            'expense.decided' => $values->forExpense($expense, $admin, 'approved', 'ok'),
            'vendor_bill.submitted' => $values->forVendorBill($bill, $admin),
            'user.welcome' => $values->forUser($admin),
            'digest.attention' => $values->forDigest($admin, [['label' => 'x', 'count' => 2, 'href' => 'http://x']]),
            'job.ready_to_bill' => $values->forJob($job),
            'job.confirmed' => $values->forJob($job),
            'job.cancelled' => $values->forJob($job),
        ];

        foreach ($cases as $key => $provided) {
            $missing = array_diff(MailCatalog::get($key)['placeholders'], array_keys($provided));
            $this->assertSame([], array_values($missing), "{$key} never receives: " . implode(', ', $missing));
        }
    }

    public function test_the_mail_hooks_never_stop_the_audit_trail_from_recording_a_change(): void
    {
        // A listener that returns false stops every listener after it; the hooks that watch these models must not.
        $job = $this->job();
        $expense = ExpenseEntry::create(['job_id' => $job->id, 'narration_text' => 'Toll', 'quantity' => 1, 'rate' => 10, 'basic_amount' => 10, 'total_amount' => 10, 'total_amount_inr' => 10, 'exchange_rate' => 1, 'status' => 'draft']);
        $quotation = Quotation::create(['quotation_no' => 'Q/AUD', 'quotation_date' => now(), 'direction' => 'sale', 'customer_id' => $job->customer_id, 'operation_type' => 'road', 'shipment_type' => 'export', 'status' => 'draft', 'grand_total' => 1]);
        \App\Models\ActivityLog::query()->delete();

        $job->update(['remarks' => 'Nothing to email about']);
        $expense->update(['narration_text' => 'Toll, revised']);
        $quotation->update(['remarks' => 'Note on the quotation']);

        foreach ([Job::class, ExpenseEntry::class, Quotation::class] as $class) {
            $this->assertTrue(\App\Models\ActivityLog::where('auditable_type', $class)->where('event', 'updated')->exists(), "{$class} changes were not audited");
        }
    }

    public function test_a_note_cannot_smuggle_markup_into_the_email(): void
    {
        $job = $this->job();

        $note = app(MailValues::class)->forJob($job, '<table onload="x"><tr><td>boo</td></tr></table>')['note'];

        $this->assertStringNotContainsString('<', $note);
    }

    // ------------------------------------------------------------------------------------------------ events

    public function test_confirming_a_job_emails_the_customer_only_when_the_email_is_switched_on(): void
    {
        $job = $this->withEmail($this->job());
        Job::whereKey($job->id)->update(['status' => 'draft']);

        $job->fresh()->update(['status' => 'confirmed']);
        $this->assertCount(0, $this->logs('job.confirmed'), 'emails to customers start off');

        $this->auto('job.confirmed');
        Job::whereKey($job->id)->update(['status' => 'draft']);
        $job->fresh()->update(['status' => 'confirmed']);

        $log = $this->logs('job.confirmed')->first();
        $this->assertNotNull($log);
        $this->assertSame('customer@example.org', $log->to_email);
        $this->assertStringContainsString($job->job_no, $log->subject);
        $this->assertSame('sent', $log->status);
    }

    public function test_the_master_switch_and_silent_mode_stop_every_automatic_email(): void
    {
        $job = $this->withEmail($this->job());
        $this->auto('job.confirmed');

        Setting::put('mail.automatic', false, 'mail');
        Job::whereKey($job->id)->update(['status' => 'draft']);
        $job->fresh()->update(['status' => 'confirmed']);
        $this->assertCount(0, $this->logs('job.confirmed'));

        Setting::put('mail.automatic', true, 'mail');
        Job::whereKey($job->id)->update(['status' => 'draft']);
        JobMailer::silently(fn () => $job->fresh()->update(['status' => 'confirmed']));
        $this->assertCount(0, $this->logs('job.confirmed'));
    }

    public function test_a_customer_with_no_address_is_recorded_as_skipped_rather_than_ignored(): void
    {
        $job = $this->job();
        $job->customer->forceFill(['email' => null, 'dsr_email' => null])->save();
        $this->auto('shipment.delivered');
        Job::whereKey($job->id)->update(['status' => 'in_transit']);

        $job->fresh()->update(['status' => 'delivered']);

        $log = $this->logs('shipment.delivered')->first();
        $this->assertSame('skipped', $log->status);
        $this->assertStringContainsString('No usable email address', $log->error);
    }

    public function test_a_job_reaching_billing_pending_emails_finance_but_not_the_person_who_did_it(): void
    {
        $job = $this->job();
        $finance = $this->user('finance@example.com');
        $admin = $this->user('admin@example.com');
        Job::whereKey($job->id)->update(['status' => 'delivered']);

        $this->actingAs($finance);
        $job->fresh()->update(['status' => 'billing_pending']);

        $to = $this->logs('job.ready_to_bill')->pluck('to_email')->all();
        $this->assertContains($admin->email, $to);
        $this->assertNotContains($finance->email, $to);
    }

    public function test_a_completed_release_milestone_tells_the_customer_but_other_milestones_do_not(): void
    {
        $job = $this->withEmail($this->job());
        $this->auto('shipment.update');
        $vehicle = $job->vehicles->first();
        $make = fn (string $code) => JobMilestone::create(['job_id' => $job->id, 'job_vehicle_id' => $vehicle->id, 'code' => $code, 'name' => ucfirst($code), 'sequence' => 90, 'is_completed' => true, 'actual_date' => now()]);

        $make('loading');
        $this->assertCount(0, $this->logs('shipment.update'));

        $make('release');
        $log = $this->logs('shipment.update')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString($vehicle->displayVehicleNo(), $log->subject);
    }

    public function test_a_submitted_expense_goes_to_approvers_and_the_decision_goes_back_to_the_person_who_entered_it(): void
    {
        $job = $this->job();
        $ops = $this->user('road.admin@example.com');
        $finance = $this->user('finance@example.com');

        $this->actingAs($ops);
        $expense = ExpenseEntry::create(['job_id' => $job->id, 'narration_text' => 'Loading labour', 'quantity' => 1, 'rate' => 500, 'basic_amount' => 500, 'total_amount' => 500, 'total_amount_inr' => 500, 'exchange_rate' => 1, 'status' => 'submitted', 'created_by' => $ops->id]);

        $to = $this->logs('expense.submitted')->pluck('to_email')->all();
        $this->assertContains($finance->email, $to);
        $this->assertNotContains($ops->email, $to, 'the person who submitted it needs no email');

        $this->actingAs($finance);
        $expense->update(['status' => 'rejected', 'rejection_reason' => 'Bill missing']);
        $decision = $this->logs('expense.decided')->first();
        $this->assertSame($ops->email, $decision->to_email);
        $this->assertStringContainsString('Bill missing', $decision->body);
    }

    public function test_signing_off_compliance_tells_the_person_who_created_the_job(): void
    {
        $job = $this->job();
        $admin = $this->user('admin@example.com');
        $finance = $this->user('finance@example.com');
        $job->forceFill(['created_by' => $admin->id])->save();

        app(ComplianceSignOff::class)->signOff($job->fresh(), $finance, 'All clear');

        $log = $this->logs('compliance.signed_off')->first();
        $this->assertSame($admin->email, $log->to_email);
        $this->assertStringContainsString('All clear', $log->body);
    }

    public function test_a_new_compliance_finding_alerts_those_who_can_clear_it(): void
    {
        $job = $this->job();

        ComplianceException::create(['job_id' => $job->id, 'rule_code' => 'ITC-HS', 'subject_type' => 'cargo', 'subject_id' => 1, 'severity' => 'block', 'message' => 'Cargo needs a licence', 'was_overridden' => false]);

        $this->assertGreaterThan(0, $this->logs('compliance.hold')->count());
        $this->assertStringContainsString('Cargo needs a licence', $this->logs('compliance.hold')->first()->body);
    }

    public function test_a_customer_decision_on_a_quotation_reaches_its_creator_and_thanks_the_customer(): void
    {
        $job = $this->withEmail($this->job());
        $admin = $this->user('admin@example.com');
        $finance = $this->user('finance@example.com');
        $this->auto('quotation.accepted');
        $quotation = Quotation::create(['quotation_no' => 'Q/9', 'quotation_date' => now(), 'direction' => 'sale', 'customer_id' => $job->customer_id, 'operation_type' => 'road', 'shipment_type' => 'export', 'status' => 'sent', 'grand_total' => 900, 'created_by' => $admin->id]);

        $this->actingAs($finance);
        $quotation->update(['status' => 'approved']);

        $this->assertSame($admin->email, $this->logs('quotation.decided')->first()->to_email);
        $this->assertSame('customer@example.org', $this->logs('quotation.accepted')->first()->to_email);
    }

    public function test_recording_a_receipt_thanks_the_customer_and_names_the_invoice_it_settled(): void
    {
        $job = $this->withEmail($this->job());
        $this->auto('receipt.acknowledgement');
        $invoice = $this->issuedInvoice($job, ['invoice_no' => 'T/RECEIPT']);

        $this->actingAs($this->user('admin@example.com'))->post('/receipts', [
            'customer_id' => $job->customer_id, 'receipt_date' => now()->toDateString(), 'amount' => 5000, 'exchange_rate' => 1, 'mode' => 'NEFT', 'reference_no' => 'UTR1',
            'allocations' => [$invoice->id => 5000],
        ])->assertRedirect();

        $log = $this->logs('receipt.acknowledgement')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('T/RECEIPT', $log->body);
        $this->assertStringContainsString('UTR1', $log->body);
    }

    public function test_paying_a_vendor_sends_a_payment_advice_listing_the_bill(): void
    {
        $job = $this->job();
        $vendor = Vendor::firstOrFail();
        $vendor->forceFill(['email' => 'accounts@transporter.example'])->save();
        $this->auto('vendor.payment_advice');
        $bill = VendorBill::create(['vendor_id' => $vendor->id, 'job_id' => $job->id, 'bill_no' => 'TB/77', 'bill_date' => now()->subDays(5), 'due_date' => now(), 'basic_amount' => 1000, 'total_amount' => 1000, 'payable_amount' => 1000, 'paid_amount' => 0, 'status' => 'approved', 'exchange_rate' => 1, 'cgst_amount' => 0, 'sgst_amount' => 0, 'igst_amount' => 0, 'tds_amount' => 0, 'debit_note_amount' => 0]);

        $this->actingAs($this->user('admin@example.com'))->post('/vendor-bills/pay', [
            'vendor_id' => $vendor->id, 'payment_date' => now()->toDateString(), 'amount' => 1000, 'mode' => 'NEFT', 'allocations' => [$bill->id => 1000],
        ])->assertRedirect();

        $log = $this->logs('vendor.payment_advice')->first();
        $this->assertSame('accounts@transporter.example', $log->to_email);
        $this->assertStringContainsString('TB/77', $log->body);
    }

    // ------------------------------------------------------------------------------------------------ by hand

    public function test_a_person_can_preview_and_send_an_email_from_a_job(): void
    {
        $job = $this->withEmail($this->job(), 'buyer@example.org');
        $admin = $this->user('admin@example.com');
        $query = ['context' => 'job', 'id' => $job->id, 'key' => 'documents.request', 'note' => 'Please hurry'];

        $preview = $this->actingAs($admin)->getJson('/emails/draft?' . http_build_query($query))->assertOk()->json();
        $this->assertSame('buyer@example.org', $preview['to']);
        $this->assertStringContainsString($job->job_no, $preview['subject']);
        $this->assertStringContainsString('Please hurry', $preview['preview']);

        $this->actingAs($admin)->post('/emails/send', $query + ['to' => 'buyer@example.org'])->assertRedirect()->assertSessionHas('success');

        $log = $this->logs('documents.request')->first();
        $this->assertSame('buyer@example.org', $log->to_email);
        $this->assertSame($admin->id, $log->sent_by);
    }

    public function test_sending_by_hand_needs_the_right_and_sight_of_the_job(): void
    {
        $job = $this->job();
        $query = ['context' => 'job', 'id' => $job->id, 'key' => 'job.confirmed', 'to' => 'x@example.org'];
        $ops = $this->user('road.admin@example.com');

        // Road operation may not see a sea job.
        $sea = Job::where('operation_type', '!=', 'road')->first();
        if ($sea) {
            $this->actingAs($ops)->post('/emails/send', ['id' => $sea->id, 'key' => 'job.confirmed', 'context' => 'job', 'to' => 'x@example.org'])->assertForbidden();
        }

        $this->actingAs($ops)->post('/emails/send', ['context' => 'job', 'id' => $job->id, 'key' => 'no.such.email', 'to' => 'x@example.org'])->assertStatus(422);
        $this->actingAs($ops)->post('/emails/send', ['context' => 'nonsense', 'id' => 1, 'key' => 'job.confirmed', 'to' => 'x@example.org'])->assertNotFound();
        $this->assertNotSame([], $query);
    }

    public function test_an_invoice_offers_reminders_only_while_unpaid_and_a_credit_note_offers_its_own_email(): void
    {
        $job = $this->job();
        $composer = app(MailComposer::class);
        $invoice = $this->issuedInvoice($job);

        $this->assertSame(['invoice.reminder', 'invoice.overdue'], array_keys($composer->options('invoice', $invoice)));

        $invoice->update(['paid_amount' => 5000, 'status' => 'paid']);
        $this->assertSame([], $composer->options('invoice', $invoice->fresh()));

        $credit = $this->issuedInvoice($job, ['type' => 'credit_note', 'invoice_no' => 'CN/5']);
        $this->assertSame(['credit_note.sent'], array_keys($composer->options('invoice', $credit)));
    }

    // ------------------------------------------------------------------------------------------------ scheduled

    public function test_the_morning_reminder_run_sends_each_reminder_once_and_repeats_overdue_notices_on_the_interval(): void
    {
        $job = $this->withEmail($this->job());
        $this->auto('invoice.reminder', 'invoice.overdue');
        $soon = $this->issuedInvoice($job, ['invoice_no' => 'T/SOON', 'due_date' => now()->addDays(2)]);
        $late = $this->issuedInvoice($job, ['invoice_no' => 'T/LATE', 'due_date' => now()->subDays(10)]);

        $this->artisan('siam:send-reminders')->assertSuccessful();
        $this->artisan('siam:send-reminders')->assertSuccessful();

        $this->assertCount(1, $this->logs('invoice.reminder'), 'one reminder however often the run happens');
        $this->assertStringContainsString('T/SOON', $this->logs('invoice.reminder')->first()->subject);
        $this->assertCount(1, $this->logs('invoice.overdue'));
        $this->assertNotNull($this->logs('invoice.overdue')->first()->attachment_name === null ? null : true, 'the invoice PDF goes with it');

        NotificationLog::where('template_key', 'invoice.overdue')->update(['created_at' => now()->subDays(8)]);
        $this->artisan('siam:send-reminders')->assertSuccessful();
        $this->assertCount(2, $this->logs('invoice.overdue'), 'chased again after the interval');

        $this->assertNotNull($soon);
        $this->assertNotNull($late);
    }

    public function test_reminders_send_nothing_when_the_email_is_off_or_on_a_dry_run(): void
    {
        $job = $this->withEmail($this->job());
        $this->issuedInvoice($job, ['due_date' => now()->addDay()]);

        $this->artisan('siam:send-reminders')->assertSuccessful();
        $this->assertSame(0, NotificationLog::count() - NotificationLog::whereNotIn('template_key', ['invoice.reminder', 'invoice.overdue', 'quotation.reminder'])->count());

        $this->auto('invoice.reminder');
        $this->artisan('siam:send-reminders', ['--dry-run' => true])->assertSuccessful();
        $this->assertCount(0, $this->logs('invoice.reminder'));
    }

    public function test_the_morning_digest_goes_only_to_staff_with_something_waiting(): void
    {
        $admin = $this->user('admin@example.com');
        \App\Models\Vehicle::where('is_active', true)->firstOrFail()->forceFill(['insurance_expiry' => now()->subDays(3)])->save();
        Cache::flush();

        $this->artisan('siam:send-digest')->assertSuccessful();

        $to = $this->logs('digest.attention')->pluck('to_email')->all();
        $this->assertContains($admin->email, $to);
        $this->assertStringContainsString('fleet', strtolower($this->logs('digest.attention')->firstWhere('to_email', $admin->email)->body));
    }

    // ------------------------------------------------------------------------------------------------ health

    public function test_the_health_check_fails_on_a_dead_mailer_and_a_stopped_scheduler_and_passes_them_when_fixed(): void
    {
        config(['mail.default' => 'array']);
        Cache::forget('scheduler.last_run');
        $checks = collect(app(MailHealth::class)->checks());

        $this->assertSame('fail', $checks->firstWhere('label', 'Mail is not connected')['level']);
        $this->assertSame('fail', $checks->firstWhere('label', 'The scheduler is not running')['level']);

        config(['mail.default' => 'smtp', 'mail.from.address' => 'crm@example.com']);
        Cache::put('scheduler.last_run', now()->toIso8601String());
        $checks = collect(app(MailHealth::class)->checks());

        $this->assertSame('ok', $checks->firstWhere('label', 'Mail is connected')['level']);
        $this->assertSame('ok', $checks->firstWhere('label', 'The scheduler is running')['level']);
    }

    public function test_the_health_check_notices_a_missing_template_and_a_customer_with_no_address(): void
    {
        NotificationTemplate::where('key', 'invoice.overdue')->delete();
        $job = $this->job();
        $job->customer->forceFill(['email' => null, 'dsr_email' => null])->save();
        Job::whereKey($job->id)->update(['status' => 'in_transit']);

        $checks = collect(app(MailHealth::class)->checks());

        $this->assertSame('fail', $checks->first(fn ($c) => str_contains($c['label'], 'template(s) missing'))['level']);
        $this->assertNotNull($checks->first(fn ($c) => str_contains($c['label'], 'customer(s) with open jobs have no email address')));
    }

    public function test_the_email_log_page_shows_health_and_the_coverage_of_every_email(): void
    {
        $this->actingAs($this->user('admin@example.com'))->get('/notifications')->assertOk()
            ->assertSee('Email health')->assertSee('Every email, and when it goes')->assertSee('Booking confirmed')->assertSee('Payment overdue');
    }

    public function test_the_job_page_offers_the_emails_that_apply_and_the_template_master_lists_who_each_is_for(): void
    {
        $job = $this->job();
        $admin = $this->user('admin@example.com');
        // Emails follow the job's stage; these three all apply while it is on the road.
        $job->forceFill(['status' => 'in_transit'])->save();

        $this->actingAs($admin)->get("/jobs/{$job->id}")->assertOk()->assertSee('Request for documents')->assertSee('Pre-arrival notice to consignee')->assertSee('Vehicle requirement to transporter');
        // Searched, since the list runs to more than one page: a customer email and a staff one, each labelled with who it is for.
        $this->actingAs($admin)->get('/masters/notification-templates?q=booking')->assertOk()->assertSee('Booking confirmed')->assertSee('Staff');
    }

    public function test_a_new_user_gets_a_welcome_email_that_never_carries_the_password(): void
    {
        $admin = $this->user('admin@example.com');
        $role = \App\Models\Role::where('slug', '!=', 'admin')->firstOrFail();

        $this->actingAs($admin)->post('/users', [
            'name' => 'New Person', 'email' => 'new.person@example.org', 'role_id' => $role->id, 'timezone' => 'Asia/Kolkata', 'is_active' => 1,
        ]);

        $log = $this->logs('user.welcome')->firstWhere('to_email', 'new.person@example.org');
        $this->assertNotNull($log);
        $this->assertStringNotContainsString('Temporary password:', $log->body);
        $this->assertStringContainsString('separately', $log->body);
    }
}
