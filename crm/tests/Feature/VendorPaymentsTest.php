<?php

namespace Tests\Feature;

use App\Models\ChargeHead;
use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Paying vendors as a decision: a bill's status, Admin's approval, TDS kept as a rate on the bill, and the Pay vendors list. */
class VendorPaymentsTest extends TestCase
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
        $this->vendor = Vendor::create(['code' => 'VPTEST', 'name' => 'Ravi Transport', 'is_active' => true, 'tds_percent' => 2]);
        $this->head = ChargeHead::where('is_active', true)->orderBy('id')->firstOrFail();
    }

    private function finance(): User
    {
        return User::create([
            'name' => 'Finance Person', 'email' => uniqid('fin') . '@siamglobal.in', 'role_id' => Role::where('slug', Role::FINANCE)->value('id'),
            'password' => bcrypt('irrelevant'), 'is_active' => true, 'must_change_password' => false,
            'password_changed_at' => now(), 'email_verified_at' => now(),
        ]);
    }

    /** A cost on bill $billNo (basic 10,000 at 18%), with a scan unless told not to. */
    private function cost(string $billNo = 'RT/1', bool $scan = true, array $overrides = []): ExpenseEntry
    {
        $this->actingAs($this->admin)->post("/jobs/{$this->job->id}/cost-plan", array_merge([
            'charge_head_id' => $this->head->id, 'vendor_id' => $this->vendor->id, 'bill_no' => $billNo,
            'bill_date' => today()->subDays(10)->toDateString(), 'rate' => 10000, 'quantity' => 1, 'gst_percent' => 18,
            'attachments' => $scan ? [UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf')] : [],
        ], $overrides))->assertSessionHasNoErrors();

        return ExpenseEntry::where('job_id', $this->job->id)->latest('id')->firstOrFail();
    }

    private function approveCost(ExpenseEntry $expense): void
    {
        $this->actingAs($this->admin)->patch("/expenses/{$expense->id}/submit");
        $this->actingAs($this->admin)->patch("/expenses/{$expense->id}/approve");
        $this->assertSame('approved', $expense->fresh()->status);
    }

    public function test_a_cost_plan_bill_takes_the_vendors_tds_on_the_basic(): void
    {
        $bill = $this->cost()->vendorBill;

        $this->assertEquals(2, $bill->tds_percent);
        $this->assertEquals(200, $bill->tds_amount);
        $this->assertEquals(11800, $bill->total_amount);
        $this->assertEquals(11600, $bill->payable_amount);

        // A second row on the same bill: TDS follows the new basic.
        $this->cost('RT/1', true, ['rate' => 5000]);
        $bill->refresh();
        $this->assertEquals(300, $bill->tds_amount);
        $this->assertEquals(17700 - 300, $bill->payable_amount);
    }

    public function test_tds_can_be_changed_per_bill_or_switched_off_for_new_bills(): void
    {
        $bill = $this->cost()->vendorBill;

        $this->actingAs($this->admin)->patch("/vendor-bills/{$bill->id}/tds", ['tds_percent' => 0])->assertSessionHas('success');
        $bill->refresh();
        $this->assertEquals(0, $bill->tds_amount);
        $this->assertEquals(11800, $bill->payable_amount);

        $this->actingAs($this->admin)->patch("/vendor-bills/{$bill->id}/tds", ['tds_percent' => 1])->assertSessionHas('success');
        $this->assertEquals(100, $bill->fresh()->tds_amount);

        Setting::put('payables.auto_tds', false);
        $other = $this->cost('RT/2')->vendorBill;
        $this->assertNull($other->tds_percent);
        $this->assertEquals(0, $other->tds_amount);
    }

    public function test_a_bill_is_not_ready_until_its_scan_and_costs_are_in_and_then_waits_for_admin(): void
    {
        $expense = $this->cost('RT/3', false);
        $bill = $expense->vendorBill;
        $payables = app(\App\Services\Payables\VendorPayables::class);

        $state = $payables->state($bill->fresh(\App\Services\Payables\VendorPayables::WITH));
        $this->assertSame('not_ready', $state['key']);
        $this->assertContains('Bill scan missing', $state['blockers']);
        $this->assertContains('1 cost not approved yet', $state['blockers']);

        $this->actingAs($this->admin)->patch("/vendor-bills/{$bill->id}/approve")->assertSessionHas('error');
        $this->assertSame('submitted', $bill->fresh()->status);

        $bill->update(['attachment_path' => 'vendor-bills/scan.pdf']);
        $this->approveCost($expense);
        $this->assertSame('waiting', $payables->state($bill->fresh(\App\Services\Payables\VendorPayables::WITH))['key']);

        $this->actingAs($this->admin)->patch("/vendor-bills/{$bill->id}/approve")->assertSessionHas('success');
        $this->assertSame('approved', $bill->fresh()->status);
    }

    public function test_only_an_approved_bill_can_be_paid(): void
    {
        $expense = $this->cost();
        $bill = $expense->vendorBill;
        $pay = fn () => $this->actingAs($this->admin)->post('/vendor-bills/pay', [
            'vendor_id' => $this->vendor->id, 'payment_date' => today()->toDateString(), 'amount' => 11600, 'mode' => 'NEFT',
            'allocations' => [$bill->id => 11600], 'back_to_job' => $this->job->id,
        ]);

        $pay()->assertSessionHas('error');
        $this->assertEquals(0, $bill->fresh()->paid_amount);

        $this->approveCost($expense);
        $this->actingAs($this->admin)->patch("/vendor-bills/{$bill->id}/approve");
        $pay()->assertRedirect(route('jobs.show', $this->job) . '#tab-costs');

        $bill->refresh();
        $this->assertSame('paid', $bill->status);
        $this->assertEquals(11600, $bill->paid_amount);

        // Paid: its TDS no longer changes.
        $this->actingAs($this->admin)->patch("/vendor-bills/{$bill->id}/tds", ['tds_percent' => 0])->assertSessionHas('error');
        $this->assertEquals(200, $bill->fresh()->tds_amount);
    }

    public function test_finance_records_payments_but_admin_approves(): void
    {
        $finance = $this->finance();
        $expense = $this->cost();
        $bill = $expense->vendorBill;
        $this->approveCost($expense);

        $this->assertFalse($finance->can('vendor_bills.approve'));
        $this->assertTrue($finance->can('vendor_payments.create'));
        $this->actingAs($finance)->patch("/vendor-bills/{$bill->id}/approve")->assertForbidden();

        $this->actingAs($this->admin)->patch("/vendor-bills/{$bill->id}/approve");
        $this->actingAs($finance)->post('/vendor-bills/pay', [
            'vendor_id' => $this->vendor->id, 'payment_date' => today()->toDateString(), 'amount' => 5000, 'mode' => 'NEFT', 'allocations' => [$bill->id => 5000],
        ])->assertSessionHasNoErrors();
        $this->assertSame('part_paid', $bill->fresh()->status);
    }

    public function test_the_job_tab_and_the_pay_vendors_list_show_each_bill_with_what_to_do(): void
    {
        $waiting = $this->cost('RT/10');
        $this->approveCost($waiting);
        $this->cost('RT/11', false);
        $overdue = $this->cost('RT/12', true, ['bill_date' => today()->subDays(60)->toDateString()]);
        $this->approveCost($overdue);
        $this->actingAs($this->admin)->patch("/vendor-bills/{$overdue->vendorBill->id}/approve");

        $this->actingAs($this->admin)->get(route('jobs.show', $this->job))->assertOk()
            ->assertSee('Vendor payments')->assertSee('Waiting approval')->assertSee('Not ready')->assertSee('Bill scan missing')
            ->assertSee('Ready to pay')->assertSee('Customer has paid')->assertSee('Overdue');

        $page = $this->actingAs($this->admin)->get(route('vendor-payments.index'))->assertOk()
            ->assertSee('Pay vendors')->assertSee('RT/10')->assertSee('RT/11')->assertSee('RT/12')->assertSee($this->job->job_no);
        // Overdue first.
        $html = $page->getContent();
        $this->assertLessThan(strpos($html, 'RT/10'), strpos($html, 'RT/12'));

        $this->actingAs($this->admin)->get(route('vendor-payments.index', ['show' => 'pay']))->assertOk()
            ->assertSee('RT/12')->assertDontSee('RT/10');
    }

    public function test_operation_does_not_see_the_pay_vendors_list(): void
    {
        $operation = User::create([
            'name' => 'Ops Person', 'email' => uniqid('ops') . '@siamglobal.in', 'role_id' => Role::where('slug', Role::OPERATION)->value('id'),
            'password' => bcrypt('irrelevant'), 'is_active' => true, 'must_change_password' => false,
            'password_changed_at' => now(), 'email_verified_at' => now(),
        ]);

        $this->actingAs($operation)->get(route('vendor-payments.index'))->assertForbidden();
    }
}
