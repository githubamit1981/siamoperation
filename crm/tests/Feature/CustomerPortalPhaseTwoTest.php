<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerPortalAccountsController;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerDocumentRequest;
use App\Models\CustomerUpload;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\LrRegister;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\PaymentAdvice;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The customer portal's second round: downloads in the audit log, quotations, documents asked of the customer, payment
 * advices, invitations, the customer emails with their on/off choices, the account manager, the ZIP and the LR register.
 */
class CustomerPortalPhaseTwoTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Portal#Pass2026';

    private Job $job;

    private Customer $customer;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');

        $this->job = Job::whereHas('vehicles')->with('customer')->firstOrFail();
        $this->customer = $this->job->customer;
        $this->client = $this->login($this->customer, 'client@customer.test');
    }

    private function login(Customer $customer, string $email): User
    {
        return User::create([
            'name' => 'Client ' . $customer->name, 'email' => $email, 'password' => self::PASSWORD,
            'role_id' => Role::where('slug', Role::CUSTOMER)->value('id'), 'customer_id' => $customer->id,
            'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false,
        ]);
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function otherCustomer(): Customer
    {
        return Customer::whereKeyNot($this->customer->id)->whereHas('jobs')->firstOrFail();
    }

    private function invoice(array $extra = []): Invoice
    {
        return Invoice::create($extra + [
            'invoice_no' => 'SLTR2627/' . random_int(500, 999), 'billing_entity_id' => $this->job->billing_entity_id, 'job_id' => $this->job->id,
            'customer_id' => $this->customer->id, 'type' => 'tax', 'invoice_date' => now()->subDays(5), 'due_date' => now()->addDays(25),
            'grand_total' => 11800, 'grand_total_inr' => 11800, 'basic_total' => 10000, 'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1,
        ]);
    }

    private function sentQuotation(?Customer $customer = null, array $extra = []): Quotation
    {
        $quotation = Quotation::where('direction', 'sale')->firstOrFail()->replicate();
        $quotation->forceFill($extra + [
            'quotation_no' => 'SLQ/' . random_int(1000, 9999), 'customer_id' => ($customer ?? $this->customer)->id, 'status' => 'sent',
            'valid_until' => now()->addDays(10)->toDateString(), 'sent_at' => now(), 'decided_at' => null, 'rejection_reason' => null,
        ])->save();

        return $quotation;
    }

    private function auto(string ...$keys): void
    {
        NotificationTemplate::whereIn('key', $keys)->update(['is_active' => true, 'auto_send' => true]);
    }

    private function mailsTo(string $key, string $email)
    {
        return NotificationLog::where('template_key', $key)->where('to_email', $email)->get();
    }

    // ------------------------------------------------------------------------------------------------ downloads

    public function test_every_portal_download_is_written_to_the_audit_log(): void
    {
        $invoice = $this->invoice();
        $this->actingAs($this->client);

        $this->get(route('portal.invoices.pdf', $invoice->id))->assertOk();
        $this->get(route('portal.jobs', ['export' => 'xlsx']))->assertOk();
        $this->get(route('portal.home'))->assertOk(); // a page, not a download

        $logs = ActivityLog::where('event', 'downloaded')->where('user_id', $this->client->id)->get();
        $this->assertCount(2, $logs);
        $this->assertTrue($logs->contains(fn ($l) => $l->auditable_type === Invoice::class && $l->auditable_id === $invoice->id && str_contains($l->description, 'Invoice')));
        $this->assertTrue($logs->contains(fn ($l) => $l->auditable_type === Customer::class && $l->auditable_id === $this->customer->id));

        $this->actingAs($this->admin())->get(route('audit.index', ['event' => 'downloaded']))->assertOk()->assertSee('Downloaded');
    }

    // ------------------------------------------------------------------------------------------------ quotations

    public function test_a_customer_sees_their_sent_quotations_and_accepts_or_declines_them(): void
    {
        $open = $this->sentQuotation();
        $declined = $this->sentQuotation();
        $draft = $this->sentQuotation(null, ['status' => 'draft']);
        $lapsed = $this->sentQuotation(null, ['valid_until' => now()->subDay()->toDateString()]);
        $theirs = $this->sentQuotation($this->otherCustomer());

        $this->actingAs($this->client);
        $this->get(route('portal.quotations'))->assertOk()->assertSee($open->quotation_no)->assertSee($lapsed->quotation_no)
            ->assertDontSee($draft->quotation_no)->assertDontSee($theirs->quotation_no);
        $this->get(route('portal.home'))->assertSee("Quotation {$open->quotation_no} is waiting for your answer");

        $this->get(route('portal.quotations.pdf', $open->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('portal.quotations.pdf', $draft->id))->assertNotFound();
        $this->get(route('portal.quotations.pdf', $theirs->id))->assertNotFound();
        $this->post(route('portal.quotations.respond', $theirs->id), ['decision' => 'accept'])->assertNotFound();

        $this->post(route('portal.quotations.respond', $open->id), ['decision' => 'accept'])->assertSessionHas('success');
        $this->assertSame('approved', $open->fresh()->status);
        $this->assertTrue($open->fresh()->canConvertToJob());

        $this->post(route('portal.quotations.respond', $declined->id), ['decision' => 'decline'])->assertSessionHasErrors('reason');
        $this->post(route('portal.quotations.respond', $declined->id), ['decision' => 'decline', 'reason' => 'Over our budget'])->assertSessionHas('success');
        $this->assertSame('rejected', $declined->fresh()->status);
        $this->assertStringContainsString('Over our budget', $declined->fresh()->rejection_reason);

        // Answered once only, and never after it lapsed.
        $this->post(route('portal.quotations.respond', $open->id), ['decision' => 'decline', 'reason' => 'x'])->assertSessionHas('error');
        $this->post(route('portal.quotations.respond', $lapsed->id), ['decision' => 'accept'])->assertSessionHas('error');
        $this->assertSame('sent', $lapsed->fresh()->status);
    }

    // ------------------------------------------------------------------------------------------------ documents asked of the customer

    public function test_staff_ask_for_a_document_and_it_stays_on_the_dashboard_until_a_good_one_is_sent(): void
    {
        $this->actingAs($this->admin())->get(route('documents.index', $this->job))->assertOk()->assertSee('Asked from the customer');
        $this->post(route('customer-portal.document-requests.store', $this->job), ['title' => 'Packing list', 'due_on' => now()->addDays(2)->toDateString(), 'note' => 'Signed copy please'])
            ->assertSessionHas('success');
        $asked = CustomerDocumentRequest::firstOrFail();

        $this->actingAs($this->client)->get(route('portal.home'))->assertSee('Please send')->assertSee('Packing list');
        $this->get(route('portal.job', $this->job->id))->assertSee('We need: Packing list')->assertSee('Signed copy please');

        $this->post(route('portal.uploads.store', $this->job->id), ['request_id' => $asked->id, 'title' => 'Packing list', 'file' => UploadedFile::fake()->create('pl.pdf', 20, 'application/pdf')])
            ->assertSessionHas('success');
        $this->assertSame('received', $asked->fresh()->status);
        $this->get(route('portal.home'))->assertDontSee('Please send');

        // Rejected by staff: asked again.
        $upload = CustomerUpload::latest('id')->firstOrFail();
        $this->assertSame($asked->id, $upload->customer_document_request_id);
        $this->actingAs($this->admin())->post(route('customer-portal.uploads.reject', $upload), ['reason' => 'Unsigned'])->assertSessionHas('success');
        $this->assertSame('open', $asked->fresh()->status);

        // Another customer cannot answer it; staff can cancel it.
        $stranger = $this->login($this->otherCustomer(), 'stranger@customer.test');
        $this->actingAs($stranger)->post(route('portal.uploads.store', $this->job->id), ['request_id' => $asked->id, 'title' => 'x', 'file' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')])->assertNotFound();
        $this->actingAs($this->admin())->post(route('customer-portal.document-requests.cancel', $asked))->assertSessionHas('success');
        $this->actingAs($this->client)->get(route('portal.home'))->assertDontSee('Please send');
    }

    // ------------------------------------------------------------------------------------------------ payment advices

    public function test_a_payment_reported_by_the_customer_is_confirmed_by_recording_the_receipt(): void
    {
        $invoice = $this->invoice();
        $foreign = $this->invoice(['customer_id' => $this->otherCustomer()->id, 'invoice_no' => 'SLTR2627/X1']);

        $this->actingAs($this->client);
        $this->post(route('portal.payments.store'), ['invoice_id' => $foreign->id, 'amount' => 100, 'paid_on' => today()->toDateString(), 'reference_no' => 'UTR1'])->assertNotFound();
        $this->post(route('portal.payments.store'), ['invoice_id' => $invoice->id, 'amount' => 11800, 'paid_on' => today()->toDateString(), 'reference_no' => ''])->assertSessionHasErrors('reference_no');
        $this->post(route('portal.payments.store'), [
            'invoice_id' => $invoice->id, 'amount' => 11800, 'paid_on' => today()->toDateString(), 'reference_no' => 'HDFC0001234', 'mode' => 'NEFT',
            'file' => UploadedFile::fake()->create('utr.pdf', 30, 'application/pdf'),
        ])->assertSessionHas('success');

        $advice = PaymentAdvice::firstOrFail();
        $this->assertSame('submitted', $advice->status);
        $this->assertSame((float) $invoice->fresh()->paid_amount, 0.0, 'an advice alone changes nothing in the accounts');
        $this->get(route('portal.invoices'))->assertSee('HDFC0001234')->assertSee('Being checked');
        $this->get(route('portal.payments.file', $advice->id))->assertOk();

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('customer-portal.payments'))->assertOk()->assertSee('HDFC0001234');
        $this->get(route('receipts.create', ['customer_id' => $this->customer->id, 'payment_advice_id' => $advice->id]))->assertOk()->assertSee('HDFC0001234');
        $this->post(route('receipts.store'), [
            'customer_id' => $this->customer->id, 'receipt_date' => today()->toDateString(), 'amount' => 11800, 'exchange_rate' => 1, 'mode' => 'NEFT',
            'reference_no' => 'HDFC0001234', 'allocations' => [$invoice->id => 11800], 'payment_advice_id' => $advice->id,
        ])->assertRedirect();

        $advice->refresh();
        $this->assertSame('confirmed', $advice->status);
        $this->assertNotNull($advice->receipt_id);
        $this->assertSame('paid', $invoice->fresh()->status);

        // One that does not match is turned back with a reason the customer sees.
        $this->actingAs($this->client)->post(route('portal.payments.store'), ['amount' => 500, 'paid_on' => today()->toDateString(), 'reference_no' => 'UTR-NOPE'])->assertSessionHas('success');
        $other = PaymentAdvice::where('reference_no', 'UTR-NOPE')->firstOrFail();
        $this->actingAs($admin)->post(route('customer-portal.payments.reject', $other), ['reason' => 'Not in our bank statement'])->assertSessionHas('success');
        $this->actingAs($this->client)->get(route('portal.invoices'))->assertSee('Not matched')->assertSee('Not in our bank statement');
    }

    // ------------------------------------------------------------------------------------------------ invitations

    public function test_staff_invite_an_existing_customer_who_then_chooses_a_password_once(): void
    {
        $customer = Customer::whereDoesntHave('portalLogins')->where('is_active', true)->firstOrFail();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('customer-portal.logins'))->assertOk()->assertSee($this->client->email)->assertSee('Add a login');

        // Customers with no login yet are listed too, each with its own "Add login".
        $this->get(route('customer-portal.logins', ['show' => 'without', 'q' => $customer->name]))->assertOk()
            ->assertSee($customer->name)->assertSee('badge-blue ms-2">No login yet', false)->assertSee('data-customer-id="' . $customer->id . '"', false);
        $this->get(route('customer-portal.logins', ['show' => 'with']))->assertOk()->assertDontSee('badge-blue ms-2">No login yet', false);
        $this->post(route('customer-portal.logins.invite'), ['customer_id' => $customer->id, 'name' => 'Priya Das', 'email' => 'priya@newco.test'])->assertSessionHas('success');

        $user = User::where('email', 'priya@newco.test')->firstOrFail();
        $this->assertSame($customer->id, $user->customer_id);
        $this->assertNotNull($user->invited_at);
        $this->assertCount(1, $this->mailsTo('portal.invitation', 'priya@newco.test'), 'the invitation is an account email and always goes');

        // Several people at one company, up to the limit in Settings > Customer portal.
        \App\Models\Setting::put('portal.max_logins', 2, 'customer portal');
        $this->post(route('customer-portal.logins.invite'), ['customer_id' => $customer->id, 'name' => 'Second', 'email' => 'second@newco.test'])->assertSessionHas('success');
        $this->post(route('customer-portal.logins.invite'), ['customer_id' => $customer->id, 'name' => 'Third', 'email' => 'third@newco.test'])->assertSessionHas('error');
        $this->assertSame(2, $customer->portalLogins()->count());

        // Grouped under the customer, with how many places are used.
        $this->get(route('customer-portal.logins', ['q' => 'second@newco.test']))->assertOk()
            ->assertSee($customer->name)->assertSee('Priya Das')->assertSee('Second')->assertSee('2 of 2 logins');

        // Deactivating a login frees its place.
        User::where('email', 'second@newco.test')->update(['is_active' => false]);
        $this->post(route('customer-portal.logins.invite'), ['customer_id' => $customer->id, 'name' => 'Third', 'email' => 'third@newco.test'])->assertSessionHas('success');

        $link = CustomerPortalAccountsController::invitationLink($user);
        auth()->logout();
        $this->get($link)->assertOk()->assertSee('Welcome, Priya');
        $this->get(str_replace('h=', 'h=x', $link))->assertForbidden(); // tampered: the signature fails

        $this->post($link, ['password' => 'Weak', 'password_confirmation' => 'Weak', 'terms' => '1'])->assertSessionHasErrors('password');
        $this->post($link, ['password' => 'Strong#Pass2026', 'password_confirmation' => 'Strong#Pass2026', 'terms' => '1'])->assertRedirect(route('customer.login'));
        $this->assertCount(0, $this->mailsTo('account.password_changed', 'priya@newco.test'), 'choosing the first password is not a change');

        // Used once: the same link no longer sets a password.
        $this->get($link)->assertRedirect(route('customer.login'));
        $this->post(route('customer.login.store'), ['email' => 'priya@newco.test', 'password' => 'Strong#Pass2026'])->assertRedirect(route('portal.home'));

        // A customer login cannot invite anyone.
        $this->actingAs($this->client)->post(route('customer-portal.logins.invite'), ['customer_id' => $customer->id, 'name' => 'x', 'email' => 'x@x.test'])->assertRedirect(route('portal.home'));
    }

    // ------------------------------------------------------------------------------------------------ emails

    public function test_customer_emails_go_to_portal_logins_and_respect_each_logins_choices(): void
    {
        $this->auto('portal.invoice_issued', 'portal.unit_delivered', 'portal.quotation_waiting', 'portal.document_requested');
        $quiet = $this->login($this->customer, 'quiet@customer.test');
        $quiet->forceFill(['portal_mail_off' => ['invoices']])->save();

        $this->actingAs($this->admin());

        $invoice = $this->invoice();
        $mail = $this->mailsTo('portal.invoice_issued', $this->client->email)->first();
        $this->assertNotNull($mail, 'a new invoice is emailed to the customer login');
        $this->assertStringContainsString($invoice->invoice_no, $mail->subject);
        $this->assertCount(0, $this->mailsTo('portal.invoice_issued', 'quiet@customer.test'), 'switched off by that login');

        $unit = $this->job->vehicles()->firstOrFail();
        $unit->update(['pod_received_at' => now(), 'pod_received_by' => 'Store keeper', 'pod_condition' => 'ok']);
        $this->assertCount(1, $this->mailsTo('portal.unit_delivered', $this->client->email));
        $this->assertCount(1, $this->mailsTo('portal.unit_delivered', 'quiet@customer.test'));

        $quotation = $this->sentQuotation(null, ['status' => 'draft']);
        $quotation->update(['status' => 'sent']);
        $this->assertCount(1, $this->mailsTo('portal.quotation_waiting', $this->client->email));

        CustomerDocumentRequest::create(['customer_id' => $this->customer->id, 'job_id' => $this->job->id, 'title' => 'Insurance copy', 'status' => 'open', 'requested_by' => $this->admin()->id]);
        $this->assertCount(1, $this->mailsTo('portal.document_requested', $this->client->email));

        // The customer changes their own choices on the profile.
        $this->actingAs($this->client)->get(route('profile.edit'))->assertOk()->assertSee('Emails from us');
        $this->post(route('portal.mail-preferences'), ['on' => ['shipments', 'delays']])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing(['documents', 'quotations', 'invoices', 'replies'], $this->client->fresh()->portal_mail_off);
    }

    public function test_customers_are_told_about_a_password_change_and_a_sign_in_from_a_new_device(): void
    {
        $this->client->forceFill(['password' => 'Another#Pass2026'])->save();
        $this->assertCount(1, $this->mailsTo('account.password_changed', $this->client->email));

        $agent = ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0'];
        $this->withServerVariables($agent)->post(route('customer.login.store'), ['email' => $this->client->email, 'password' => 'Another#Pass2026']);
        $this->assertCount(0, $this->mailsTo('account.new_sign_in', $this->client->email), 'the first sign-in is not news');
        auth()->logout();

        $this->withServerVariables($agent)->post(route('customer.login.store'), ['email' => $this->client->email, 'password' => 'Another#Pass2026']);
        $this->assertCount(0, $this->mailsTo('account.new_sign_in', $this->client->email), 'same browser again');
        auth()->logout();

        $this->withServerVariables(['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Safari/604.1'])
            ->post(route('customer.login.store'), ['email' => $this->client->email, 'password' => 'Another#Pass2026']);
        $mail = $this->mailsTo('account.new_sign_in', $this->client->email)->first();
        $this->assertNotNull($mail);
        $this->assertStringContainsString('Safari on iPhone / iPad', $mail->body);
    }

    // ------------------------------------------------------------------------------------------------ every mode

    public function test_every_page_report_and_download_works_for_road_rail_sea_and_air(): void
    {
        $modes = [];

        // The seeded sample may be road only: copy the road shipment into each other mode, with two units and that mode's milestones.
        foreach (['rail', 'sea', 'air'] as $mode) {
            if (Job::where('operation_type', $mode)->whereHas('vehicles')->exists()) {
                continue;
            }
            $copy = $this->job->replicate(['job_no']);
            $copy->forceFill(['job_no' => 'SL' . strtoupper($mode) . '2627/9001', 'operation_type' => $mode, 'status' => 'in_transit'])->save();
            foreach ($this->job->vehicles()->take(2)->get() as $i => $vehicle) {
                $unit = $vehicle->replicate();
                $unit->forceFill(['job_id' => $copy->id, 'vehicle_no' => strtoupper($mode) . 'UNIT' . ($i + 1), 'lr_no' => null, 'status' => 'loaded', 'pod_received_at' => null])->save();
                app(\App\Services\Jobs\MilestoneService::class)->applyToVehicle($unit->fresh());
            }
        }

        foreach (['road', 'rail', 'sea', 'air'] as $mode) {
            $job = Job::where('operation_type', $mode)->whereHas('vehicles')->whereHas('customer')->first();
            if (! $job) {
                continue;
            }
            $modes[] = $mode;

            $login = $job->customer_id === $this->customer->id ? $this->client : $this->login($job->customer, "{$mode}@customer.test");
            $unit = $job->vehicles()->firstOrFail();
            $unit->milestones()->orderBy('sequence')->first()?->update(['planned_date' => now()->subDays(2)->toDateString()]);
            $lr = LrRegister::create(['lr_no' => '2627' . random_int(1000000, 9999999), 'lr_date' => now(), 'status' => 'used', 'job_id' => $job->id,
                'billing_entity_id' => $job->billing_entity_id, 'vehicle_no' => $unit->vehicle_no]);
            $invoice = $this->invoice(['job_id' => $job->id, 'customer_id' => $job->customer_id, 'invoice_no' => 'SLTR2627/' . strtoupper($mode)]);

            $this->actingAs($login);
            foreach ([route('portal.home'), route('portal.track'), route('portal.track.show', $job->id), route('portal.job', $job->id), route('portal.jobs'),
                      route('portal.invoices'), route('portal.statement'), route('portal.quotations'), route('portal.reports.status'),
                      route('portal.reports.shipments', ['from' => now()->subYear()->toDateString()]), route('portal.reports.performance'),
                      route('portal.reports.account'), route('portal.reports.lrs')] as $url) {
                $this->get($url)->assertOk();
            }
            $this->get(route('portal.track.show', $job->id))->assertSee($unit->vehicle_no);

            foreach (['portal.jobs', 'portal.statement', 'portal.reports.shipments', 'portal.reports.status', 'portal.reports.performance', 'portal.reports.account', 'portal.reports.lrs'] as $route) {
                $this->get(route($route, ['export' => 'xlsx']))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            }
            $this->get(route('portal.lr.pdf', $lr->id))->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->get(route('portal.invoices.pdf', $invoice->id))->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->get(route('portal.job.zip', $job->id))->assertOk()->assertHeader('content-type', 'application/zip');

            $share = $this->postJson(route('portal.track.share', $job->id))->assertOk()->json('url');
            $this->get($share)->assertOk()->assertSee($job->job_no);
        }

        $this->assertSame(['road', 'rail', 'sea', 'air'], $modes, 'every mode is covered: ' . implode(', ', $modes));
    }

    // ------------------------------------------------------------------------------------------------ dashboard, ZIP and LR register

    public function test_the_dashboard_shows_the_account_manager_and_the_new_pages_and_downloads_work(): void
    {
        $manager = $this->admin();
        $manager->forceFill(['phone' => '98300 11111'])->save();
        $this->customer->update(['account_manager_id' => $manager->id]);

        $truck = $this->job->vehicles()->firstOrFail();
        LrRegister::where('job_vehicle_id', $truck->id)->update(['job_vehicle_id' => null]);
        LrRegister::create(['lr_no' => '26277777771', 'lr_date' => now(), 'status' => 'used', 'job_id' => $this->job->id, 'job_vehicle_id' => $truck->id,
            'billing_entity_id' => $this->job->billing_entity_id, 'vehicle_no' => $truck->vehicle_no, 'trip_no' => 'TRIP-99', 'trip_freight' => 45678]);
        $this->invoice();

        $this->actingAs($this->client);
        $this->get(route('portal.home'))->assertOk()->assertSee('Your account manager')->assertSee($manager->name)->assertSee('98300 11111');

        $this->get(route('portal.reports.lrs', ['from' => now()->subMonth()->toDateString(), 'to' => now()->toDateString()]))
            ->assertOk()->assertSee('26277777771')->assertSee('TRIP-99')->assertDontSee('45,678');
        $this->get(route('portal.reports.lrs', ['export' => 'xlsx']))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $zip = $this->get(route('portal.job.zip', $this->job->id))->assertOk()->assertHeader('content-type', 'application/zip');
        $archive = new \ZipArchive();
        $this->assertTrue($archive->open($zip->baseResponse->getFile()->getPathname()) === true);
        $names = collect(range(0, $archive->numFiles - 1))->map(fn ($i) => $archive->getNameIndex($i));
        $archive->close();
        $this->assertTrue($names->contains('LRs/LR 26277777771.pdf'));
        $this->assertTrue($names->contains(fn ($n) => str_starts_with($n, 'Invoices/Invoice SLTR2627-')));

        // Another customer's shipment cannot be zipped.
        $other = Job::where('customer_id', $this->otherCustomer()->id)->firstOrFail();
        $this->get(route('portal.job.zip', $other->id))->assertNotFound();
    }
}
