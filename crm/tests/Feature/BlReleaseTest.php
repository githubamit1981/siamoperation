<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Job;
use App\Models\Setting;
use App\Support\ActionQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/** Bill of lading / airway bill: issued, released, surrendered, the payment hold, its override and the alerts. */
class BlReleaseTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    private function sea(string $type = 'export', array $extra = []): Job
    {
        return $this->makeJob('sea', $type, $extra + ['hbl_awb_cn_no' => 'HBL-001']);
    }

    private function unpaid(Job $job, int $amount = 5000): Invoice
    {
        return Invoice::create([
            'invoice_no' => 'T/BL/' . $job->id, 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id,
            'type' => 'tax', 'invoice_date' => now()->subDays(5), 'due_date' => now()->addDays(10), 'grand_total' => $amount, 'grand_total_inr' => $amount,
            'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1, 'is_export' => false, 'is_lut' => false, 'is_zero_rated' => false,
        ]);
    }

    public function test_a_bill_moves_through_issue_release_and_surrender_in_that_order_only(): void
    {
        $job = $this->sea('import');

        $this->post("/jobs/{$job->id}/bl/release")->assertSessionHas('error');
        $this->post("/jobs/{$job->id}/bl/surrender")->assertSessionHas('error');
        $this->post("/jobs/{$job->id}/bl/issue", ['type' => 'original', 'on' => now()->subDays(2)->toDateString()])->assertSessionHas('success');

        $job = $job->fresh();
        $this->assertSame('issued', $job->bl_status);
        $this->assertSame('original', $job->bl_type);
        $this->post("/jobs/{$job->id}/bl/issue", ['type' => 'original'])->assertSessionHas('error');

        $this->post("/jobs/{$job->id}/bl/release")->assertSessionHas('success');
        $job = $job->fresh();
        $this->assertSame('released', $job->bl_status);
        $this->assertSame($this->admin->id, $job->bl_released_by);
        $this->assertNotNull($job->bl_released_on);

        $this->post("/jobs/{$job->id}/bl/surrender")->assertSessionHas('success');
        $this->assertSame('surrendered', $job->fresh()->bl_status);
        $this->post("/jobs/{$job->id}/bl/surrender")->assertSessionHas('error');
    }

    public function test_issuing_needs_a_type_and_a_bill_number_and_a_date_not_in_the_future(): void
    {
        $noNumber = $this->makeJob('sea');
        $this->post("/jobs/{$noNumber->id}/bl/issue", ['type' => 'original'])->assertSessionHas('error');

        $job = $this->sea();
        $this->post("/jobs/{$job->id}/bl/issue", [])->assertSessionHas('error');
        $this->post("/jobs/{$job->id}/bl/issue", ['type' => 'nonsense'])->assertSessionHasErrors('type');
        $this->post("/jobs/{$job->id}/bl/issue", ['type' => 'telex', 'on' => now()->addDay()->toDateString()])->assertSessionHas('error');
        $this->assertSame('not_issued', $job->fresh()->bl_status);
    }

    public function test_a_road_job_has_no_bill_and_the_panel_is_not_shown(): void
    {
        $road = $this->makeJob('road', 'export', ['hbl_awb_cn_no' => 'X']);
        $this->post("/jobs/{$road->id}/bl/issue", ['type' => 'original'])->assertSessionHas('error');
        $this->get("/jobs/{$road->id}")->assertOk()->assertDontSee('Bill of lading / airway bill');
        $this->get('/jobs/' . $this->sea()->id)->assertOk()->assertSee('Bill of lading / airway bill')->assertSee('Mark issued');
    }

    public function test_the_hold_is_off_by_default_so_an_unpaid_job_releases_freely(): void
    {
        $job = $this->sea();
        $this->unpaid($job);
        $this->post("/jobs/{$job->id}/bl/issue", ['type' => 'original']);

        $this->post("/jobs/{$job->id}/bl/release")->assertSessionHas('success');
    }

    public function test_with_the_hold_on_an_unpaid_job_cannot_be_released_without_a_reason_from_billing_staff(): void
    {
        Setting::put('bl.hold_until_paid', true);
        $job = $this->sea();
        $invoice = $this->unpaid($job);
        $this->post("/jobs/{$job->id}/bl/issue", ['type' => 'original']);

        $this->get("/jobs/{$job->id}")->assertSee('Held for payment');
        $this->post("/jobs/{$job->id}/bl/release")->assertSessionHas('error');
        $this->post("/jobs/{$job->id}/bl/release", ['override_reason' => 'short'])->assertSessionHas('error');
        $this->assertSame('issued', $job->fresh()->bl_status);

        $this->post("/jobs/{$job->id}/bl/release", ['override_reason' => 'Customer confirmed payment by RTGS today'])->assertSessionHas('success');
        $job = $job->fresh();
        $this->assertSame('released', $job->bl_status);
        $this->assertSame('Customer confirmed payment by RTGS today', $job->bl_hold_override_reason);
        $this->get("/jobs/{$job->id}")->assertSee('Released while held for payment');

        $paid = $this->sea();
        $invoice = $this->unpaid($paid, 1000);
        $invoice->update(['paid_amount' => 1000, 'status' => 'paid']);
        $this->post("/jobs/{$paid->id}/bl/issue", ['type' => 'telex']);
        $this->post("/jobs/{$paid->id}/bl/release")->assertSessionHas('success');
        $this->assertNull($paid->fresh()->bl_hold_override_reason, 'no override was needed');
    }

    public function test_operation_staff_cannot_override_a_hold(): void
    {
        Setting::put('bl.hold_until_paid', true);
        $job = $this->sea();
        $this->unpaid($job);
        $this->post("/jobs/{$job->id}/bl/issue", ['type' => 'original']);

        $sea = $this->userNamed('sea.admin@example.com');
        $this->actingAs($sea)->post("/jobs/{$job->id}/bl/release", ['override_reason' => 'I say it is fine, honestly'])->assertSessionHas('error');
        $this->assertSame('issued', $job->fresh()->bl_status);
        $this->actingAs($sea)->get("/jobs/{$job->id}")->assertOk()->assertSee('Someone who can finalise billing');
    }

    public function test_a_user_scoped_to_another_mode_cannot_touch_the_bill(): void
    {
        $job = $this->sea();
        $road = $this->userNamed('road.admin@example.com');

        $this->actingAs($road)->post("/jobs/{$job->id}/bl/issue", ['type' => 'original'])->assertNotFound();
        $this->assertSame('not_issued', $job->fresh()->bl_status);
    }

    public function test_the_bell_flags_a_landed_import_whose_bill_is_not_surrendered_and_a_bill_left_unreleased(): void
    {
        $landed = $this->sea('import', ['discharge_on' => now()->subDays(2), 'bl_status' => 'released', 'bl_type' => 'original']);
        $stale = $this->sea('export', ['bl_status' => 'issued', 'bl_type' => 'original', 'bl_issued_on' => now()->subDays(5)]);
        $fresh = $this->sea('export', ['bl_status' => 'issued', 'bl_type' => 'original', 'bl_issued_on' => now()]);
        $surrendered = $this->sea('import', ['discharge_on' => now()->subDays(2), 'bl_status' => 'surrendered']);
        ActionQueue::forget($this->admin);

        $keys = collect(ActionQueue::for($this->admin))->keyBy('key');
        $this->assertSame(1, $keys['bl-surrender']['count']);
        $this->assertSame(1, $keys['bl-unreleased']['count']);

        $landed->update(['do_date' => now()]);
        ActionQueue::forget($this->admin);
        $this->assertArrayNotHasKey('bl-surrender', collect(ActionQueue::for($this->admin))->keyBy('key')->all(), 'once the delivery order is out the alert clears');
    }

    public function test_changes_are_audited(): void
    {
        $job = $this->sea();
        $this->post("/jobs/{$job->id}/bl/issue", ['type' => 'original']);

        $this->assertDatabaseHas('activity_logs', ['auditable_type' => Job::class, 'auditable_id' => $job->id, 'event' => 'updated']);
    }
}
