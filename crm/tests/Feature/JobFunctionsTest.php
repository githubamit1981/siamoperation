<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\CostSheet;
use App\Models\Customer;
use App\Models\DetentionRule;
use App\Models\FinancialYear;
use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\JobNote;
use App\Models\JobVehicle;
use App\Models\Quotation;
use App\Models\SavedFilter;
use App\Models\Setting;
use App\Models\TradeLane;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Billing\BillingGate;
use App\Services\Billing\InvoiceBuilder;
use App\Services\Detention\DetentionCalculator;
use App\Services\Jobs\JobClosure;
use App\Services\Jobs\MilestoneService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Day-to-day job functions: the closure checklist, shipper invoice numbers, notes, cloning,
 * the credit-days warning, dated detention rates, status roll-up and saved filters.
 */
class JobFunctionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        // The demo jobs are flagged as needing certificates; these tests are about other rules, so start from none.
        Job::query()->update(['coo_required' => false, 'fumigation_required' => false, 'phyto_required' => false]);
    }

    private function user(string $email = 'admin@example.com'): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function book(string $type = 'domestic', array $overrides = []): Job
    {
        $this->actingAs($this->user())->post('/jobs', $this->payload($type, $overrides))->assertSessionHasNoErrors();

        return Job::latest('id')->firstOrFail();
    }

    private function payload(string $type = 'domestic', array $overrides = []): array
    {
        $payload = array_merge([
            'job_date' => now()->toDateString(),
            'financial_year_id' => FinancialYear::where('is_current', true)->value('id'),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'),
            'shipment_type' => $type,
            'operation_type' => 'road',
            'customer_id' => Customer::value('id'),
            'weight_type' => 'KGS',
            'exchange_rate' => 1,
            'status' => 'draft',
        ], $overrides);
        $payload['quotation_id'] ??= $this->approvedQuotationId($payload['customer_id'], $payload['operation_type'], $payload['shipment_type']);

        return $payload;
    }

    /** A seeded job that has a cost sheet, with everything the closure checklist asks for in place. */
    private function readyToCloseJob(): Job
    {
        $admin = $this->user();
        $job = CostSheet::firstOrFail()->job;

        foreach (app(BillingGate::class)->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create(['document_type_id' => $type->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
        }

        $job->vehicles()->update(['status' => 'delivered']);
        $job->expenses()->update(['status' => 'approved']);

        $builder = app(InvoiceBuilder::class);
        $builder->issue($builder->draftFromJob($job->fresh(), $admin->id), $admin->id);

        return $job->fresh();
    }

    // ------------------------------------------------------------------ closure checklist

    public function test_closing_is_blocked_while_items_are_open(): void
    {
        $job = Job::firstOrFail();

        $this->actingAs($this->user())
            ->patch("/jobs/{$job->id}/status", ['status' => 'closed', 'reason' => 'done'])
            ->assertSessionHas('error');

        $this->assertNotSame('closed', $job->fresh()->status);
        $this->assertStringContainsString('cannot be closed yet', session('error'));
    }

    public function test_a_short_override_reason_is_not_enough(): void
    {
        $job = Job::firstOrFail();

        $this->actingAs($this->user())
            ->patch("/jobs/{$job->id}/status", ['status' => 'closed', 'override_reason' => 'ok'])
            ->assertSessionHas('error');

        $this->assertNotSame('closed', $job->fresh()->status);
    }

    public function test_a_written_override_closes_the_job_and_is_recorded(): void
    {
        $job = Job::firstOrFail();

        $this->actingAs($this->user())
            ->patch("/jobs/{$job->id}/status", ['status' => 'closed', 'override_reason' => 'Customer paid outside the system.'])
            ->assertSessionHas('success');

        $this->assertSame('closed', $job->fresh()->status);

        $reason = $job->statusHistory()->first()->reason;
        $this->assertStringContainsString('Closed with open items', $reason);
        $this->assertStringContainsString('Customer paid outside the system.', $reason);
    }

    public function test_a_job_that_clears_every_check_closes_without_an_override(): void
    {
        $job = $this->readyToCloseJob();

        $check = app(JobClosure::class)->check($job);
        $this->assertTrue($check['ok'], 'open: ' . implode('; ', $check['open']));

        $this->actingAs($this->user())
            ->patch("/jobs/{$job->id}/status", ['status' => 'closed', 'reason' => 'All complete'])
            ->assertSessionHas('success');

        $this->assertSame('closed', $job->fresh()->status);
        $this->assertStringNotContainsString('open items', (string) $job->statusHistory()->first()->reason);
    }

    public function test_operation_closes_a_job_that_clears_every_check(): void
    {
        $job = $this->readyToCloseJob();
        $operation = $this->user("{$job->operation_type}.admin@example.com");

        $this->actingAs($operation)
            ->patch("/jobs/{$job->id}/status", ['status' => 'closed', 'reason' => 'All complete'])
            ->assertSessionHas('success');

        $this->assertSame('closed', $job->fresh()->status);
        $this->assertSame($operation->id, $job->fresh()->closed_by);
    }

    public function test_operation_cannot_close_past_open_items_even_with_a_reason(): void
    {
        $job = Job::firstOrFail();

        $this->actingAs($this->user("{$job->operation_type}.admin@example.com"))
            ->patch("/jobs/{$job->id}/status", ['status' => 'closed', 'override_reason' => 'Customer paid outside the system.'])
            ->assertSessionHas('error');

        $this->assertNotSame('closed', $job->fresh()->status);
        $this->assertStringContainsString('ask Admin', session('error'));
    }

    public function test_finance_cannot_close_a_job_but_can_still_cancel_one(): void
    {
        $job = $this->readyToCloseJob();
        $finance = $this->user('finance@example.com');

        $this->actingAs($finance)->patch("/jobs/{$job->id}/status", ['status' => 'closed', 'reason' => 'done'])->assertForbidden();
        $this->assertNotSame('closed', $job->fresh()->status);

        $this->actingAs($finance)->patch("/jobs/{$job->id}/status", ['status' => 'cancelled', 'reason' => 'Booked in error'])->assertSessionHas('success');
        $this->assertSame('cancelled', $job->fresh()->status);
    }

    public function test_the_close_button_shows_on_a_billed_job_for_those_who_may_close(): void
    {
        $job = $this->readyToCloseJob();
        $job->forceFill(['status' => 'billed'])->save();

        $this->actingAs($this->user())->get("/jobs/{$job->id}")->assertOk()->assertSee('id="close-job"', false)->assertSee('Close job');
        $this->actingAs($this->user('finance@example.com'))->get("/jobs/{$job->id}")->assertOk()->assertDontSee('id="close-job"', false);
    }

    public function test_a_billed_job_opens_on_sell_for_admin_and_on_costs_for_operation(): void
    {
        $job = $this->readyToCloseJob();
        $job->forceFill(['status' => 'billed'])->save();

        $this->actingAs($this->user())->get("/jobs/{$job->id}")->assertOk()
            ->assertSee('class="tab-pane fade show active" id="tab-money"', false);
        $this->actingAs($this->user("{$job->operation_type}.admin@example.com"))->get("/jobs/{$job->id}")->assertOk()
            ->assertSee('class="tab-pane fade show active" id="tab-costs"', false);
    }

    public function test_a_job_offers_only_the_emails_that_fit_its_stage(): void
    {
        $job = Job::firstOrFail();
        $composer = app(\App\Services\Mail\MailComposer::class);

        $job->status = 'in_transit';
        $moving = array_keys($composer->options('job', $job));
        $this->assertContains('shipment.delayed', $moving);
        $this->assertNotContains('shipment.delivered', $moving);
        $this->assertNotContains('job.cancelled', $moving);

        $job->status = 'billed';
        $billed = array_keys($composer->options('job', $job));
        $this->assertContains('shipment.delivered', $billed);
        $this->assertNotContains('shipment.delayed', $billed);
    }

    public function test_job_details_leave_out_what_does_not_apply_to_a_road_export(): void
    {
        $job = Job::where('operation_type', 'road')->where('shipment_type', 'export')->first() ?? $this->book('export');

        $this->actingAs($this->user())->get("/jobs/{$job->id}")->assertOk()
            ->assertDontSee('Vessel / voyage')->assertDontSee('MAWB')->assertDontSee('Bill of Entry')
            ->assertSee('Shipping Bill');
    }

    public function test_every_unfinished_item_is_named(): void
    {
        $job = CostSheet::firstOrFail()->job;
        $job->vehicles()->update(['status' => 'in_transit']);
        $job->expenses()->first()->update(['status' => 'submitted']);

        $open = app(JobClosure::class)->check($job->fresh())['open'];

        $this->assertContains('Every vehicle delivered', $open);
        $this->assertContains('Tax invoice issued', $open);
        $this->assertContains('All expenses approved or rejected', $open);
    }

    public function test_the_checklist_is_shown_on_the_job_page(): void
    {
        $job = Job::firstOrFail();

        $this->actingAs($this->user())->get("/jobs/{$job->id}")
            ->assertOk()
            ->assertSee('Closure checklist')
            ->assertSee('Original documents received')
            ->assertSee('Override reason');
    }

    public function test_cancelling_a_job_does_not_need_the_checklist(): void
    {
        $job = Job::firstOrFail();

        $this->actingAs($this->user())
            ->patch("/jobs/{$job->id}/status", ['status' => 'cancelled', 'reason' => 'Customer withdrew'])
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $job->fresh()->status);
    }

    // ------------------------------------------------------------------ billing documents by shipment type

    public function test_a_domestic_job_is_not_asked_for_border_documents(): void
    {
        $domestic = $this->book('domestic');

        $missing = collect(app(BillingGate::class)->check($domestic)['missing'])->pluck('name');

        $this->assertContains('Receiving Challan', $missing);
        $this->assertContains('Transporter / Vendor Bill', $missing);
        $this->assertNotContains('Kalitala Parking Slip', $missing);
        $this->assertNotContains('CWC Parking Slip', $missing);
        $this->assertNotContains('Cargo Manifest', $missing);
    }

    public function test_an_export_job_still_needs_all_five_originals(): void
    {
        $export = $this->book('export');

        $this->assertCount(5, app(BillingGate::class)->check($export)['missing']);
    }

    // ------------------------------------------------------------------ shipper invoice numbers

    public function test_shipper_invoice_numbers_can_be_added_and_print_on_the_cover_sheet(): void
    {
        $job = $this->book('export');

        $this->actingAs($this->user())->post("/jobs/{$job->id}/shipper-invoices", [
            'type' => 'commercial', 'invoice_no' => 'KOL/BD-002/26-27', 'invoice_date' => '2026-06-14', 'value' => 1500.5,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('job_invoices', ['job_id' => $job->id, 'invoice_no' => 'KOL/BD-002/26-27', 'type' => 'commercial']);

        $this->actingAs($this->user())->get("/jobs/{$job->id}/cover-sheet")->assertOk()->assertSee('KOL/BD-002/26-27');
        $this->actingAs($this->user())->get("/jobs/{$job->id}")->assertOk()->assertSee('Shipper invoices')->assertSee('KOL/BD-002/26-27');
    }

    public function test_the_same_invoice_number_is_not_recorded_twice_on_a_job(): void
    {
        $job = $this->book('export');
        $payload = ['type' => 'commercial', 'invoice_no' => 'INV-7'];

        $this->actingAs($this->user())->post("/jobs/{$job->id}/shipper-invoices", $payload)->assertSessionHas('success');
        $this->actingAs($this->user())->post("/jobs/{$job->id}/shipper-invoices", $payload)->assertSessionHas('error');

        $this->assertSame(1, $job->jobInvoices()->count());
    }

    public function test_a_shipper_invoice_reference_can_be_removed_but_not_on_a_closed_job(): void
    {
        $job = $this->book('export');
        $ref = $job->jobInvoices()->create(['type' => 'tax', 'invoice_no' => 'T-1']);

        $this->actingAs($this->user())->delete("/shipper-invoices/{$ref->id}")->assertSessionHas('success');
        $this->assertSame(0, $job->jobInvoices()->count());

        $ref = $job->jobInvoices()->create(['type' => 'tax', 'invoice_no' => 'T-2']);
        $job->forceFill(['status' => 'closed'])->save();

        $this->actingAs($this->user())->delete("/shipper-invoices/{$ref->id}")->assertForbidden();
    }

    public function test_a_shipper_invoice_needs_a_number_and_a_valid_type(): void
    {
        $job = $this->book('export');

        $this->actingAs($this->user())->post("/jobs/{$job->id}/shipper-invoices", ['type' => 'commercial', 'invoice_no' => ''])
            ->assertSessionHasErrors('invoice_no');
        $this->actingAs($this->user())->post("/jobs/{$job->id}/shipper-invoices", ['type' => 'bogus', 'invoice_no' => 'X'])
            ->assertSessionHasErrors('type');
    }

    // ------------------------------------------------------------------ notes

    public function test_a_note_can_be_added_and_is_shown_on_the_job(): void
    {
        $job = $this->book('domestic');

        $this->actingAs($this->user())->post("/jobs/{$job->id}/notes", ['body' => 'Driver asked for a day to unload.'])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('job_notes', ['job_id' => $job->id, 'body' => 'Driver asked for a day to unload.', 'is_internal' => 1]);

        $this->actingAs($this->user())->get("/jobs/{$job->id}")->assertOk()->assertSee('Driver asked for a day to unload.');
    }

    public function test_an_empty_note_is_rejected(): void
    {
        $job = $this->book('domestic');

        $this->actingAs($this->user())->post("/jobs/{$job->id}/notes", ['body' => ''])->assertSessionHasErrors('body');
    }

    public function test_only_the_author_or_someone_who_can_finalise_removes_a_note(): void
    {
        $job = $this->book('domestic');
        $operation = $this->user('road.admin@example.com');

        $mine = JobNote::create(['job_id' => $job->id, 'body' => 'From operations', 'created_by' => $operation->id]);
        $theirs = JobNote::create(['job_id' => $job->id, 'body' => 'From admin', 'created_by' => $this->user()->id]);

        $this->actingAs($operation)->delete("/job-notes/{$theirs->id}")->assertForbidden();
        $this->assertNotNull(JobNote::find($theirs->id));

        $this->actingAs($operation)->delete("/job-notes/{$mine->id}")->assertSessionHas('success');
        $this->assertNull(JobNote::find($mine->id));

        $this->actingAs($this->user())->delete("/job-notes/{$theirs->id}")->assertSessionHas('success');
    }

    // ------------------------------------------------------------------ clone

    public function test_a_job_can_be_cloned_into_a_fresh_draft(): void
    {
        $lane = TradeLane::where('code', 'IN-BD-ROAD-EXP')->firstOrFail();
        $original = $this->book('export', ['trade_lane_id' => $lane->id]);
        // A road job's cargo and customs arrive from its LR, not the job form.
        $original->update(['item_details' => 'BLACK GRAM', 'no_of_packages' => 40, 'sb_no' => '4120818', 'status' => 'confirmed']);
        $original->vehicles()->create(['vehicle_no' => 'WB25F7019', 'weight_type' => 'MTS', 'status' => 'planned']);
        $original->jobInvoices()->create(['type' => 'commercial', 'invoice_no' => 'OLD-1']);

        $jobs = Job::count();

        // Cloning opens the new-job form filled from the original; nothing is saved until a quotation is chosen.
        $this->actingAs($this->user())->post("/jobs/{$original->id}/clone")
            ->assertRedirect(route('jobs.create', ['clone_of' => $original->id]));
        $this->assertSame($jobs, Job::count());

        $copy = $this->actingAs($this->user())->get(route('jobs.create', ['clone_of' => $original->id]))->assertOk()->viewData('job');

        $this->assertFalse($copy->exists);
        $this->assertSame('draft', $copy->status);
        $this->assertSame($original->customer_id, $copy->customer_id);
        $this->assertSame($lane->id, $copy->trade_lane_id);
        $this->assertSame('BLACK GRAM', $copy->item_details);
        $this->assertNull($copy->sb_no, 'shipment references are not copied');
        $this->assertNull($copy->quotation_id, 'the copy needs its own quotation');
        $this->assertStringContainsString($original->job_no, $copy->remarks);
    }

    public function test_a_repeat_job_takes_the_next_number_in_the_same_series(): void
    {
        $original = $this->book('domestic');
        $copy = $this->book('domestic', ['customer_id' => $original->customer_id]);

        $this->assertStringStartsWith('SLRD', $copy->job_no);
        $this->assertGreaterThan((int) substr(strrchr($original->job_no, '/'), 1), (int) substr(strrchr($copy->job_no, '/'), 1));
    }

    // ------------------------------------------------------------------ quotation required

    public function test_a_job_cannot_be_created_without_a_quotation(): void
    {
        $jobs = Job::count();

        $this->actingAs($this->user())->post('/jobs', $this->payload('export', ['quotation_id' => '']))->assertSessionHasErrors('quotation_id');

        $this->assertSame($jobs, Job::count());
    }

    public function test_a_job_needs_an_approved_quotation_given_to_the_same_customer(): void
    {
        $customer = Customer::firstOrFail();
        $other = Customer::whereKeyNot($customer->id)->firstOrFail();
        $jobs = Job::count();

        $draft = $this->approvedQuotationId($customer->id);
        Quotation::whereKey($draft)->update(['status' => 'sent']);
        $this->actingAs($this->user())->post('/jobs', $this->payload('export', ['customer_id' => $customer->id, 'quotation_id' => $draft]))->assertSessionHasErrors('quotation_id');

        $theirs = $this->approvedQuotationId($other->id);
        $this->actingAs($this->user())->post('/jobs', $this->payload('export', ['customer_id' => $customer->id, 'quotation_id' => $theirs]))->assertSessionHasErrors('quotation_id');

        $purchase = $this->approvedQuotationId($customer->id);
        Quotation::whereKey($purchase)->update(['direction' => 'purchase']);
        $this->actingAs($this->user())->post('/jobs', $this->payload('export', ['customer_id' => $customer->id, 'quotation_id' => $purchase]))->assertSessionHasErrors('quotation_id');

        $this->assertSame($jobs, Job::count());
    }

    public function test_booking_a_job_converts_its_quotation_so_it_cannot_be_booked_twice(): void
    {
        $customer = Customer::firstOrFail();
        $quotationId = $this->approvedQuotationId($customer->id);

        $job = $this->book('export', ['customer_id' => $customer->id, 'quotation_id' => $quotationId]);

        $this->assertSame($quotationId, $job->quotation_id);
        $this->assertSame('converted', Quotation::find($quotationId)->status);

        $this->actingAs($this->user())->post('/jobs', $this->payload('export', ['customer_id' => $customer->id, 'quotation_id' => $quotationId]))
            ->assertSessionHasErrors('quotation_id');
    }

    public function test_what_the_quotation_settles_is_taken_from_it_not_from_the_posted_form(): void
    {
        $customer = Customer::firstOrFail();
        $quotationId = $this->approvedQuotationId($customer->id, 'road', 'import');

        // The form locks these fields; a post that changes them anyway still gets the quotation's values.
        $job = $this->book('export', ['customer_id' => $customer->id, 'quotation_id' => $quotationId, 'operation_type' => 'road', 'shipment_type' => 'domestic']);

        $this->assertSame('import', $job->shipment_type);
        $this->assertSame('road', $job->operation_type);
    }

    public function test_the_new_job_form_offers_approved_quotations_and_fills_from_the_one_chosen(): void
    {
        $customer = Customer::firstOrFail();
        $approved = $this->approvedQuotationId($customer->id, 'road', 'import');
        $converted = $this->approvedQuotationId($customer->id);
        Quotation::whereKey($converted)->update(['status' => 'converted']);

        $response = $this->actingAs($this->user())->get(route('jobs.create', ['quotation' => $approved]))->assertOk();

        $this->assertEqualsCanonicalizing([$approved], $response->viewData('quotations')->pluck('id')->intersect([$approved, $converted])->values()->all());
        $this->assertSame($approved, $response->viewData('job')->quotation_id);
        $this->assertSame($customer->id, $response->viewData('job')->customer_id);
        $this->assertSame('import', $response->viewData('job')->shipment_type);
    }

    public function test_a_user_who_cannot_create_jobs_cannot_clone(): void
    {
        $job = Job::firstOrFail();
        $viewer = $this->user('road.admin@example.com');
        $viewer->role->permissions()->detach(\App\Models\Permission::where('name', 'jobs.create')->value('id'));

        $this->actingAs($viewer->fresh())->post("/jobs/{$job->id}/clone")->assertForbidden();
    }

    // ------------------------------------------------------------------ credit days

    public function test_confirming_a_job_warns_when_the_customer_has_overdue_invoices(): void
    {
        $admin = $this->user();
        $job = $this->readyToCloseJob();
        $overdue = $job->invoices()->firstOrFail();
        $overdue->update(['due_date' => now()->subDays(20)]);

        $newJob = $this->book('export', ['customer_id' => $job->customer_id]);

        $this->actingAs($admin)->patch("/jobs/{$newJob->id}/status", ['status' => 'confirmed'])
            ->assertSessionHas('warning');

        $this->assertStringContainsString('overdue invoice', session('warning'));
        $this->assertStringContainsString($job->customer->name, session('warning'));
        $this->assertSame('confirmed', $newJob->fresh()->status, 'a credit warning never blocks the job');
    }

    public function test_no_overdue_warning_for_a_customer_who_is_up_to_date(): void
    {
        $job = $this->book('export');

        $this->actingAs($this->user())->patch("/jobs/{$job->id}/status", ['status' => 'confirmed'])
            ->assertSessionMissing('warning');
    }

    // ------------------------------------------------------------------ dated detention rates

    public function test_a_rate_card_is_chosen_by_the_day_the_clock_started(): void
    {
        $vehicle = JobVehicle::firstOrFail();
        $vendor = Vendor::where('is_transporter', true)->firstOrFail();
        $vehicle->forceFill(['transporter_id' => $vendor->id])->save();

        $newer = DetentionRule::create([
            'name' => 'New contract', 'side' => DetentionRule::SIDE_PAYABLE, 'vendor_id' => $vendor->id,
            'free_days' => 1, 'slab1_days' => 0, 'slab1_rate_per_day' => 1200, 'slab2_rate_per_day' => 1200,
            'effective_from' => '2026-06-10', 'is_active' => true,
        ]);

        $calc = app(DetentionCalculator::class);

        $before = $calc->resolveRule($vehicle->fresh(), DetentionRule::SIDE_PAYABLE, Carbon::parse('2026-06-01'));
        $after = $calc->resolveRule($vehicle->fresh(), DetentionRule::SIDE_PAYABLE, Carbon::parse('2026-06-20'));

        $this->assertNotSame($newer->id, $before->id, 'a truck that moved before the contract began keeps the old card');
        $this->assertSame($newer->id, $after->id);
    }

    // ------------------------------------------------------------------ job status follows the trucks

    private function bookedTruck(): JobVehicle
    {
        $job = $this->book('domestic');
        $this->actingAs($this->user())->patch("/jobs/{$job->id}/status", ['status' => 'confirmed']);
        $this->actingAs($this->user())->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => 'WB33F1743', 'weight_type' => 'KGS', 'status' => 'planned']);

        return $job->vehicles()->firstOrFail();
    }

    private function record(JobVehicle $vehicle, string $code): void
    {
        $milestone = JobMilestone::where('job_vehicle_id', $vehicle->id)->where('code', $code)->firstOrFail();
        app(MilestoneService::class)->complete($milestone, now()->subDay()->toDateString());
    }

    public function test_the_job_moves_to_in_transit_and_delivered_as_its_trucks_do(): void
    {
        $truck = $this->bookedTruck();
        $job = $truck->job;

        $this->assertSame('confirmed', $job->fresh()->status);

        $this->record($truck, 'release');
        $this->assertSame('in_transit', $job->fresh()->status);

        $this->record($truck, 'unloading');

        // Delivered, and then straight on to waiting for papers or ready to bill, according to the originals in hand.
        $this->assertContains($job->fresh()->status, ['docs_pending', 'billing_pending']);
        $this->assertContains('delivered', $job->statusHistory()->pluck('to_status')->all());

        $reasons = $job->statusHistory()->pluck('reason')->implode(' | ');
        $this->assertStringContainsString('Automatic', $reasons);
    }

    public function test_the_job_waits_until_every_truck_is_delivered(): void
    {
        $truck = $this->bookedTruck();
        $job = $truck->job;
        $this->actingAs($this->user())->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => 'WB11D0397', 'weight_type' => 'KGS', 'status' => 'planned']);

        $this->record($truck, 'release');
        $this->record($truck, 'unloading');

        $this->assertSame('in_transit', $job->fresh()->status, 'one truck is still to arrive');
    }

    public function test_automatic_status_can_be_switched_off(): void
    {
        Setting::put('jobs.auto_status', false);

        $truck = $this->bookedTruck();
        $this->record($truck, 'release');
        $this->record($truck, 'unloading');

        $this->assertSame('confirmed', $truck->job->fresh()->status);
    }

    public function test_a_closed_job_is_never_moved_automatically(): void
    {
        $truck = $this->bookedTruck();
        $truck->job->forceFill(['status' => 'closed'])->save();

        $this->record($truck, 'release');

        $this->assertSame('closed', $truck->job->fresh()->status);
    }

    // ------------------------------------------------------------------ register filters and saved filters

    public function test_the_register_filters_by_customer_lane_and_period(): void
    {
        $lane = TradeLane::where('code', 'IN-BD-ROAD-EXP')->firstOrFail();
        $other = Customer::where('id', '!=', Customer::value('id'))->firstOrFail();
        $a = $this->book('export', ['trade_lane_id' => $lane->id, 'job_date' => '2026-05-10']);
        $b = $this->book('export', ['customer_id' => $other->id, 'job_date' => '2026-07-10']);

        $admin = $this->user();

        // Read the result set itself: the page also echoes the "job created" flash message.
        $shown = fn (string $query) => $this->actingAs($admin)->get('/jobs?' . $query)->viewData('jobs')->pluck('id')->all();

        $this->assertSame([$a->id], $shown('trade_lane_id=' . $lane->id . '&from=2026-05-01&to=2026-05-31'));
        // The seeded demo data also has jobs for this customer, so check membership rather than equality.
        $byCustomer = $shown('customer_id=' . $other->id);
        $this->assertContains($b->id, $byCustomer);
        $this->assertNotContains($a->id, $byCustomer);

        $this->assertContains($b->id, $shown('from=2026-07-01'));
        $this->assertNotContains($a->id, $shown('from=2026-07-01'));
        $this->assertNotContains($b->id, $shown('to=2026-06-30'));
    }

    public function test_a_filter_can_be_saved_applied_and_removed(): void
    {
        $admin = $this->user();

        $this->actingAs($admin)->post('/saved-filters', [
            'area' => 'jobs', 'name' => 'Open Bangladesh road',
            'filters' => ['status' => 'open', 'mode' => 'road', 'page' => '3', 'per_page' => '50'],
        ])->assertRedirect();

        $saved = SavedFilter::where('name', 'Open Bangladesh road')->firstOrFail();
        $this->assertSame(['status' => 'open', 'mode' => 'road'], $saved->query, 'page and page size are not saved');

        $this->actingAs($admin)->get('/jobs')->assertOk()->assertSee('Open Bangladesh road');

        $this->actingAs($admin)->delete("/saved-filters/{$saved->id}")->assertSessionHas('success');
        $this->assertNull(SavedFilter::find($saved->id));
    }

    public function test_saved_filters_are_private_to_their_owner(): void
    {
        $saved = SavedFilter::create(['user_id' => $this->user()->id, 'area' => 'jobs', 'name' => 'Mine', 'query' => ['status' => 'open']]);
        $other = $this->user('finance@example.com');

        $this->actingAs($other)->get('/jobs')->assertOk()->assertDontSee('Mine');
        $this->actingAs($other)->delete("/saved-filters/{$saved->id}")->assertForbidden();
        $this->assertNotNull(SavedFilter::find($saved->id));
    }

    public function test_an_empty_or_unknown_filter_is_not_saved(): void
    {
        $admin = $this->user();

        $this->actingAs($admin)->post('/saved-filters', ['area' => 'jobs', 'name' => 'Nothing', 'filters' => []])
            ->assertSessionHas('error');
        $this->actingAs($admin)->post('/saved-filters', ['area' => 'passwords', 'name' => 'X', 'filters' => ['a' => 'b']])
            ->assertSessionHasErrors('area');

        $this->assertSame(0, SavedFilter::count());
    }
}
