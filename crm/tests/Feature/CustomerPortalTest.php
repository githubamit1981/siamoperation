<?php

namespace Tests\Feature;

use App\Http\Controllers\Portal\CustomerAccountController;
use App\Http\Controllers\Portal\CustomerTrackingController;
use App\Models\Customer;
use App\Models\CustomerSignup;
use App\Models\CustomerUpload;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\LrRegister;
use App\Models\PortalQuery;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The customer portal end to end: sign-up, email confirmation, Admin approval, sign-in, and what an approved customer can
 * see and do, and never see.
 */
class CustomerPortalTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Portal#Pass2026';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function signupPayload(array $overrides = []): array
    {
        return $overrides + [
            'company_name' => 'Delta Polymers Pvt Ltd', 'gstin' => '19AAACD1234E1Z6', 'pan' => '', 'address' => '12 Park Street', 'city' => 'Kolkata',
            'country_id' => \App\Models\Country::where('iso2', 'IN')->value('id'), 'country_state' => 'West Bengal', 'country_state_geocode' => '28',
            'contact_name' => 'Rina Sen', 'email' => 'rina@deltapolymers.test', 'mobile' => '9830012345',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'terms' => '1',
        ];
    }

    private function signUp(array $overrides = []): CustomerSignup
    {
        $this->post(route('customer.signup.store'), $this->signupPayload($overrides))->assertRedirect(route('customer.signup.sent'));

        return CustomerSignup::latest('id')->firstOrFail();
    }

    private function confirm(CustomerSignup $signup): void
    {
        $this->get(app(CustomerAccountController::class)->verificationLink($signup))->assertOk();
    }

    private function customerLogin(Customer $customer, string $email = 'client@customer.test'): User
    {
        return User::create([
            'name' => 'Client ' . $customer->name, 'email' => $email, 'password' => self::PASSWORD,
            'role_id' => Role::where('slug', Role::CUSTOMER)->value('id'), 'customer_id' => $customer->id,
            'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false,
        ]);
    }

    // ------------------------------------------------------------------------------------------------ sign-up and approval

    public function test_the_customer_pages_load_for_a_visitor(): void
    {
        foreach (['customer.login', 'customer.signup', 'customer.password.request', 'customer.terms'] as $route) {
            $this->get(route($route))->assertOk();
        }
        // A portal page opened without signing in goes to the customer sign-in, not the staff one.
        $this->get('/portal/shipments')->assertRedirect(route('customer.login'));
    }

    public function test_customers_have_their_own_addresses_and_the_old_ones_redirect(): void
    {
        $this->assertStringEndsWith('/customer/login', route('customer.login'));
        $this->assertStringEndsWith('/customer/signup', route('customer.signup'));
        $this->assertStringEndsWith('/customer/forgot-password', route('customer.password.request'));

        $this->get(route('customer.login'))->assertOk()->assertSee('Customer Portal')->assertSee(route('customer.login.store'), false)->assertDontSee('Operations &amp; CRM', false);
        foreach (['portal/login' => 'customer.login', 'portal/signup' => 'customer.signup', 'portal/forgot-password' => 'customer.password.request', 'portal/terms' => 'customer.terms'] as $old => $new) {
            $this->get('/' . $old)->assertStatus(301)->assertRedirect(route($new));
        }

        // A failed customer sign-in stays on the customer page.
        $this->from(route('customer.login'))->post(route('customer.login.store'), ['email' => 'nobody@x.test', 'password' => 'Wrong#Pass2026'])
            ->assertRedirect(route('customer.login'));
    }

    public function test_an_expired_sign_in_form_goes_back_to_its_page_instead_of_a_419(): void
    {
        // Tests skip the CSRF check; switch it back on to send a form whose token no longer matches.
        $this->withMiddleware();
        $this->app->instance('env', 'production');

        $this->post(route('customer.login.store'), ['_token' => 'stale', 'email' => 'someone@x.test', 'password' => 'x'])
            ->assertRedirect(route('customer.login'))
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'The page had expired'))
            ->assertSessionHasInput('email', 'someone@x.test');

        $this->post(route('login.store'), ['_token' => 'stale', 'email' => 'staff@x.test', 'password' => 'x'])->assertRedirect(route('login'));
    }

    public function test_a_customers_reset_link_opens_the_customer_reset_page_and_staff_keep_theirs(): void
    {
        $customer = $this->customerLogin(Customer::firstOrFail());
        $this->post(route('customer.password.email'), ['email' => $customer->email])->assertSessionHas('info');
        $log = \App\Models\NotificationLog::where('to_email', $customer->email)->latest('id')->firstOrFail();
        $this->assertStringContainsString('/customer/reset-password/', $log->body);

        preg_match('#/customer/reset-password/([^?"\s]+)#', $log->body, $m);
        $this->get(route('customer.password.reset', ['token' => $m[1], 'email' => $customer->email]))->assertOk()->assertSee('Choose a new password')->assertSee('Customer Portal');
        $this->post(route('customer.password.store'), ['token' => $m[1], 'email' => $customer->email, 'password' => 'Brand#New2026x', 'password_confirmation' => 'Brand#New2026x'])
            ->assertRedirect(route('customer.login'));

        $staff = $this->admin();
        $this->post(route('password.email'), ['email' => $staff->email]);
        $this->assertStringNotContainsString('/customer/', \App\Models\NotificationLog::where('to_email', $staff->email)->latest('id')->firstOrFail()->body);
    }

    public function test_a_sign_up_needs_its_email_confirmed_and_admin_approval_before_any_login_exists(): void
    {
        $signup = $this->signUp();

        $this->assertSame(CustomerSignup::UNVERIFIED, $signup->status);
        $this->assertNotNull($signup->terms_accepted_at, 'consent is recorded');
        $this->assertSame(CustomerSignup::TERMS_VERSION, $signup->terms_version);
        $this->assertFalse(User::where('email', $signup->email)->exists());

        // Signing in says where things stand, and only to someone who knows the password.
        $this->post(route('login.store'), ['email' => $signup->email, 'password' => self::PASSWORD])->assertSessionHasErrors(['email' => 'Please confirm your email address first: open the link we emailed you when you signed up.']);
        $this->post(route('login.store'), ['email' => $signup->email, 'password' => 'Wrong#Pass2026'])->assertSessionHasErrors(['email' => 'Those credentials do not match our records.']);

        $this->confirm($signup);
        $this->assertSame(CustomerSignup::PENDING, $signup->fresh()->status);
        $this->post(route('login.store'), ['email' => $signup->email, 'password' => self::PASSWORD])->assertSessionHasErrors(['email' => 'Your account is waiting for approval. We will email you as soon as it is approved.']);
        $this->assertGuest();
    }

    public function test_approving_a_new_company_creates_the_customer_and_the_login(): void
    {
        $signup = $this->signUp();
        $this->confirm($signup);

        $this->actingAs($this->admin())->post(route('customer-portal.signups.approve', $signup))->assertSessionHas('success');
        auth()->logout();

        $signup->refresh();
        $customer = Customer::where('gstin', '19AAACD1234E1Z6')->firstOrFail();
        $this->assertSame(CustomerSignup::APPROVED, $signup->status);
        $this->assertSame($customer->id, $signup->customer_id);
        $this->assertFalse($signup->linked_existing);
        $this->assertSame('approved', $customer->approval_status);

        $user = User::where('email', 'rina@deltapolymers.test')->firstOrFail();
        $this->assertSame($customer->id, $user->customer_id);
        $this->assertSame(Role::CUSTOMER, $user->role->slug);
        $this->assertFalse((bool) $user->must_change_password, 'they chose their own password');

        // The approval email goes to the customer with the link to the customer sign-in page.
        $mail = \App\Models\NotificationLog::where('template_key', 'portal.approved')->where('to_email', 'rina@deltapolymers.test')->first();
        $this->assertNotNull($mail, 'the approval email was not sent');
        $this->assertNotSame('failed', $mail->status);
        $this->assertStringContainsString(route('customer.login'), $mail->body);
        $this->assertStringContainsString('rina@deltapolymers.test', $mail->body);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('portal.home'));
        $this->get(route('portal.home'))->assertOk()->assertSee('Rina');
    }

    public function test_an_existing_customer_is_only_linked_when_the_approver_confirms_the_person(): void
    {
        $existing = Customer::whereHas('jobs')->firstOrFail();
        $existing->update(['gstin' => '19AAACD1234E1Z6', 'email' => 'accounts@realcompany.test']);
        $signup = $this->signUp();
        $this->confirm($signup);

        // The review screen warns what approving would hand over, and that the email domain differs.
        $this->actingAs($this->admin())->get(route('customer-portal.signups.show', $signup))->assertOk()
            ->assertSee('Approving gives this person access to')->assertSee($existing->name)->assertSee('different from the one on file');

        $this->actingAs($this->admin())->post(route('customer-portal.signups.approve', $signup))->assertSessionHas('error');
        $this->assertFalse(User::where('email', $signup->email)->exists());

        $this->actingAs($this->admin())->post(route('customer-portal.signups.approve', $signup), ['confirmed_representative' => 1])->assertSessionHas('success');
        $this->assertSame($existing->id, User::where('email', $signup->email)->value('customer_id'));
        $this->assertTrue($signup->fresh()->linked_existing);
        $this->assertSame(1, Customer::where('gstin', '19AAACD1234E1Z6')->count(), 'no duplicate customer');
    }

    public function test_a_company_at_its_login_limit_takes_no_sign_up_and_rejection_with_a_reason(): void
    {
        $existing = Customer::firstOrFail();
        $existing->update(['gstin' => '19AAACD1234E1Z6']);
        $this->customerLogin($existing);

        // A colleague may sign up while the company has places left (Settings > Customer portal) ...
        $this->post(route('customer.signup.store'), $this->signupPayload())->assertSessionHasNoErrors();
        \App\Models\CustomerSignup::where('gstin', '19AAACD1234E1Z6')->delete();

        // ... and not once they are all used.
        \App\Models\Setting::put('portal.max_logins', 1, 'customer portal');
        $this->post(route('customer.signup.store'), $this->signupPayload(['email' => 'late@realcompany.test']))->assertSessionHasErrors('gstin');

        $signup = $this->signUp(['gstin' => '', 'pan' => 'AAACD9999F', 'email' => 'other@nogst.test']);
        $this->confirm($signup);
        $this->actingAs($this->admin())->post(route('customer-portal.signups.reject', $signup), ['reason' => 'Not a company we work with'])->assertSessionHas('success');
        auth()->logout();

        $this->post(route('login.store'), ['email' => 'other@nogst.test', 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => 'Your account request was not approved: Not a company we work with']);
    }

    public function test_sign_up_takes_the_country_and_the_state_and_city_from_the_site_wide_lookup(): void
    {
        // The form: a country list (India first chosen) and State / City boxes wired to the public lookup endpoints.
        $this->get(route('customer.signup'))->assertOk()
            ->assertSee('name="country_id"', false)->assertSee('data-iso2="IN"', false)
            ->assertSee('data-geo="state"', false)->assertSee('data-geo="city"', false)
            ->assertSee(json_encode(route('customer.geo.states')), false)->assertSee(json_encode(route('customer.geo.cities')), false);

        // The lookup answers a visitor who is not signed in (the same GeoNames-backed lists as the staff forms).
        config(['services.geonames.username' => 'demo']);
        \Illuminate\Support\Facades\Http::fake(['secure.geonames.org/*' => \Illuminate\Support\Facades\Http::response(['geonames' => [['name' => 'West Bengal', 'adminCode1' => '28']]])]);
        $this->getJson(route('customer.geo.states', ['country' => 'IN']))->assertOk()->assertJson([['name' => 'West Bengal', 'code' => '28']]);
        $this->getJson(route('customer.geo.cities', ['country' => 'IN', 'state' => '28']))->assertOk();

        // An Indian company: the state is kept as given and matched to the master list only on approval.
        $signup = $this->signUp(['country_state' => 'west bengal']);
        $this->assertSame('west bengal', $signup->state_name);
        $this->assertNull($signup->country_state_id);
        $statesBefore = \App\Models\CountryState::count();
        $this->confirm($signup);
        $this->actingAs($this->admin())->get(route('customer-portal.signups.show', $signup))->assertOk()->assertSee('India')->assertSee('west bengal');
        $this->post(route('customer-portal.signups.approve', $signup))->assertSessionHas('success');
        $customer = Customer::where('gstin', '19AAACD1234E1Z6')->firstOrFail();
        $this->assertSame(\App\Models\CountryState::where('name', 'West Bengal')->value('id'), $customer->country_state_id, 'matched to the existing state');
        $this->assertSame($statesBefore, \App\Models\CountryState::count());
        auth()->logout();

        // A company abroad: no GSTIN or PAN needed; its new state is added to the list when approved.
        $bd = \App\Models\Country::where('iso2', 'BD')->value('id');
        $foreign = $this->signUp(['company_name' => 'Dhaka Traders Ltd', 'gstin' => '', 'pan' => '', 'email' => 'buyer@dhakatraders.test',
            'country_id' => $bd, 'country_state' => 'Dhaka Division', 'country_state_geocode' => '81', 'city' => 'Dhaka']);
        $this->confirm($foreign);
        $this->actingAs($this->admin())->post(route('customer-portal.signups.approve', $foreign))->assertSessionHas('success');
        $dhaka = Customer::where('name', 'Dhaka Traders Ltd')->firstOrFail();
        $this->assertSame($bd, $dhaka->country_id);
        $this->assertSame('Dhaka Division', $dhaka->state?->name);
        $this->assertSame('81', $dhaka->state?->code);
        auth()->logout();

        // An Indian company still needs one of them; the country must be a real one.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // this test has used up the sign-up form's rate limit
        $this->post(route('customer.signup.store'), $this->signupPayload(['gstin' => '', 'pan' => '', 'email' => 'x@y.test']))->assertSessionHasErrors('gstin');
        $this->post(route('customer.signup.store'), $this->signupPayload(['country_id' => 999999, 'email' => 'z@y.test']))->assertSessionHasErrors('country_id');
    }

    public function test_sign_up_checks_its_inputs_and_ignores_bots(): void
    {
        $this->post(route('customer.signup.store'), $this->signupPayload(['terms' => null, 'gstin' => 'NOTAGSTIN', 'password' => 'short', 'password_confirmation' => 'short']))
            ->assertSessionHasErrors(['terms', 'gstin', 'password']);

        // KYC scans are kept small: 200 KB each.
        $this->post(route('customer.signup.store'), $this->signupPayload(['gst_certificate' => UploadedFile::fake()->create('gst.pdf', 300, 'application/pdf')]))
            ->assertSessionHasErrors(['gst_certificate' => 'The GST certificate can be at most 200 KB. Please send a smaller scan.']);

        $this->post(route('customer.signup.store'), $this->signupPayload(['website' => 'http://spam.test']))->assertRedirect(route('customer.signup.sent'));
        $this->assertSame(0, CustomerSignup::count(), 'a filled honeypot creates nothing');
    }

    public function test_only_an_administrator_can_approve(): void
    {
        $signup = $this->signUp();
        $this->confirm($signup);
        $finance = User::where('email', 'finance@example.com')->firstOrFail();
        $finance->forceFill(['must_change_password' => false])->save();

        $this->actingAs($finance)->post(route('customer-portal.signups.approve', $signup))->assertForbidden();
    }

    // ------------------------------------------------------------------------------------------------ what a customer sees

    public function test_a_customer_never_sees_another_customers_records(): void
    {
        [$alpha, $bravo] = Customer::query()->whereHas('jobs')->limit(2)->get()->all();
        $alphaUser = $this->customerLogin($alpha);
        $bravoJob = Job::where('customer_id', $bravo->id)->firstOrFail();
        $bravoLr = LrRegister::create(['lr_no' => '29990000001', 'job_id' => $bravoJob->id, 'status' => 'used', 'lr_date' => now(), 'billing_entity_id' => $bravoJob->billing_entity_id]);
        $bravoUpload = CustomerUpload::create(['customer_id' => $bravo->id, 'job_id' => $bravoJob->id, 'title' => 'B', 'file_path' => 'x', 'original_name' => 'x.pdf', 'status' => 'submitted']);
        $bravoQuery = PortalQuery::create(['customer_id' => $bravo->id, 'job_id' => $bravoJob->id, 'type' => 'query', 'subject' => 'B', 'status' => 'open']);

        $this->actingAs($alphaUser);
        $this->get(route('portal.job', $bravoJob->id))->assertNotFound();
        $this->get(route('portal.lr.pdf', $bravoLr->id))->assertNotFound();
        $this->get(route('portal.uploads.file', $bravoUpload->id))->assertNotFound();
        $this->get(route('portal.queries.show', $bravoQuery->id))->assertNotFound();
        $this->post(route('portal.uploads.store', $bravoJob->id), ['title' => 'x', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertNotFound();
        $this->post(route('portal.queries.store'), ['type' => 'query', 'subject' => 'x', 'body' => 'x', 'job_id' => $bravoJob->id])->assertNotFound();
    }

    public function test_the_shipment_page_shows_the_lr_but_never_the_transporter_money(): void
    {
        $job = Job::whereHas('vehicles')->firstOrFail();
        $truck = $job->vehicles()->firstOrFail();
        $user = $this->customerLogin($job->customer);
        LrRegister::where('job_vehicle_id', $truck->id)->update(['job_vehicle_id' => null]);
        LrRegister::create([
            'lr_no' => '26279999991', 'lr_date' => now(), 'status' => 'used', 'job_id' => $job->id, 'job_vehicle_id' => $truck->id,
            'billing_entity_id' => $job->billing_entity_id, 'vehicle_no' => $truck->vehicle_no, 'trip_no' => 'TRIP-777', 'so_sto_no' => 'SO-555',
            'trip_freight' => 48765, 'advance_paid' => 39012, 'tds_amount' => 487, 'bid_rate_per_mt' => 1999, 'bid_gain_loss' => -1234.56, 'vendor_bill_no' => 'VB-SECRET',
        ]);

        $html = $this->actingAs($user)->get(route('portal.job', $job->id))->assertOk()->getContent();

        $this->assertStringContainsString('LR 26279999991', $html);
        $this->assertStringContainsString('TRIP-777', $html);
        $this->assertStringContainsString('SO-555', $html);
        foreach (['48,765', '48765', '39,012', '39012', '1,999', '1234.56', 'VB-SECRET', 'Bid', 'TDS', 'Advance'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, "the portal must not show: {$secret}");
        }

        $this->get(route('portal.lr.pdf', LrRegister::where('lr_no', '26279999991')->value('id')))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_document_sent_by_the_customer_is_reviewed_before_it_is_filed(): void
    {
        $job = Job::firstOrFail();
        $user = $this->customerLogin($job->customer);

        $this->actingAs($user)->post(route('portal.uploads.store', $job->id), ['title' => 'Virus', 'file' => UploadedFile::fake()->create('run.exe', 10)])
            ->assertSessionHasErrors('file');

        $this->actingAs($user)->post(route('portal.uploads.store', $job->id), [
            'title' => 'Commercial invoice 1182', 'file' => UploadedFile::fake()->create('inv.pdf', 50, 'application/pdf'),
        ])->assertSessionHas('success');
        $upload = CustomerUpload::latest('id')->firstOrFail();
        $this->assertSame('submitted', $upload->status);
        $this->assertSame(0, Document::where('documentable_id', $job->id)->where('title', 'like', 'Commercial invoice 1182%')->count(), 'not filed until accepted');

        $this->actingAs($this->admin())->post(route('customer-portal.uploads.accept', $upload))->assertSessionHas('success');
        $document = Document::where('documentable_id', $job->id)->where('title', 'like', 'Commercial invoice 1182%')->firstOrFail();
        $this->assertTrue($document->is_customer_visible);
        $this->assertSame('accepted', $upload->fresh()->status);
    }

    public function test_a_query_is_answered_by_staff_and_reopened_by_the_customer(): void
    {
        $job = Job::whereHas('vehicles')->firstOrFail();
        $user = $this->customerLogin($job->customer);

        $this->actingAs($user)->post(route('portal.queries.store'), [
            'type' => 'shortage', 'subject' => '2 bags short', 'body' => 'Two bags short at delivery.', 'job_id' => $job->id, 'job_vehicle_id' => $job->vehicles->first()->id,
        ])->assertRedirect();
        $query = PortalQuery::latest('id')->firstOrFail();
        $this->assertSame('open', $query->status);
        $this->assertSame($job->vehicles->first()->id, $query->job_vehicle_id);

        $this->actingAs($this->admin())->post(route('customer-portal.queries.reply', $query), ['body' => 'Raised with the transporter.'])->assertSessionHas('success');
        $this->assertSame('answered', $query->fresh()->status);

        $this->actingAs($user)->get(route('portal.queries.show', $query->id))->assertOk()->assertSee('Raised with the transporter.');
        $this->actingAs($user)->post(route('portal.queries.reply', $query->id), ['body' => 'Any update?'])->assertSessionHas('success');
        $this->assertSame('open', $query->fresh()->status);
        $this->assertSame(3, $query->messages()->count());
    }

    public function test_a_disputed_invoice_pauses_reminders_until_finance_resolves_it(): void
    {
        $job = Job::firstOrFail();
        $user = $this->customerLogin($job->customer);
        $invoice = Invoice::create([
            'invoice_no' => 'SLTR2627/901', 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id,
            'type' => 'tax', 'invoice_date' => now()->subDays(40), 'due_date' => now()->subDays(10), 'grand_total' => 1180, 'grand_total_inr' => 1180,
            'basic_total' => 1000, 'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1,
        ]);

        $this->actingAs($user)->post(route('portal.invoices.dispute', $invoice->id), ['reason' => 'Weight billed is wrong'])->assertSessionHas('success');
        $this->assertTrue($invoice->fresh()->isDisputed());

        $reminded = fn () => Invoice::query()->receivable()->whereIn('type', ['tax', 'debit_note'])->whereColumn('paid_amount', '<', 'grand_total_inr')
            ->where(fn ($q) => $q->whereNull('dispute_status')->orWhere('dispute_status', '!=', 'open'))->whereKey($invoice->id)->exists();
        $this->assertFalse($reminded(), 'no reminders while disputed');

        $this->actingAs($this->admin())->post(route('customer-portal.disputes.resolve', $invoice), ['decision' => 'rejected', 'resolution' => 'Weight matches the LR.'])->assertSessionHas('success');
        $this->assertSame('rejected', $invoice->fresh()->dispute_status);
        $this->assertTrue($reminded(), 'reminders resume once resolved');
    }

    public function test_every_portal_page_and_report_loads_with_downloads(): void
    {
        $customer = Job::whereHas('vehicles')->firstOrFail()->customer;
        $user = $this->customerLogin($customer);
        $this->actingAs($user);

        foreach (['portal.home', 'portal.jobs', 'portal.invoices', 'portal.statement', 'portal.queries', 'portal.queries.create', 'portal.requests',
                  'portal.reports', 'portal.reports.shipments', 'portal.reports.status', 'portal.reports.performance', 'portal.reports.account'] as $route) {
            $this->get(route($route))->assertOk();
        }

        foreach (['portal.jobs', 'portal.statement', 'portal.reports.shipments', 'portal.reports.status', 'portal.reports.performance', 'portal.reports.account'] as $route) {
            $this->get(route($route, ['export' => 'xlsx']))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        }

        // Staff still cannot open the portal, and the customer cannot open a staff page.
        $this->get(route('customer-portal.signups'))->assertRedirect(route('portal.home'));
        $this->actingAs($this->admin())->get(route('portal.home'))->assertForbidden();
    }

    // ------------------------------------------------------------------------------------------------ tracking

    public function test_a_customer_tracks_their_own_shipment_by_any_number_and_never_another_customers(): void
    {
        [$alpha, $bravo] = Customer::query()->whereHas('jobs', fn ($j) => $j->whereHas('vehicles'))->limit(2)->get()->all();
        $job = Job::where('customer_id', $alpha->id)->whereHas('vehicles')->firstOrFail();
        $truck = $job->vehicles()->firstOrFail();
        $truck->update(['vehicle_no' => 'WB99TRK0001']);
        $bravoJob = Job::where('customer_id', $bravo->id)->firstOrFail();
        $bravoJob->vehicles()->first()?->update(['vehicle_no' => 'WB99TRK0002']);

        $this->actingAs($this->customerLogin($alpha));
        $this->get(route('portal.track'))->assertOk()->assertSee('Track a shipment');

        // One match, by job number or by truck, goes straight to the tracking page.
        $this->get(route('portal.track', ['q' => $job->job_no]))->assertRedirect(route('portal.track.show', $job->id));
        $this->get(route('portal.track', ['q' => 'WB99TRK0001']))->assertRedirect(route('portal.track.show', $job->id));
        $this->get(route('portal.track.show', $job->id))->assertOk()->assertSee($job->job_no)->assertSee('WB99TRK0001');

        // Another customer's shipment: not found by search, by address, or for sharing.
        $this->get(route('portal.track', ['q' => $bravoJob->job_no]))->assertOk()->assertViewHas('results', fn ($r) => $r->isEmpty())->assertDontSee(route('portal.track.show', $bravoJob->id));
        $this->get(route('portal.track', ['q' => 'WB99TRK0002']))->assertOk()->assertViewHas('results', fn ($r) => $r->isEmpty());
        $this->get(route('portal.track.show', $bravoJob->id))->assertNotFound();
        $this->postJson(route('portal.track.share', $bravoJob->id))->assertNotFound();
    }

    public function test_a_shared_tracking_link_shows_the_movement_only_and_needs_its_signature(): void
    {
        $job = Job::whereHas('vehicles')->whereHas('customer')->firstOrFail();
        $truck = $job->vehicles()->firstOrFail();
        LrRegister::where('job_vehicle_id', $truck->id)->update(['job_vehicle_id' => null]);
        LrRegister::create(['lr_no' => '26278888881', 'lr_date' => now(), 'status' => 'used', 'job_id' => $job->id, 'job_vehicle_id' => $truck->id,
            'billing_entity_id' => $job->billing_entity_id, 'vehicle_no' => $truck->vehicle_no, 'trip_freight' => 51234]);
        $truck->update(['lr_no' => '26278888881']);

        $url = $this->actingAs($this->customerLogin($job->customer))
            ->postJson(route('portal.track.share', $job->id))->assertOk()->assertJsonStructure(['url', 'expires'])->json('url');
        $this->assertStringContainsString('signature=', $url);

        // Whoever holds the link sees the movement, signed in or not, but no LR number, money or invoices.
        auth()->logout();
        $html = $this->get($url)->assertOk()->assertSee($job->job_no)->assertSee($truck->vehicle_no)->getContent();
        foreach (['26278888881', '51,234', '51234', 'Invoice', 'Shipment details'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html, "the shared page must not show: {$hidden}");
        }

        // Without its signature, tampered or expired, the link does not open.
        $this->get(route('tracking.public', $job->id))->assertForbidden();
        $this->get(str_replace("track/{$job->id}", 'track/' . ($job->id + 1), $url))->assertForbidden();
        $this->travel(CustomerTrackingController::SHARE_DAYS + 1)->days();
        $this->get($url)->assertForbidden();
    }

    public function test_a_unit_past_its_planned_date_shows_as_behind_schedule(): void
    {
        $truck = \App\Models\JobVehicle::whereHas('milestones', fn ($m) => $m->whereNull('actual_date'))->whereHas('job.customer')->firstOrFail();
        $job = $truck->job;
        $truck->update(['status' => 'loaded']);
        $step = $truck->milestones()->whereNull('actual_date')->orderBy('sequence')->firstOrFail();
        $step->update(['planned_date' => now()->subDays(3)->toDateString()]);

        $this->assertTrue(\App\Support\CustomerView::isDelayed($truck->fresh('milestones')));
        $this->actingAs($this->customerLogin($job->customer))->get(route('portal.job', $job->id))->assertOk()->assertSee('Behind schedule');
    }
}
