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
use App\Models\VendorPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Paying a truck's transporter advance or trip balance from the payments list: a real vendor payment, and the LR stamped. */
class LrDuePaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Job $job;

    private Vendor $transporter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->admin->forceFill(['must_change_password' => false])->save();
        $this->job = Job::firstOrFail();
        $this->transporter = Vendor::create(['code' => 'LDTRANS', 'name' => 'Laxmi Transport', 'is_active' => true, 'tds_percent' => 2]);
    }

    /** Freight 10,000, TDS 2% (200), 80% advance → advance 7,800; balance after it 2,000. */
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

    private function pay(LrRegister $lr, string $part, float $amount, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->post("/lr-dues/{$lr->id}/pay", [
            'part' => $part, 'amount' => $amount, 'payment_date' => today()->toDateString(), 'mode' => 'NEFT', 'reference_no' => 'UTR123',
        ]);
    }

    public function test_paying_the_advance_records_a_payment_and_stamps_the_lr(): void
    {
        $lr = $this->lr();

        $this->pay($lr, 'advance', 7800)->assertSessionHas('success');

        $payment = VendorPayment::where('lr_register_id', $lr->id)->firstOrFail();
        $this->assertSame($this->transporter->id, $payment->vendor_id);
        $this->assertEquals(7800, $payment->amount);
        $this->assertTrue($payment->is_advance);
        $this->assertSame('advance', $payment->lr_part);
        $this->assertSame('NEFT', $payment->mode);
        $this->assertSame('UTR123', $payment->reference_no);
        $this->assertSame("LR {$lr->lr_no} advance, job {$this->job->job_no}", $payment->remarks);

        $lr->refresh();
        $this->assertEquals(7800, $lr->advance_paid);
        $this->assertSame(today()->toDateString(), $lr->advance_paid_on->toDateString());
        $this->assertEquals(2000, $lr->balance_payable);
    }

    public function test_paying_the_balance_pays_it_in_full(): void
    {
        $lr = $this->lr(['advance_paid' => 7800, 'advance_paid_on' => today()]);

        $this->pay($lr, 'balance', 1)->assertSessionHas('success');

        $this->assertEquals(2000, VendorPayment::where('lr_register_id', $lr->id)->where('lr_part', 'balance')->value('amount'));
        $this->assertSame(today()->toDateString(), $lr->fresh()->balance_paid_on->toDateString());
    }

    public function test_balance_is_refused_while_the_advance_is_due(): void
    {
        $lr = $this->lr();

        $this->pay($lr, 'balance', 2000)->assertSessionHas('error', fn ($m) => str_contains($m, 'Pay the advance first'));

        $this->assertSame(0, VendorPayment::where('lr_register_id', $lr->id)->count());
        $this->assertNull($lr->fresh()->balance_paid_on);
    }

    public function test_the_same_lr_part_cannot_be_paid_twice(): void
    {
        $lr = $this->lr();

        $this->pay($lr, 'advance', 7800)->assertSessionHas('success');
        $count = VendorPayment::count();
        $this->pay($lr, 'advance', 7800)->assertSessionHas('error');

        $this->assertSame($count, VendorPayment::count());
    }

    public function test_lr_without_transporter_cannot_be_paid(): void
    {
        $lr = $this->lr(['transporter_id' => null]);

        $this->pay($lr, 'advance', 100)->assertSessionHas('error', 'Set the transporter on the LR first.');

        $this->assertSame(0, VendorPayment::where('lr_register_id', $lr->id)->count());
    }

    public function test_advance_cannot_exceed_freight_less_tds(): void
    {
        $lr = $this->lr();

        $this->pay($lr, 'advance', 9800.01)->assertSessionHasErrors('amount');

        $this->assertSame(0, VendorPayment::where('lr_register_id', $lr->id)->count());
    }

    public function test_advance_cannot_exceed_freight_less_tds_and_debit(): void
    {
        $lr = $this->lr(['debit_amount' => 500]);

        $this->pay($lr, 'advance', 9300.01)->assertSessionHasErrors('amount');
        $this->assertSame(0, VendorPayment::where('lr_register_id', $lr->id)->count());

        $this->pay($lr, 'advance', 9300)->assertSessionHas('success');
        $this->assertEquals(0, $lr->fresh()->balance_payable);
    }

    private function freightOnBill(LrRegister $lr, string $status): void
    {
        $bill = VendorBill::create([
            'vendor_id' => $this->transporter->id, 'job_id' => $this->job->id, 'bill_no' => 'LD/' . uniqid(), 'bill_date' => today(),
            'total_amount' => 10000, 'payable_amount' => 9800, 'paid_amount' => $status === 'paid' ? 9800 : 0, 'status' => $status, 'exchange_rate' => 1,
        ]);
        ExpenseEntry::create([
            'job_id' => $this->job->id, 'lr_register_id' => $lr->id, 'lr_charge' => 'trip_freight', 'vendor_id' => $this->transporter->id,
            'vendor_bill_id' => $bill->id, 'charge_head_id' => ChargeHead::orderBy('id')->value('id'), 'quantity' => 1, 'rate' => 10000,
            'basic_amount' => 10000, 'total_amount' => 10000, 'total_amount_inr' => 10000, 'exchange_rate' => 1, 'status' => 'approved',
        ]);
    }

    public function test_balance_refused_when_freight_is_on_a_vendor_bill(): void
    {
        $lr = $this->lr(['advance_paid' => 7800, 'advance_paid_on' => today()]);
        $this->freightOnBill($lr, 'approved');

        $this->pay($lr, 'balance', 2000)->assertSessionHas('error');

        $this->assertNull($lr->fresh()->balance_paid_on);
    }

    public function test_advance_refused_once_freight_is_on_a_paid_vendor_bill(): void
    {
        $lr = $this->lr();
        $this->freightOnBill($lr, 'paid');

        $this->pay($lr, 'advance', 7800)->assertSessionHas('error');

        $this->assertSame(0, VendorPayment::where('lr_register_id', $lr->id)->count());
        $this->assertEquals(0, (float) $lr->fresh()->advance_paid);
    }

    /** The transporter's TDS changed after the LR was saved: the balance paid is the one worked out now, and the LR agrees. */
    public function test_balance_uses_the_trip_money_worked_out_now(): void
    {
        $lr = $this->lr(['advance_paid' => 7800, 'advance_paid_on' => today()]);
        $this->transporter->update(['tds_percent' => 1]);

        $this->pay($lr, 'balance', 2000)->assertSessionHas('success');

        $paid = (float) VendorPayment::where('lr_register_id', $lr->id)->where('lr_part', 'balance')->value('amount');
        $this->assertEquals(10000 - 7800 - 100, $paid);
        $this->assertEquals($paid, (float) $lr->fresh()->balance_payable);
    }

    public function test_payment_advice_names_the_truck_and_the_part(): void
    {
        $lr = $this->lr(['advance_paid' => 7800, 'advance_paid_on' => today()]);
        $this->pay($lr, 'balance', 2000)->assertSessionHas('success');

        $payment = VendorPayment::where('lr_register_id', $lr->id)->firstOrFail();
        $table = app(\App\Services\Mail\MailValues::class)->forVendorPayment($payment)['table'];

        $this->assertStringContainsString("LR {$lr->lr_no}", $table);
        $this->assertStringContainsString('WB11A1234', $table);
        $this->assertStringContainsString('Trip balance', $table);
        $this->assertStringNotContainsString('Advance', $table);
    }

    public function test_needs_create_permission(): void
    {
        $finance = User::create([
            'name' => 'Finance Person', 'email' => uniqid('fin') . '@siamglobal.in', 'role_id' => Role::where('slug', Role::FINANCE)->value('id'),
            'password' => bcrypt('irrelevant'), 'is_active' => true, 'must_change_password' => false,
            'password_changed_at' => now(), 'email_verified_at' => now(),
        ]);
        $finance->role->permissions()->detach(Permission::where('name', 'vendor_payments.create')->value('id'));

        $this->pay($this->lr(), 'advance', 7800, $finance)->assertForbidden();
    }
}
