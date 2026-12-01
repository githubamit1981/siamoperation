<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\BookingRequest;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\Job;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** The process features from NEEDTOIMPLEMENT.md section 3: online quotation answers, booking requests, and the rest. */
class NeedToImplementProcessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $email = 'admin@example.com'): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function portalUser(string $email, string $role, array $link): User
    {
        return User::create([
            'name' => 'Portal ' . $email, 'email' => $email, 'password' => 'Portal#Pass2026', 'phone' => '9800000000',
            'role_id' => Role::where('slug', $role)->value('id'), 'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false,
        ] + $link);
    }

    private function logs(string $key)
    {
        return NotificationLog::where('template_key', $key)->get();
    }

    // ------------------------------------------------------------------------------------------------ B-6a quotation answer

    private function sentQuotation(array $extra = []): Quotation
    {
        $job = Job::firstOrFail();

        return Quotation::create($extra + [
            'quotation_no' => 'Q/ON/' . random_int(100, 999), 'quotation_date' => now()->subDays(2), 'valid_until' => now()->addDays(10), 'direction' => 'sale',
            'customer_id' => $job->customer_id, 'operation_type' => 'road', 'shipment_type' => 'export', 'status' => 'sent', 'grand_total' => 5000,
            'billing_entity_id' => $job->billing_entity_id, 'financial_year_id' => $job->financial_year_id, 'created_by' => $this->user()->id,
        ]);
    }

    private function respondUrl(Quotation $quotation): string
    {
        return URL::temporarySignedRoute('quotations.public.respond', now()->addHour(), $quotation);
    }

    public function test_the_emailed_page_offers_accept_and_decline_only_while_the_quotation_is_open(): void
    {
        $quotation = $this->sentQuotation();
        $link = URL::temporarySignedRoute('quotations.public', now()->addDay(), $quotation);

        $this->get($link)->assertOk()->assertSee('Accept this quotation')->assertSee('Decline');

        $quotation->update(['status' => 'approved']);
        $this->get($link)->assertOk()->assertDontSee('Accept this quotation')->assertSee('approved');
    }

    public function test_a_customer_accepting_from_the_link_approves_it_records_who_and_tells_the_creator(): void
    {
        $quotation = $this->sentQuotation();

        $this->post($this->respondUrl($quotation), ['decision' => 'accept', 'name' => 'Mr Rao'])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('approved', $quotation->fresh()->status);
        $this->assertNotNull($quotation->fresh()->decided_at);
        $this->assertStringContainsString('Mr Rao', $quotation->statusHistory()->latest('id')->first()->reason);
        $this->assertSame($this->user()->email, $this->logs('quotation.decided')->first()->to_email, 'nobody was signed in, yet the creator is told');
    }

    public function test_declining_needs_a_reason_and_is_recorded_with_it(): void
    {
        $quotation = $this->sentQuotation();

        $this->post($this->respondUrl($quotation), ['decision' => 'decline', 'name' => 'Mr Rao'])->assertSessionHasErrors('reason');
        $this->assertSame('sent', $quotation->fresh()->status);

        $this->post($this->respondUrl($quotation), ['decision' => 'decline', 'name' => 'Mr Rao', 'reason' => 'Found a lower rate'])->assertRedirect();
        $this->assertSame('rejected', $quotation->fresh()->status);
        $this->assertStringContainsString('Found a lower rate', (string) $quotation->fresh()->rejection_reason);
    }

    public function test_an_answer_needs_a_valid_signature_and_can_only_be_given_once_while_the_quote_is_open(): void
    {
        $quotation = $this->sentQuotation();

        $this->post("/q/{$quotation->id}/respond", ['decision' => 'accept', 'name' => 'X'])->assertForbidden();

        $this->post($this->respondUrl($quotation), ['decision' => 'accept', 'name' => 'Mr Rao']);
        $this->post($this->respondUrl($quotation), ['decision' => 'decline', 'name' => 'Mr Rao', 'reason' => 'Changed my mind'])->assertSessionHas('error');
        $this->assertSame('approved', $quotation->fresh()->status);

        $lapsed = $this->sentQuotation(['valid_until' => now()->subDay()]);
        $this->post($this->respondUrl($lapsed), ['decision' => 'accept', 'name' => 'Late'])->assertSessionHas('error');
        $this->assertSame('sent', $lapsed->fresh()->status);

        $purchase = $this->sentQuotation(['direction' => 'purchase', 'customer_id' => null, 'vendor_id' => \App\Models\Vendor::firstOrFail()->id]);
        $this->post($this->respondUrl($purchase), ['decision' => 'accept', 'name' => 'Vendor'])->assertSessionHas('error');
    }

    // ------------------------------------------------------------------------------------------------ B-6b booking requests

    private function customerUser(): User
    {
        return $this->portalUser('booker@customer.test', Role::CUSTOMER, ['customer_id' => Customer::firstOrFail()->id]);
    }

    private function requestPayload(array $extra = []): array
    {
        return $extra + [
            'operation_type' => 'road', 'shipment_type' => 'export', 'loading_point' => 'Kolkata', 'delivery_point' => 'Benapole',
            'cargo_description' => 'Transformer parts', 'weight' => 24, 'weight_type' => 'MTS', 'vehicles_needed' => 2, 'ready_on' => now()->addDays(3)->toDateString(),
            'contact_name' => 'Mr Rao', 'contact_phone' => '9811111111', 'notes' => 'Needs a covered truck',
        ];
    }

    public function test_a_customer_can_request_a_booking_and_only_ever_for_their_own_account(): void
    {
        $user = $this->customerUser();
        $other = Customer::where('id', '!=', $user->customer_id)->firstOrFail();

        $this->actingAs($user)->get('/portal/requests')->assertOk()->assertSee('Book a shipment or ask for a quotation');
        $this->actingAs($user)->post('/portal/requests', $this->requestPayload(['customer_id' => $other->id, 'cargo_description' => '<b>Parts</b>']))->assertRedirect(route('portal.requests'));

        $request = BookingRequest::firstOrFail();
        $this->assertSame($user->customer_id, $request->customer_id, 'the customer comes from the account, never the form');
        $this->assertSame($user->id, $request->requested_by);
        $this->assertSame('Parts', $request->cargo_description, 'markup is stripped');
        $this->assertSame('new', $request->status);
    }

    public function test_a_new_request_alerts_staff_who_can_create_jobs_and_appears_in_their_queue(): void
    {
        $this->actingAs($this->customerUser())->post('/portal/requests', $this->requestPayload());

        $log = $this->logs('booking.requested')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Kolkata to Benapole', $log->subject);

        \App\Support\ActionQueue::forget($this->user());
        $this->assertContains('booking-requests', array_column(\App\Support\ActionQueue::for($this->user()), 'key'));
    }

    public function test_the_transporter_portal_and_incomplete_requests_are_refused(): void
    {
        $transporter = $this->portalUser('carrier@vendor.test', Role::TRANSPORTER, ['vendor_id' => \App\Models\Vendor::firstOrFail()->id]);
        $this->actingAs($transporter)->post('/portal/requests', $this->requestPayload())->assertForbidden();

        $this->actingAs($this->customerUser())->post('/portal/requests', ['loading_point' => 'X'])->assertSessionHasErrors(['delivery_point', 'cargo_description']);
        $this->assertSame(0, BookingRequest::count());
    }

    public function test_staff_see_requests_scoped_to_their_mode_and_can_decline_with_a_reason(): void
    {
        $customer = Customer::firstOrFail();
        $road = BookingRequest::create($this->requestPayload(['customer_id' => $customer->id]) + ['status' => 'new']);
        $sea = BookingRequest::create($this->requestPayload(['customer_id' => $customer->id, 'operation_type' => 'sea']) + ['status' => 'new']);

        $ops = $this->user('road.admin@example.com');
        $seen = collect($this->actingAs($ops)->get('/booking-requests')->assertOk()->viewData('requests')->items())->pluck('id')->all();
        $this->assertContains($road->id, $seen);
        $this->assertNotContains($sea->id, $seen, 'a road user does not see sea requests');

        $this->actingAs($ops)->post("/booking-requests/{$sea->id}/decline", ['response_note' => 'Not our lane'])->assertForbidden();
        $this->actingAs($ops)->post("/booking-requests/{$road->id}/decline", ['response_note' => 'x'])->assertSessionHasErrors('response_note');
        $this->actingAs($ops)->post("/booking-requests/{$road->id}/decline", ['response_note' => 'No vehicles free that week'])->assertRedirect();

        $this->assertSame('declined', $road->fresh()->status);

        $portal = $this->customerUser();
        $this->actingAs($portal)->get('/portal/requests')->assertSee('No vehicles free that week');
    }

    public function test_creating_a_job_from_a_request_prefills_the_form_and_closes_the_request(): void
    {
        $customer = Customer::firstOrFail();
        $request = BookingRequest::create($this->requestPayload(['customer_id' => $customer->id]) + ['status' => 'new']);
        $admin = $this->user();

        $form = $this->actingAs($admin)->get('/jobs/create?booking_request=' . $request->id)->assertOk()->assertSee('Started from a booking request')->assertSee('Transformer parts');
        $this->assertSame($customer->id, $form->viewData('job')->customer_id);

        $this->actingAs($admin)->post('/jobs', [
            'booking_request_id' => $request->id, 'job_date' => now()->toDateString(), 'financial_year_id' => FinancialYear::where('is_current', true)->value('id'),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'), 'shipment_type' => 'export', 'operation_type' => 'road',
            'customer_id' => $customer->id, 'quotation_id' => $this->approvedQuotationId($customer->id), 'weight_type' => 'MTS', 'exchange_rate' => 1, 'status' => 'draft',
        ])->assertSessionHasNoErrors();

        $job = Job::latest('id')->firstOrFail();
        $request->refresh();
        $this->assertSame('converted', $request->status);
        $this->assertSame($job->id, $request->job_id);
        $this->assertSame($admin->id, $request->handled_by);

        $this->actingAs($this->customerUser())->get('/portal/requests')->assertSee($job->job_no);
    }

    public function test_the_booking_email_is_a_staff_template_that_starts_on(): void
    {
        $template = NotificationTemplate::where('key', 'booking.requested')->firstOrFail();

        $this->assertSame('internal', $template->audience);
        $this->assertTrue($template->auto_send);
    }

    // ------------------------------------------------------------------------------------------------ B-2 delivery proof

    private function podPayload(array $extra = []): array
    {
        return $extra + ['pod_received_by' => 'Mr Hossain', 'pod_received_at' => now()->subHour()->format('Y-m-d\TH:i'), 'pod_condition' => 'ok'];
    }

    public function test_recording_delivery_proof_saves_who_when_and_condition_counts_the_challan_and_shows_the_customer(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $vehicle = \App\Models\JobVehicle::firstOrFail();
        $job = $vehicle->job;

        $this->actingAs($this->user())->post("/vehicles/{$vehicle->id}/delivery-proof", $this->podPayload([
            'file' => \Illuminate\Http\UploadedFile::fake()->create('challan.pdf', 80, 'application/pdf'),
        ]))->assertRedirect()->assertSessionHas('success');

        $vehicle->refresh();
        $this->assertSame('Mr Hossain', $vehicle->pod_received_by);
        $this->assertSame('ok', $vehicle->pod_condition);

        $challan = \App\Models\DocumentType::where('name', 'Receiving Challan')->firstOrFail();
        $this->assertTrue($job->documentSubmissions()->where('job_vehicle_id', $vehicle->id)->where('document_type_id', $challan->id)->where('state', 'received')->exists());
        $document = $job->documents()->where('document_type_id', $challan->id)->latest('id')->first();
        $this->assertTrue($document->is_customer_visible);

        $customer = $this->portalUser('pod@customer.test', Role::CUSTOMER, ['customer_id' => $job->customer_id]);
        $this->actingAs($customer)->get("/portal/shipments/{$job->id}")->assertOk()->assertSee('received by Mr Hossain');
    }

    public function test_a_shortage_or_damage_needs_a_note_and_the_time_cannot_be_in_the_future(): void
    {
        $vehicle = \App\Models\JobVehicle::firstOrFail();
        $admin = $this->user();

        $this->actingAs($admin)->post("/vehicles/{$vehicle->id}/delivery-proof", $this->podPayload(['pod_condition' => 'damage']))->assertSessionHasErrors('pod_note');
        $this->actingAs($admin)->post("/vehicles/{$vehicle->id}/delivery-proof", $this->podPayload(['pod_received_at' => now()->addDay()->format('Y-m-d\TH:i')]))->assertSessionHasErrors('pod_received_at');
        $this->actingAs($admin)->post("/vehicles/{$vehicle->id}/delivery-proof", $this->podPayload(['pod_condition' => 'shortage', 'pod_note' => '2 cartons short']))->assertSessionHasNoErrors();
        $this->assertSame('2 cartons short', $vehicle->fresh()->pod_note);
    }

    public function test_delivery_proof_is_limited_to_vehicles_the_user_may_see(): void
    {
        // A road user may not touch a sea job's vehicle.
        $vehicle = \App\Models\JobVehicle::firstOrFail();
        Job::whereKey($vehicle->job_id)->update(['operation_type' => 'sea']);

        $this->actingAs($this->user('road.admin@example.com'))->post("/vehicles/{$vehicle->id}/delivery-proof", $this->podPayload())->assertForbidden();
        $this->assertNull($vehicle->fresh()->pod_received_by);
    }

    // ------------------------------------------------------------------------------------------------ B-11 ETA and slip alerts

    private function lateJob(?string $eta = null): Job
    {
        $job = Job::whereHas('vehicles')->firstOrFail();
        $job->customer->forceFill(['email' => 'late@customer.test'])->save();
        Job::whereKey($job->id)->update(['status' => 'in_transit', 'eta' => $eta ?? now()->subDays(2)->toDateString(), 'delay_notified_for' => null]);

        return $job->fresh();
    }

    public function test_a_job_past_its_expected_arrival_is_alerted_and_listed_until_it_is_delivered(): void
    {
        $job = $this->lateJob();
        $admin = $this->user();
        $keys = function () use ($admin) {
            \App\Support\ActionQueue::forget($admin);

            return array_column(\App\Support\ActionQueue::for($admin), 'key');
        };

        $this->assertContains('late-jobs', $keys());
        $this->actingAs($admin)->get('/jobs?late=1')->assertOk()->assertSee($job->job_no);

        Job::whereKey($job->id)->update(['status' => 'delivered']);
        $this->assertNotContains('late-jobs', $keys());
        $this->actingAs($admin)->get('/jobs?late=1')->assertDontSee($job->job_no);
    }

    public function test_the_customer_is_told_once_per_expected_date_and_again_only_when_it_is_revised(): void
    {
        $job = $this->lateJob();
        NotificationTemplate::where('key', 'shipment.delayed')->update(['is_active' => true, 'auto_send' => true]);

        $this->artisan('siam:send-reminders')->assertSuccessful();
        $this->artisan('siam:send-reminders')->assertSuccessful();

        $this->assertCount(1, $this->logs('shipment.delayed'), 'once however often the run happens');
        $this->assertStringContainsString($job->job_no, $this->logs('shipment.delayed')->first()->subject);

        Job::whereKey($job->id)->update(['eta' => now()->subDay()->toDateString()]);
        $this->artisan('siam:send-reminders')->assertSuccessful();
        $this->assertCount(2, $this->logs('shipment.delayed'), 'a new expected date that also passes is a new notice');
    }

    public function test_the_expected_dates_are_saved_on_a_job_and_arrival_cannot_precede_departure(): void
    {
        $admin = $this->user();
        $payload = fn (array $extra) => $extra + [
            'job_date' => now()->toDateString(), 'financial_year_id' => FinancialYear::where('is_current', true)->value('id'),
            // ETD / ETA / cut-off are voyage dates: kept on sea, air and rail jobs (a road job's route is on its LR).
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'), 'shipment_type' => 'export', 'operation_type' => 'sea',
            'customer_id' => Customer::firstOrFail()->id, 'quotation_id' => $this->approvedQuotationId(Customer::firstOrFail()->id, 'sea', 'export'), 'weight_type' => 'KGS', 'exchange_rate' => 1, 'status' => 'draft',
        ];

        $this->actingAs($admin)->post('/jobs', $payload(['etd' => '2026-10-10', 'eta' => '2026-10-05']))->assertSessionHasErrors('eta');

        $this->actingAs($admin)->post('/jobs', $payload(['etd' => '2026-10-10', 'eta' => '2026-10-14', 'cut_off_on' => '2026-10-08']))->assertSessionHasNoErrors();
        $job = Job::latest('id')->firstOrFail();
        $this->assertSame('2026-10-14', $job->eta->toDateString());
        $this->actingAs($admin)->get("/jobs/{$job->id}")->assertOk()->assertSee('Due to arrive (ETA)');
    }

    // ------------------------------------------------------------------------------------------------ B-12 credit control and KYC

    /** A fresh draft domestic job for a customer who is over their credit limit. */
    private function jobForOverLimitCustomer(): Job
    {
        $customer = Customer::firstOrFail();
        $customer->forceFill(['credit_limit' => 100, 'kyc_verified_on' => null])->save();
        $template = Job::firstOrFail();
        \App\Models\Invoice::create([
            'invoice_no' => 'T/CR/' . random_int(100, 999), 'billing_entity_id' => $template->billing_entity_id, 'job_id' => $template->id, 'customer_id' => $customer->id,
            'type' => 'tax', 'invoice_date' => now()->subDays(5), 'due_date' => now()->addDays(20), 'grand_total' => 5000, 'grand_total_inr' => 5000, 'paid_amount' => 0,
            'status' => 'issued', 'exchange_rate' => 1, 'is_export' => false, 'is_lut' => false, 'is_zero_rated' => false,
        ]);

        $this->actingAs($this->user())->post('/jobs', [
            'job_date' => now()->toDateString(), 'financial_year_id' => FinancialYear::where('is_current', true)->value('id'),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'), 'shipment_type' => 'domestic', 'operation_type' => 'road',
            'customer_id' => $customer->id, 'quotation_id' => $this->approvedQuotationId($customer->id, 'road', 'domestic'), 'weight_type' => 'KGS', 'exchange_rate' => 1, 'status' => 'draft',
        ])->assertSessionHasNoErrors();

        return Job::latest('id')->firstOrFail();
    }

    public function test_with_credit_control_off_an_over_limit_job_is_only_warned_about(): void
    {
        $job = $this->jobForOverLimitCustomer();

        $this->actingAs($this->user('road.admin@example.com'))->patch("/jobs/{$job->id}/status", ['status' => 'confirmed'])->assertSessionHas('warning');

        $this->assertSame('confirmed', $job->fresh()->status);
    }

    public function test_with_credit_control_on_only_someone_who_can_finalise_billing_may_confirm_and_must_say_why(): void
    {
        \App\Models\Setting::put('credit.enforce', true, 'credit control');
        $job = $this->jobForOverLimitCustomer();

        // Operation cannot approve it.
        $this->actingAs($this->user('road.admin@example.com'))->patch("/jobs/{$job->id}/status", ['status' => 'confirmed'])->assertSessionHas('error');
        $this->assertSame('draft', $job->fresh()->status);

        // An approver needs a reason of substance.
        $admin = $this->user();
        $this->actingAs($admin)->patch("/jobs/{$job->id}/status", ['status' => 'confirmed'])->assertSessionHas('error');
        $this->actingAs($admin)->patch("/jobs/{$job->id}/status", ['status' => 'confirmed', 'credit_override_reason' => 'too short'])->assertSessionHas('error');
        $this->assertSame('draft', $job->fresh()->status);

        $this->actingAs($admin)->patch("/jobs/{$job->id}/status", ['status' => 'confirmed', 'credit_override_reason' => 'Customer paying 3,00,000 on Friday, agreed by phone'])->assertSessionHas('success');

        $job->refresh();
        $this->assertSame('confirmed', $job->status);
        $this->assertSame($admin->id, $job->credit_override_by);
        $this->assertStringContainsString('paying 3,00,000', $job->credit_override_reason);
        $this->assertStringContainsString('Credit override', $job->statusHistory()->where('to_status', 'confirmed')->first()->reason);
    }

    public function test_the_job_page_explains_the_hold_and_offers_the_override_only_to_an_approver(): void
    {
        \App\Models\Setting::put('credit.enforce', true, 'credit control');
        $job = $this->jobForOverLimitCustomer();

        $this->actingAs($this->user())->get("/jobs/{$job->id}")->assertOk()->assertSee('Held for approval')->assertSee('credit_override_reason');
        $this->actingAs($this->user('road.admin@example.com'))->get("/jobs/{$job->id}")->assertOk()->assertSee('Held for approval')->assertSee('Finance or Admin must confirm')->assertDontSee('credit_override_reason');
    }

    public function test_kyc_can_hold_a_job_until_staff_record_that_the_customer_was_verified(): void
    {
        \App\Models\Setting::put('credit.enforce', true, 'credit control');
        \App\Models\Setting::put('credit.require_kyc', true, 'credit control');

        // A customer with no credit problem at all, only unverified.
        $customer = Customer::firstOrFail();
        $customer->forceFill(['credit_limit' => 0, 'kyc_verified_on' => null, 'pan' => null])->save();
        \App\Models\Invoice::query()->delete();
        $this->actingAs($this->user())->post('/jobs', [
            'job_date' => now()->toDateString(), 'financial_year_id' => FinancialYear::where('is_current', true)->value('id'),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'), 'shipment_type' => 'domestic', 'operation_type' => 'road',
            'customer_id' => $customer->id, 'quotation_id' => $this->approvedQuotationId($customer->id, 'road', 'domestic'), 'weight_type' => 'KGS', 'exchange_rate' => 1, 'status' => 'draft',
        ]);
        $job = Job::latest('id')->firstOrFail();

        $this->actingAs($this->user('road.admin@example.com'))->patch("/jobs/{$job->id}/status", ['status' => 'confirmed'])->assertSessionHas('error');
        $this->assertContains('PAN', $customer->fresh()->kycGaps());

        $customer->forceFill(['kyc_verified_on' => now()->toDateString()])->save();
        $this->actingAs($this->user('road.admin@example.com'))->patch("/jobs/{$job->id}/status", ['status' => 'confirmed'])->assertSessionHas('success');
        $this->assertSame('confirmed', $job->fresh()->status);
    }

    public function test_the_credit_settings_and_the_kyc_field_are_on_their_screens(): void
    {
        $this->actingAs($this->user())->get('/settings')->assertOk()->assertSee('Hold a job for approval')->assertSee('KYC-verified');
        $this->actingAs($this->user())->get('/masters/customers/' . Customer::firstOrFail()->id . '/edit')->assertOk()->assertSee('KYC verified on');
    }
}
