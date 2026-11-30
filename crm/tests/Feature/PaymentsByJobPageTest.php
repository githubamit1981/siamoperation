<?php

namespace Tests\Feature;

use App\Models\ChargeHead;
use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\LrRegister;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Payments to make" on the dashboard and the Payments by job page: what is owed, job by job, and the Pay buttons. */
class PaymentsByJobPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Job $job;

    private Vendor $transporter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = $this->signedUser('admin@example.com');
        $this->job = Job::firstOrFail()->replicate();
        $this->job->job_no = 'PBJ/' . uniqid();
        $this->job->save();
        $this->transporter = Vendor::create(['code' => 'PBJTRANS', 'name' => 'Pavan Transport', 'is_active' => true, 'tds_percent' => 2]);
    }

    private function signedUser(string $email): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function lr(array $overrides = []): LrRegister
    {
        $lr = LrRegister::create(array_merge([
            'lr_no' => '2627' . random_int(1000000, 9999999), 'lr_date' => today()->subDays(2), 'status' => 'used',
            'job_id' => $this->job->id, 'transporter_id' => $this->transporter->id, 'vehicle_no' => 'WB11A1234',
            'trip_freight' => 10000, 'advance_percent' => 80,
        ], $overrides));
        $lr->recalculateTripMoney();
        $lr->save();

        return $lr;
    }

    private function bill(array $overrides = []): VendorBill
    {
        return VendorBill::create(array_merge([
            'vendor_id' => $this->transporter->id, 'job_id' => $this->job->id, 'bill_no' => 'PBJ-BILL-' . random_int(100, 999),
            'bill_date' => today()->subDays(5), 'due_date' => today()->addDays(10), 'basic_amount' => 5000,
            'total_amount' => 5000, 'payable_amount' => 5000, 'paid_amount' => 0, 'status' => 'approved', 'exchange_rate' => 1,
        ], $overrides));
    }

    public function test_dashboard_lists_payments_by_job(): void
    {
        $bill = $this->bill();
        $lr = $this->lr();

        $this->actingAs($this->admin)->get('/dashboard')->assertOk()
            ->assertSee('Payments to make')
            ->assertSee($this->job->job_no)
            ->assertSee($bill->bill_no)
            ->assertSee($lr->lr_no)
            ->assertSee('action="' . route('lr-dues.pay', $lr) . '"', false)
            ->assertSee('Pay the advance first');
    }

    public function test_full_page_filters_by_show_and_vendor(): void
    {
        $bill = $this->bill();
        $lr = $this->lr();

        $this->actingAs($this->admin)->get('/payments-by-job?show=lr')->assertOk()
            ->assertSee('Payments by job')->assertSee($lr->lr_no)->assertDontSee($bill->bill_no);

        $other = Vendor::create(['code' => 'PBJOTHER', 'name' => 'Other Vendor', 'is_active' => true]);
        $this->actingAs($this->admin)->get('/payments-by-job?vendor_id=' . $other->id)->assertOk()
            ->assertDontSee($lr->lr_no)->assertDontSee($bill->bill_no);
    }

    public function test_pay_buttons_follow_permissions(): void
    {
        $lr = $this->lr();

        $finance = $this->signedUser('finance@example.com');
        $finance->role->permissions()->detach(Permission::where('name', 'vendor_payments.create')->value('id'));
        $this->actingAs($finance)->get('/dashboard')->assertOk()
            ->assertSee($this->job->job_no)
            ->assertDontSee(route('lr-dues.pay', $lr));

        $operation = $this->signedUser('road.admin@example.com');
        $this->assertFalse($operation->hasPermission('vendor_payments.view'));
        $this->actingAs($operation)->get('/dashboard')->assertOk()->assertDontSee('Payments to make');
        $this->actingAs($operation)->get('/payments-by-job')->assertForbidden();
    }

    public function test_bill_row_shows_advance_paid_on_lr(): void
    {
        $lr = $this->lr(['advance_paid' => 7800, 'advance_paid_on' => today()]);
        $bill = $this->bill();
        ExpenseEntry::create([
            'job_id' => $this->job->id, 'lr_register_id' => $lr->id, 'lr_charge' => 'trip_freight', 'vendor_id' => $this->transporter->id,
            'vendor_bill_id' => $bill->id, 'charge_head_id' => ChargeHead::orderBy('id')->value('id'), 'quantity' => 1, 'rate' => 10000,
            'basic_amount' => 10000, 'total_amount' => 10000, 'total_amount_inr' => 10000, 'exchange_rate' => 1, 'status' => 'approved',
        ]);

        $this->actingAs($this->admin)->get('/payments-by-job')->assertOk()->assertSee('₹ 7,800.00 already paid on LR', false);
    }

    public function test_paying_a_bill_from_the_dashboard_returns_there(): void
    {
        $bill = $this->bill();

        $this->actingAs($this->admin)->post('/vendor-bills/pay', [
            'vendor_id' => $this->transporter->id, 'payment_date' => today()->toDateString(), 'amount' => 5000, 'mode' => 'NEFT',
            'allocations' => [$bill->id => 5000], 'back_to_payments' => url('/dashboard'),
        ])->assertRedirect(url('/dashboard'));

        $this->assertSame('paid', $bill->fresh()->status);
    }
}
