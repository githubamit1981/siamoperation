<?php

namespace Tests\Feature;

use App\Jobs\DeliverTemplatedMail;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobVehicle;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Quotation;
use App\Models\User;
use App\Services\Billing\BillingGate;
use App\Services\Billing\InvoiceBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Editable, logged email (quotation, invoice, daily status report) and the forgotten-password flow. */
class MailAndResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function sentMessages(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->all();
    }

    private function saleQuotation(): Quotation
    {
        return Quotation::where('direction', 'sale')->firstOrFail();
    }

    // ---- quotation ---------------------------------------------------------------------

    public function test_emailing_a_quotation_sends_the_pdf_logs_it_and_marks_the_quotation_sent(): void
    {
        $quotation = $this->saleQuotation();
        $quotation->update(['status' => 'draft', 'sent_at' => null, 'viewed_at' => null]);

        $this->actingAs($this->admin())->post("/quotations/{$quotation->id}/email", ['to' => 'buyer@example.com', 'note' => 'Rates hold for a week'])
            ->assertRedirect()->assertSessionHas('success');

        $log = NotificationLog::where('template_key', 'quotation.sent')->firstOrFail();
        $this->assertSame('sent', $log->status);
        $this->assertSame('buyer@example.com', $log->to_email);
        $this->assertStringContainsString($quotation->quotation_no, $log->subject);
        $this->assertStringContainsString('Rates hold for a week', $log->body);
        $this->assertStringContainsString('/q/', $log->body);                       // the tracking link
        $this->assertSame('sent', $quotation->fresh()->status);
        $this->assertNotNull($quotation->fresh()->sent_at);

        $messages = $this->sentMessages();
        $this->assertCount(1, $messages);
        $parts = collect($messages[0]->getOriginalMessage()->getAttachments());
        $this->assertCount(1, $parts->filter(fn ($p) => $p->getPreparedHeaders()->getHeaderBody('Content-Disposition') === 'attachment'), 'the quotation PDF');
        $this->assertCount(1, $parts->filter(fn ($p) => $p->getPreparedHeaders()->getHeaderBody('Content-Disposition') === 'inline'), 'and the company logo shown inside the message');
    }

    public function test_the_quotation_link_records_when_it_is_opened_and_only_works_signed(): void
    {
        $quotation = $this->saleQuotation();
        $quotation->update(['viewed_at' => null]);

        $this->get("/q/{$quotation->id}")->assertForbidden();
        $this->assertNull($quotation->fresh()->viewed_at);

        $this->get(URL::temporarySignedRoute('quotations.public', now()->addDay(), $quotation))->assertOk()->assertSee($quotation->quotation_no);
        $this->assertNotNull($quotation->fresh()->viewed_at);

        // Tampered or expired links are refused.
        $this->get(URL::temporarySignedRoute('quotations.public', now()->subMinute(), $quotation))->assertForbidden();
    }

    public function test_only_customer_quotations_that_are_still_live_can_be_emailed(): void
    {
        $admin = $this->admin();
        $quotation = $this->saleQuotation();
        $quotation->update(['status' => 'converted']);

        $this->actingAs($admin)->post("/quotations/{$quotation->id}/email", ['to' => 'a@example.com'])->assertSessionHas('error');
        $this->assertSame(0, NotificationLog::count());

        $purchase = Quotation::where('direction', 'purchase')->first();
        if ($purchase) {
            $this->actingAs($admin)->post("/quotations/{$purchase->id}/email", ['to' => 'a@example.com'])->assertSessionHas('error');
        }

        $this->actingAs($admin)->post("/quotations/{$quotation->id}/email", ['to' => 'not-an-email'])->assertSessionHasErrors('to');
    }

    // ---- invoice -----------------------------------------------------------------------

    private function issuedInvoice(): Invoice
    {
        $job = \App\Models\CostSheet::firstOrFail()->job;

        foreach (app(BillingGate::class)->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create(['document_type_id' => $type->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
        }

        $builder = app(InvoiceBuilder::class);

        return $builder->issue($builder->draftFromJob($job->fresh(), $this->admin()->id), $this->admin()->id)->fresh();
    }

    public function test_an_issued_invoice_is_emailed_with_its_pdf_and_stamped(): void
    {
        $invoice = $this->issuedInvoice();

        $this->actingAs($this->admin())->post("/invoices/{$invoice->id}/email", ['to' => 'accounts@example.com'])->assertSessionHas('success');

        $this->assertNotNull($invoice->fresh()->emailed_at);
        $this->assertSame('sent', NotificationLog::where('template_key', 'invoice.sent')->firstOrFail()->status);
        $this->assertStringContainsString($invoice->invoice_no, $this->sentMessages()[0]->getOriginalMessage()->getSubject());
    }

    /** A draft goes to the customer for checking: its own wording, the PDF marked DRAFT, and it stays an unissued draft. */
    public function test_a_draft_invoice_is_emailed_for_checking_and_stays_a_draft(): void
    {
        $job = \App\Models\CostSheet::firstOrFail()->job;
        foreach (app(BillingGate::class)->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create(['document_type_id' => $type->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
        }
        $draft = app(InvoiceBuilder::class)->draftFromJob($job->fresh(), $this->admin()->id)->fresh();

        $this->actingAs($this->admin())->get("/invoices/{$draft->id}")->assertOk()->assertSee('Email draft');

        $this->actingAs($this->admin())->post("/invoices/{$draft->id}/email", ['to' => 'accounts@example.com'])->assertSessionHas('success');

        $log = NotificationLog::where('template_key', 'invoice.draft')->firstOrFail();
        $this->assertSame('sent', $log->status);
        $this->assertStringStartsWith('Draft invoice', $log->attachment_name);
        $this->assertStringContainsString('Draft invoice', $this->sentMessages()[0]->getOriginalMessage()->getSubject());

        $draft->refresh();
        $this->assertFalse($draft->isIssued());
        $this->assertNull($draft->emailed_at);
    }

    // ---- delivery log and templates ------------------------------------------------------

    public function test_a_failed_delivery_is_logged_and_can_be_retried(): void
    {
        $admin = $this->admin();
        $log = NotificationLog::create(['template_key' => 'invoice.sent', 'to_email' => 'x@example.com', 'subject' => 'Test', 'body' => 'Hello', 'status' => 'queued']);

        (new DeliverTemplatedMail($log->id))->failed(new \RuntimeException('SMTP server unreachable'));
        $this->assertSame('failed', $log->fresh()->status);
        $this->assertStringContainsString('unreachable', $log->fresh()->error);

        $this->actingAs($admin)->get('/notifications')->assertOk()->assertSee('unreachable')->assertSee('Retry');
        $this->actingAs($admin)->post("/notifications/{$log->id}/retry")->assertSessionHas('success');

        $this->assertSame('sent', $log->fresh()->status);
        $this->assertNull($log->fresh()->error);
    }

    public function test_only_a_failed_email_can_be_retried(): void
    {
        $log = NotificationLog::create(['to_email' => 'x@example.com', 'subject' => 'Test', 'body' => 'Hello', 'status' => 'sent']);

        $this->actingAs($this->admin())->post("/notifications/{$log->id}/retry")->assertSessionHas('error');
    }

    public function test_a_switched_off_template_stops_the_email(): void
    {
        NotificationTemplate::where('key', 'invoice.sent')->update(['is_active' => false]);
        $invoice = $this->issuedInvoice();

        $this->actingAs($this->admin())->post("/invoices/{$invoice->id}/email", ['to' => 'accounts@example.com'])->assertSessionHas('error');
        $this->assertSame(0, NotificationLog::count());
    }

    public function test_template_wording_is_edited_in_masters_and_a_placeholder_that_does_not_exist_is_refused(): void
    {
        $template = NotificationTemplate::where('key', 'invoice.sent')->firstOrFail();

        // A typo would reach the customer as literal text, so it is refused and the old wording stays.
        $this->actingAs($this->admin())->put("/masters/notification-templates/{$template->id}", [
            'subject' => 'Bill {number} - {oops}', 'body' => 'Hi {customer}, total {total}.', 'is_active' => 1,
        ])->assertSessionHasErrors('subject');
        $this->assertSame('Invoice {number} from {company}', $template->fresh()->subject);

        $this->actingAs($this->admin())->put("/masters/notification-templates/{$template->id}", [
            'subject' => 'Bill {number} for {customer}', 'body' => 'Hi {customer}, total {total}.', 'is_active' => 1,
        ])->assertRedirect();

        $rendered = $template->fresh()->render(['number' => 'X/1', 'customer' => 'ACME', 'total' => '100']);
        $this->assertSame('Bill X/1 for ACME', $rendered['subject']);
        $this->assertSame('Hi ACME, total 100.', $rendered['body']);

        $this->actingAs($this->admin())->get('/masters/notification-templates/create')->assertRedirect('/masters/notification-templates')->assertSessionHas('warning');
    }

    // ---- daily status report -------------------------------------------------------------

    public function test_the_dsr_goes_to_subscribed_customers_with_vehicles_in_progress(): void
    {
        $vehicle = JobVehicle::firstOrFail();
        $vehicle->update(['status' => 'in_transit']);
        $customer = Customer::findOrFail($vehicle->job->customer_id);
        $customer->update(['dsr_daily' => true, 'dsr_email' => 'ops@customer.example']);

        $this->artisan('siam:send-dsr', ['--customer' => $customer->id])->assertSuccessful();

        $log = NotificationLog::where('template_key', 'dsr.daily')->firstOrFail();
        $this->assertSame('ops@customer.example', $log->to_email);
        $this->assertStringContainsString($vehicle->job->job_no, $log->body);
        $this->assertStringContainsString($vehicle->displayVehicleNo(), $log->body);
    }

    public function test_the_dsr_skips_customers_who_did_not_subscribe_or_have_nothing_moving(): void
    {
        $customer = Customer::firstOrFail();
        $customer->update(['dsr_daily' => false, 'dsr_email' => 'ops@customer.example']);
        $this->artisan('siam:send-dsr')->assertSuccessful();
        $this->assertSame(0, NotificationLog::count());

        $customer->update(['dsr_daily' => true]);
        JobVehicle::query()->update(['status' => 'delivered']);
        $this->artisan('siam:send-dsr')->assertSuccessful();
        $this->assertSame(0, NotificationLog::count());
    }

    public function test_the_dsr_escapes_user_entered_text_and_honours_dry_run(): void
    {
        $vehicle = JobVehicle::firstOrFail();
        $vehicle->update(['status' => 'in_transit', 'lr_no' => '<script>alert(1)</script>']);
        Customer::findOrFail($vehicle->job->customer_id)->update(['dsr_daily' => true, 'dsr_email' => 'ops@customer.example']);

        $this->artisan('siam:send-dsr', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, NotificationLog::count());

        $this->artisan('siam:send-dsr')->assertSuccessful();
        $body = NotificationLog::firstOrFail()->body;
        $this->assertStringNotContainsString('<script>', $body);
        $this->assertStringContainsString('&lt;script&gt;', $body);
    }

    public function test_a_customer_must_give_an_address_to_subscribe(): void
    {
        $customer = Customer::firstOrFail();

        $this->actingAs($this->admin())->put("/masters/customers/{$customer->id}", [
            'name' => $customer->name, 'code' => $customer->code, 'sanction_status' => 'clear', 'dsr_daily' => 1,
        ])->assertSessionHasErrors('dsr_email');
    }

    // ---- forgotten password ----------------------------------------------------------------

    public function test_the_reset_link_is_emailed_and_the_answer_does_not_reveal_whether_the_address_exists(): void
    {
        $known = $this->post('/forgot-password', ['email' => 'admin@example.com']);
        $unknown = $this->post('/forgot-password', ['email' => 'nobody@nowhere.example']);

        $known->assertSessionHas('info');
        $this->assertSame(session('info'), $unknown->getSession()->get('info'));

        $this->assertSame(1, NotificationLog::where('template_key', 'password.reset')->count());
        $log = NotificationLog::where('template_key', 'password.reset')->firstOrFail();
        $this->assertSame('admin@example.com', $log->to_email);
        $this->assertStringContainsString('/reset-password/', $log->body);
    }

    public function test_a_valid_link_resets_the_password_and_clears_a_lockout(): void
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['locked_until' => now()->addMinutes(10), 'failed_login_attempts' => 4, 'must_change_password' => true])->save();
        $token = Password::createToken($user);

        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'A-Fresh#Pass99', 'password_confirmation' => 'A-Fresh#Pass99'])
            ->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue(Hash::check('A-Fresh#Pass99', $user->password));
        $this->assertNull($user->locked_until);
        $this->assertFalse($user->must_change_password);
        $this->assertDatabaseHas('activity_logs', ['event' => 'password_reset', 'auditable_id' => $user->id]);

        // The link is single use.
        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'Another#Pass99', 'password_confirmation' => 'Another#Pass99'])
            ->assertSessionHasErrors('email');
    }

    public function test_a_bad_token_or_weak_password_does_not_reset_anything(): void
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $old = $user->password;

        $this->post('/reset-password', ['token' => 'wrong', 'email' => $user->email, 'password' => 'A-Fresh#Pass99', 'password_confirmation' => 'A-Fresh#Pass99'])
            ->assertSessionHasErrors('email');

        $token = Password::createToken($user);
        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');

        $this->assertSame($old, $user->fresh()->password);
    }

    public function test_a_deactivated_account_gets_no_reset_link(): void
    {
        User::where('email', 'admin@example.com')->update(['is_active' => false]);

        $this->post('/forgot-password', ['email' => 'admin@example.com'])->assertSessionHas('info');

        $this->assertSame(0, NotificationLog::where('template_key', 'password.reset')->count());
    }

    public function test_the_login_page_links_to_the_reset_form(): void
    {
        $this->get('/login')->assertOk()->assertSee('Forgot password?');
        $this->get('/forgot-password')->assertOk()->assertSee('Email me a reset link');
        $this->get('/reset-password/abc?email=a@b.c')->assertOk()->assertSee('Choose a new password');
    }
}
