<?php

namespace Tests\Feature;

use App\Models\ChargeHead;
use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The job's cost plan: one row per cost as the vendor's bill shows it, booked with its vendor bill in one step. */
class CostPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Job $job;

    private Vendor $vendor;

    private ChargeHead $head;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');

        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->admin->forceFill(['must_change_password' => false])->save();

        $this->job = Job::firstOrFail();
        $this->vendor = Vendor::create(['code' => 'CPTEST', 'name' => 'Amit Clearing', 'is_active' => true]);
        $this->head = ChargeHead::where('is_active', true)->orderBy('id')->firstOrFail();
    }

    private function row(array $overrides = []): array
    {
        return array_merge([
            'charge_head_id' => $this->head->id,
            'vendor_id' => $this->vendor->id,
            'bill_no' => '1234',
            'bill_date' => today()->subDay()->toDateString(),
            'rate' => 100,
            'quantity' => 10,
            'gst_percent' => 18,
        ], $overrides);
    }

    private function add(array $overrides = [])
    {
        return $this->actingAs($this->admin)->post("/jobs/{$this->job->id}/cost-plan", $this->row($overrides));
    }

    public function test_a_row_with_a_bill_books_the_cost_and_its_vendor_bill(): void
    {
        $this->add()->assertRedirect()->assertSessionHasNoErrors();

        $expense = ExpenseEntry::where('job_id', $this->job->id)->latest('id')->firstOrFail();
        $this->assertEquals(1000, $expense->basic_amount);
        $this->assertEqualsWithDelta(18.0, (float) $expense->cgst_percent + (float) $expense->sgst_percent + (float) $expense->igst_percent, 0.001);
        $this->assertEquals(1180, $expense->total_amount);
        $this->assertFalse($expense->is_provisional);

        $bill = $expense->vendorBill;
        $this->assertNotNull($bill);
        $this->assertSame('1234', $bill->bill_no);
        $this->assertSame($this->job->id, $bill->job_id);
        $this->assertEquals(1180, $bill->total_amount);
        $this->assertEquals(1180, $bill->payable_amount);
        // No credit days on the vendor: 45 days.
        $this->assertSame(today()->subDay()->addDays(45)->toDateString(), $bill->due_date->toDateString());
    }

    public function test_the_total_is_rounded_to_the_rupee_and_the_difference_kept_as_round_off(): void
    {
        $this->add(['bill_no' => '1258', 'rate' => 50, 'quantity' => 5, 'gst_percent' => 9])->assertSessionHasNoErrors();

        $expense = ExpenseEntry::where('job_id', $this->job->id)->latest('id')->firstOrFail();
        $this->assertEquals(250, $expense->basic_amount);
        $this->assertEqualsWithDelta(22.50, (float) $expense->cgst_amount + (float) $expense->sgst_amount + (float) $expense->igst_amount, 0.001);
        $this->assertEqualsWithDelta(0.50, (float) $expense->round_off, 0.001);
        $this->assertEquals(273, $expense->total_amount);
        $this->assertEquals(273, $expense->vendorBill->total_amount);
        $this->assertEqualsWithDelta(0.50, (float) $expense->vendorBill->round_off, 0.001);
    }

    public function test_rows_with_the_same_vendor_and_bill_number_go_on_one_bill(): void
    {
        $this->add()->assertSessionHasNoErrors();
        $this->add(['rate' => 50, 'quantity' => 5, 'gst_percent' => 9])->assertSessionHasNoErrors();

        $bills = VendorBill::where('vendor_id', $this->vendor->id)->where('bill_no', '1234')->get();
        $this->assertCount(1, $bills);
        $this->assertEquals(1250, $bills->first()->basic_amount);
        $this->assertEquals(1180 + 273, $bills->first()->total_amount);
        $this->assertSame(2, $bills->first()->expenses()->count());
    }

    public function test_the_vendors_credit_days_set_the_payable_date(): void
    {
        $this->vendor->update(['payment_terms_days' => 30]);

        $this->add()->assertSessionHasNoErrors();

        $bill = VendorBill::where('bill_no', '1234')->firstOrFail();
        $this->assertSame(today()->subDay()->addDays(30)->toDateString(), $bill->due_date->toDateString());
    }

    public function test_a_payable_date_typed_on_the_row_is_kept(): void
    {
        $due = today()->addDays(10)->toDateString();

        $this->add(['due_date' => $due])->assertSessionHasNoErrors();

        $this->assertSame($due, VendorBill::where('bill_no', '1234')->firstOrFail()->due_date->toDateString());
    }

    public function test_gst_is_split_by_the_vendors_state(): void
    {
        $entity = $this->job->billingEntity ?? \App\Models\BillingEntity::where('is_active', true)->orderBy('id')->firstOrFail();
        $ours = $entity->gstStateCode() ?? '27';
        $entity->forceFill(['gstin' => $ours . 'AAAAA0000A1Z5', 'country_state_id' => null])->save();
        $this->job->forceFill(['billing_entity_id' => $entity->id])->save();

        // Same state: CGST and SGST at half each.
        $this->vendor->update(['gstin' => $ours . 'BBBBB1111B1Z5']);
        $this->add(['bill_no' => 'S-1'])->assertSessionHasNoErrors();
        $same = ExpenseEntry::latest('id')->firstOrFail();
        $this->assertEquals(9, $same->cgst_percent);
        $this->assertEquals(9, $same->sgst_percent);
        $this->assertEquals(0, $same->igst_percent);

        // Another state: IGST.
        $other = $ours === '29' ? '27' : '29';
        $this->vendor->update(['gstin' => $other . 'BBBBB1111B1Z5']);
        $this->add(['bill_no' => 'S-2'])->assertSessionHasNoErrors();
        $inter = ExpenseEntry::latest('id')->firstOrFail();
        $this->assertEquals(0, $inter->cgst_percent);
        $this->assertEquals(18, $inter->igst_percent);
        $this->assertEquals(180, $inter->igst_amount);
    }

    public function test_a_row_without_a_bill_is_planned_until_the_bill_is_added(): void
    {
        $this->add(['bill_no' => '', 'bill_date' => ''])->assertSessionHasNoErrors();

        $expense = ExpenseEntry::where('job_id', $this->job->id)->latest('id')->firstOrFail();
        $this->assertTrue($expense->is_provisional);
        $this->assertNull($expense->vendor_bill_id);

        $this->actingAs($this->admin)->put("/cost-plan/{$expense->id}", $this->row())->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertFalse($expense->is_provisional);
        $this->assertSame('1234', $expense->vendorBill->bill_no);
    }

    public function test_moving_a_row_off_its_bill_updates_the_bill_and_removes_an_empty_one(): void
    {
        $this->add()->assertSessionHasNoErrors();
        $this->add(['rate' => 50, 'quantity' => 5, 'gst_percent' => 9])->assertSessionHasNoErrors();
        $second = ExpenseEntry::latest('id')->firstOrFail();

        $this->actingAs($this->admin)->put("/cost-plan/{$second->id}", $this->row(['bill_no' => '1258', 'rate' => 50, 'quantity' => 5, 'gst_percent' => 9]))->assertSessionHasNoErrors();
        $this->assertEquals(1180, VendorBill::where('bill_no', '1234')->firstOrFail()->total_amount);
        $this->assertEquals(273, VendorBill::where('bill_no', '1258')->firstOrFail()->total_amount);

        // Deleting the only row on bill 1258 removes the bill.
        $this->actingAs($this->admin)->delete("/expenses/{$second->id}")->assertRedirect();
        $this->assertNull(VendorBill::where('bill_no', '1258')->first());
    }

    public function test_bad_rows_are_refused(): void
    {
        $this->add(['bill_date' => today()->addDay()->toDateString()])->assertSessionHasErrorsIn('costPlan', 'bill_date');
        $this->add(['gst_percent' => 7])->assertSessionHasErrorsIn('costPlan', 'gst_percent');
        $this->add(['vendor_id' => ''])->assertSessionHasErrorsIn('costPlan', 'vendor_id');
        $this->add(['bill_date' => ''])->assertSessionHasErrorsIn('costPlan', 'bill_date');

        $this->assertSame(0, ExpenseEntry::where('vendor_id', $this->vendor->id)->count());
    }

    public function test_a_bill_number_already_on_another_job_is_refused(): void
    {
        $other = Job::where('id', '!=', $this->job->id)->firstOrFail();
        VendorBill::create(['vendor_id' => $this->vendor->id, 'job_id' => $other->id, 'bill_no' => '1234', 'bill_date' => today()->toDateString(), 'status' => 'submitted']);

        $this->add()->assertSessionHasErrorsIn('costPlan', 'bill_no');
        $this->assertSame(0, ExpenseEntry::where('vendor_id', $this->vendor->id)->count());
    }

    public function test_a_bill_typed_on_the_vendor_bills_screen_keeps_its_amounts(): void
    {
        $typed = VendorBill::create(['vendor_id' => $this->vendor->id, 'job_id' => $this->job->id, 'bill_no' => '1234', 'bill_date' => today()->toDateString(),
            'basic_amount' => 5000, 'total_amount' => 5900, 'payable_amount' => 5900, 'status' => 'submitted']);

        $this->add()->assertSessionHasErrorsIn('costPlan', 'bill_no');
        $this->assertEquals(5900, $typed->fresh()->total_amount);

        // A cost linked to it there, then deleted, does not take the typed bill with it.
        $expense = ExpenseEntry::create(['job_id' => $this->job->id, 'vendor_id' => $this->vendor->id, 'vendor_bill_id' => $typed->id, 'quantity' => 1, 'rate' => 5000,
            'basic_amount' => 5000, 'total_amount' => 5000, 'total_amount_inr' => 5000, 'exchange_rate' => 1, 'status' => 'draft']);
        $this->actingAs($this->admin)->delete("/expenses/{$expense->id}")->assertRedirect();
        $this->assertNotNull($typed->fresh());
        $this->assertEquals(5900, $typed->fresh()->total_amount);
    }

    public function test_a_refused_row_comes_back_on_the_costs_tab_with_its_errors(): void
    {
        $this->actingAs($this->admin)->from("/jobs/{$this->job->id}")
            ->post("/jobs/{$this->job->id}/cost-plan", $this->row(['gst_percent' => 7, '_cost_plan_row' => 'new']))
            ->assertRedirect("/jobs/{$this->job->id}");

        $this->actingAs($this->admin)->get("/jobs/{$this->job->id}")->assertOk()
            ->assertSee('GST % must be one of')
            ->assertSee('tab-pane fade show active" id="tab-costs"', false);
    }

    public function test_a_row_with_a_bill_needs_its_scan_before_it_is_submitted(): void
    {
        $this->add()->assertSessionHasNoErrors();
        $expense = ExpenseEntry::latest('id')->firstOrFail();

        $this->actingAs($this->admin)->patch("/expenses/{$expense->id}/submit")->assertRedirect()->assertSessionHas('error');
        $this->assertSame('draft', $expense->fresh()->status);

        $this->actingAs($this->admin)->post("/expenses/{$expense->id}/attachments", ['files' => [UploadedFile::fake()->create('bill.pdf', 50, 'application/pdf')]])->assertRedirect();
        $this->actingAs($this->admin)->patch("/expenses/{$expense->id}/submit")->assertRedirect();
        $this->assertSame('submitted', $expense->fresh()->status);
    }

    public function test_a_planned_row_can_be_submitted_without_a_scan(): void
    {
        $this->add(['bill_no' => '', 'bill_date' => ''])->assertSessionHasNoErrors();
        $expense = ExpenseEntry::latest('id')->firstOrFail();

        $this->actingAs($this->admin)->patch("/expenses/{$expense->id}/submit")->assertRedirect();
        $this->assertSame('submitted', $expense->fresh()->status);
    }

    public function test_the_costs_tab_shows_the_cost_plan_and_it_exports(): void
    {
        $this->add()->assertSessionHasNoErrors();
        $this->add(['bill_no' => '', 'bill_date' => '', 'rate' => 50, 'quantity' => 5, 'gst_percent' => 9])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get("/jobs/{$this->job->id}")->assertOk()
            ->assertSee('Cost plan')->assertSee('1234')->assertSee('Amit Clearing')->assertSee('Awaiting bill');

        $file = $this->actingAs($this->admin)->get("/jobs/{$this->job->id}/cost-plan/export")->assertOk();
        $this->assertNotEmpty($file->streamedContent());
    }
}
