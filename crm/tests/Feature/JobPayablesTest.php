<?php

namespace Tests\Feature;

use App\Models\ChargeHead;
use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\LrRegister;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorBill;
use App\Services\Payables\JobPayables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** What is still to pay, job by job: open vendor bills and the transporters' LR advances and balances. */
class JobPayablesTest extends TestCase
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
        $this->job = $this->newJob();
        $this->transporter = Vendor::create(['code' => 'JPTRANS', 'name' => 'Jai Transport', 'is_active' => true, 'tds_percent' => 2]);
    }

    private function newJob(): Job
    {
        $job = Job::firstOrFail()->replicate();
        $job->job_no = 'JPT/' . uniqid();
        $job->save();

        return $job;
    }

    /** A used LR on $job: freight 10,000, TDS 2% (200), 80% advance → advance payable 7,800. */
    private function lr(?Job $job = null, array $overrides = []): LrRegister
    {
        $lr = LrRegister::create(array_merge([
            'lr_no' => '2627' . random_int(1000000, 9999999), 'lr_date' => today()->subDays(2), 'status' => 'used',
            'job_id' => ($job ?? $this->job)->id, 'transporter_id' => $this->transporter->id, 'vehicle_no' => 'WB11A1234',
            'trip_freight' => 10000, 'advance_percent' => 80,
        ], $overrides));
        $lr->recalculateTripMoney();
        $lr->save();

        return $lr;
    }

    private function bill(?Job $job = null, array $overrides = []): VendorBill
    {
        return VendorBill::create(array_merge([
            'vendor_id' => $this->transporter->id, 'job_id' => ($job ?? $this->job)->id, 'bill_no' => 'JB/' . uniqid(),
            'bill_date' => today()->subDays(5), 'due_date' => today()->addDays(10), 'basic_amount' => 5000,
            'total_amount' => 5000, 'payable_amount' => 5000, 'paid_amount' => 0, 'status' => 'approved', 'exchange_rate' => 1,
        ], $overrides));
    }

    private function freightOnBill(LrRegister $lr, VendorBill $bill): void
    {
        ExpenseEntry::create([
            'job_id' => $lr->job_id, 'lr_register_id' => $lr->id, 'lr_charge' => 'trip_freight', 'vendor_id' => $this->transporter->id,
            'vendor_bill_id' => $bill->id, 'charge_head_id' => ChargeHead::orderBy('id')->value('id'), 'quantity' => 1, 'rate' => 10000,
            'basic_amount' => 10000, 'total_amount' => 10000, 'total_amount_inr' => 10000, 'exchange_rate' => 1, 'status' => 'approved',
        ]);
    }

    private function payableGroups(string $show = '', ?int $vendorId = null): Collection
    {
        return app(JobPayables::class)->groups($this->admin, $show, $vendorId);
    }

    private function groupFor(Job $job, string $show = '', ?int $vendorId = null): ?array
    {
        return $this->payableGroups($show, $vendorId)->first(fn ($g) => $g['job']->id === $job->id);
    }

    public function test_bills_and_lr_dues_are_grouped_under_their_job(): void
    {
        $bill = $this->bill();
        $lr = $this->lr();

        $group = $this->groupFor($this->job);

        $this->assertNotNull($group);
        $this->assertSame([$bill->id], $group['bills']->pluck('id')->all());
        $advance = $group['lr_dues']->firstWhere('part', 'advance');
        $balance = $group['lr_dues']->firstWhere('part', 'balance');
        $this->assertSame($lr->id, $advance['lr']->id);
        $this->assertEquals(7800, $advance['amount']);
        $this->assertNull($advance['blocked']);
        $this->assertSame('Pay the advance first', $balance['blocked']);
        // While the advance is unpaid the LR's balance still includes it: the row shows only what is left after it.
        $this->assertEquals(2000, $balance['amount']);
        $this->assertEquals(5000 + 7800 + 2000, $group['owed']);
    }

    public function test_balance_is_payable_once_the_advance_is_paid(): void
    {
        $lr = $this->lr(null, ['advance_paid' => 7800, 'advance_paid_on' => today()]);

        $dues = $this->groupFor($this->job)['lr_dues'];

        $this->assertSame(['balance'], $dues->pluck('part')->all());
        $this->assertNull($dues->first()['blocked']);
        $this->assertEquals((float) $lr->balance_payable, $dues->first()['amount']);
        $this->assertEquals(2000, $dues->first()['amount']);
    }

    /** The bill carries the whole freight, advance included: paying either LR row as well would pay the truck twice. */
    public function test_no_lr_dues_once_freight_is_on_a_vendor_bill(): void
    {
        $open = $this->lr();
        $this->freightOnBill($open, $this->bill());
        $paid = $this->lr();
        $this->freightOnBill($paid, $this->bill(null, ['status' => 'paid', 'paid_amount' => 5000]));

        $group = $this->groupFor($this->job);

        $this->assertTrue($group['lr_dues']->isEmpty());
        $this->assertEquals(5000, $group['owed']); // the open bill only
    }

    public function test_a_rejected_bill_does_not_carry_the_freight(): void
    {
        $lr = $this->lr();
        $this->freightOnBill($lr, $this->bill(null, ['status' => 'rejected']));

        $this->assertSame(['advance', 'balance'], $this->groupFor($this->job)['lr_dues']->pluck('part')->all());
    }

    public function test_paid_and_unused_lrs_are_not_listed(): void
    {
        $this->lr(null, ['advance_paid' => 7800, 'balance_paid_on' => today()]);
        $this->lr(null, ['status' => 'issued']);

        $this->assertNull($this->groupFor($this->job));
    }

    public function test_overdue_jobs_come_first_then_earliest_due(): void
    {
        $a = $this->job;
        $b = $this->newJob();
        $c = $this->newJob();
        $this->bill($a, ['due_date' => today()->addDay()]);
        $this->bill($b, ['due_date' => today()->subDay()]);
        $this->lr($c, ['lr_date' => today()->subDays(5)]);

        $order = $this->payableGroups()->pluck('job.id')->filter(fn ($id) => in_array($id, [$a->id, $b->id, $c->id], true))->values()->all();

        $this->assertSame([$b->id, $c->id, $a->id], $order);
        $this->assertTrue($this->groupFor($b)['overdue']);
        $this->assertFalse($this->groupFor($c)['overdue']);
    }

    public function test_filters(): void
    {
        $bill = $this->bill(null, ['status' => 'submitted']);
        $this->lr();

        $lrOnly = $this->groupFor($this->job, 'lr');
        $this->assertTrue($lrOnly['bills']->isEmpty());
        $this->assertFalse($lrOnly['lr_dues']->isEmpty());

        $approval = $this->groupFor($this->job, 'approval');
        $this->assertSame([$bill->id], $approval['bills']->pluck('id')->all());
        $this->assertTrue($approval['lr_dues']->isEmpty());

        $other = Vendor::create(['code' => 'JPOTHER', 'name' => 'Other Vendor', 'is_active' => true]);
        $this->assertNull($this->groupFor($this->job, '', $other->id));
        $this->assertNotNull($this->groupFor($this->job, '', $this->transporter->id));
    }

    public function test_bill_shows_what_was_already_paid_on_the_lr(): void
    {
        $advanceOnly = $this->lr(null, ['advance_paid' => 7800, 'advance_paid_on' => today()]);
        $billA = $this->bill();
        $this->freightOnBill($advanceOnly, $billA);

        // Advance and balance both paid on the LR, then the transporter's bill comes in with the freight on it.
        $allPaid = $this->lr(null, ['advance_paid' => 7800, 'advance_paid_on' => today(), 'balance_paid_on' => today()]);
        $billB = $this->bill();
        $this->freightOnBill($allPaid, $billB);

        $group = $this->groupFor($this->job);

        $this->assertEquals(7800, $group['lr_paid'][$billA->id] ?? null);
        $this->assertEquals(7800 + 2000, $group['lr_paid'][$billB->id] ?? null);
    }
}
