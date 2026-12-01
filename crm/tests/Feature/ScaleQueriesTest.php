<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DetentionEntry;
use App\Models\ExpenseEntry;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobCostEstimate;
use App\Models\JobMilestone;
use App\Models\JobVehicle;
use App\Models\LrRegister;
use App\Models\ParkingEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The screens rewritten to stay fast on millions of rows (totals in the database, searches an index can answer) give
 * the same answers as the row-by-row versions they replaced.
 */
class ScaleQueriesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->admin->forceFill(['must_change_password' => false])->save();
    }

    private function job(): Job
    {
        return Job::whereHas('vehicles')->with('customer')->firstOrFail();
    }

    // ------------------------------------------------------------------------------------------------ totals in the database

    public function test_the_dashboard_ageing_matches_the_invoice_by_invoice_buckets(): void
    {
        $job = $this->job();
        Invoice::query()->delete();
        $base = ['billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id, 'invoice_date' => now()->subDays(120), 'exchange_rate' => 1];
        foreach ([[null, 1000, 0, 'tax'], [5, 2000, 500, 'tax'], [-3, 1500, 0, 'tax'], [0, 800, 0, 'tax'], [30, 700, 0, 'tax'], [31, 600, 0, 'tax'], [61, 900, 100, 'tax'],
                  [95, 1200, 0, 'tax'], [45, 300, 0, 'credit_note'], [10, 400, 0, 'proforma']] as $i => [$daysLate, $total, $paid, $type]) {
            Invoice::create($base + ['invoice_no' => "AG/{$i}", 'type' => $type, 'due_date' => $daysLate === null ? null : now()->subDays($daysLate)->toDateString(),
                'grand_total' => $total, 'grand_total_inr' => $total, 'paid_amount' => $paid, 'status' => $paid > 0 ? 'part_paid' : 'issued']);
        }

        $expected = ['Not due' => 0.0, '0-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 0.0];
        foreach (Invoice::receivable()->get() as $invoice) {
            $expected[$invoice->ageingBucket()] += $invoice->signedBalance();
        }

        $ageing = $this->actingAs($this->admin)->get('/dashboard')->assertOk()->viewData('cash')['ageing'];
        foreach ($expected as $bucket => $amount) {
            $this->assertEqualsWithDelta($amount, $ageing[$bucket], 0.01, "bucket {$bucket}");
        }
    }

    public function test_milestone_turnaround_and_delays_match_the_milestone_by_milestone_figures(): void
    {
        $job = $this->job();
        $unit = $job->vehicles()->firstOrFail();
        $start = now()->subDays(20);
        $unit->milestones()->delete();
        foreach ([['A', 0, 0], ['B', 2, 1], ['C', 5, 3], ['D', 6, 6]] as $i => [$name, $actual, $planned]) {
            JobMilestone::create(['job_id' => $job->id, 'job_vehicle_id' => $unit->id, 'sequence' => $i + 1, 'code' => strtolower($name), 'name' => $name,
                'planned_date' => $start->copy()->addDays($planned)->toDateString(), 'actual_date' => $start->copy()->addDays($actual)->toDateString(), 'is_completed' => true]);
        }

        // The report reads the monthly totals the nightly job prepares.
        $this->artisan('siam:build-milestone-stats', ['--all' => true])->assertSuccessful();
        $page = $this->actingAs($this->admin)->get('/reports/milestone-tat')->assertOk();
        $rows = collect($page->viewData('rows'));
        $delays = collect($page->viewData('delays'));

        $this->assertEquals(2.0, $rows->firstWhere('leg', 'A → B')['average']);
        $this->assertEquals(['leg' => 'B → C', 'samples' => 1, 'average' => 3.0, 'fastest' => 3, 'slowest' => 3], $rows->firstWhere('leg', 'B → C'));
        $this->assertEquals(1, $rows->firstWhere('leg', 'C → D')['fastest']);
        $this->assertSame(['name' => 'C', 'total' => 1, 'late' => 1, 'late_percent' => 100.0, 'avg_delay' => 2.0], $delays->firstWhere('name', 'C'));
        $this->assertSame(0, $delays->firstWhere('name', 'D')['late']);

        // Outside the chosen period, nothing.
        $old = $this->get('/reports/milestone-tat?from=2020-01&to=2020-12')->assertOk();
        $this->assertNull(collect($old->viewData('rows'))->firstWhere('leg', 'A → B'));
    }

    public function test_detention_recovery_matches_the_entry_by_entry_totals(): void
    {
        $job = $this->job();
        $units = $job->vehicles()->get();
        DetentionEntry::query()->delete();
        foreach ($units as $i => $unit) {
            DetentionEntry::create(['job_id' => $job->id, 'job_vehicle_id' => $unit->id, 'total_days' => 4 + $i, 'billable_total' => 3000 + $i * 1000,
                'payable_total' => 2000 + $i * 500, 'detention_margin' => 1000 + $i * 500]);
        }
        Invoice::create(['invoice_no' => 'DR/1', 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id, 'type' => 'tax',
            'invoice_date' => now(), 'grand_total' => 1, 'grand_total_inr' => 1, 'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1]);
        Invoice::create(['invoice_no' => 'DR/2', 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id, 'type' => 'tax',
            'invoice_date' => now(), 'grand_total' => 1, 'grand_total_inr' => 1, 'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1]); // two invoices must not double it

        $row = collect($this->actingAs($this->admin)->get('/reports/detention-recovery')->assertOk()->viewData('rows'))->firstWhere('customer', $job->customer->name);

        $entries = DetentionEntry::where('job_id', $job->id)->get();
        $this->assertSame($entries->count(), $row['vehicles']);
        $this->assertEqualsWithDelta($entries->sum('billable_total'), $row['billable'], 0.01);
        $this->assertEqualsWithDelta($entries->sum('payable_total'), $row['payable'], 0.01);
        $this->assertEqualsWithDelta($entries->sum('billable_total'), $row['invoiced'], 0.01, 'the job is invoiced');
        $this->assertEqualsWithDelta(0, $row['pending'], 0.01);
    }

    public function test_cost_variance_totals_match_the_job_by_job_calculation(): void
    {
        $job = $this->job();
        JobCostEstimate::create(['job_id' => $job->id, 'description' => 'Freight', 'amount_inr' => 40000, 'created_by' => $this->admin->id]);
        JobCostEstimate::create(['job_id' => $job->id, 'description' => 'Labour', 'amount_inr' => 2000, 'created_by' => $this->admin->id]);
        foreach ([['approved', 44500, 1], ['approved', 100, 83.5], ['draft', 9999, 1]] as [$status, $amount, $rate]) {
            ExpenseEntry::create(['job_id' => $job->id, 'narration_text' => 'x', 'basis' => 'lumpsum', 'quantity' => 1, 'rate' => $amount, 'currency_id' => 1, 'exchange_rate' => $rate,
                'basic_amount' => $amount, 'total_amount' => $amount, 'total_amount_inr' => $amount * $rate, 'status' => $status, 'created_by' => $this->admin->id]);
        }

        $expected = app(\App\Services\CostSheets\CostVariance::class)->forJob($job->fresh());
        $rows = $this->actingAs($this->admin)->get('/reports/cost-variance')->assertOk()->viewData('rows');
        $row = collect($rows->items())->first(fn ($r) => $r['job']->id === $job->id);

        $this->assertEqualsWithDelta($expected['estimated'], $row['estimated'], 0.01);
        $this->assertEqualsWithDelta($expected['actual'], $row['actual'], 0.01);
        $this->assertEqualsWithDelta($expected['variance'], $row['variance'], 0.01);
        $this->assertSame($expected['percent'], $row['percent']);
        $this->get('/reports/cost-variance?only=over')->assertOk()->assertSee($job->job_no);
    }

    public function test_the_portal_statement_opens_with_the_balance_brought_forward_and_the_account_summary_adds_up(): void
    {
        $job = $this->job();
        $customer = $job->customer;
        Invoice::where('customer_id', $customer->id)->delete();
        \App\Models\Receipt::where('customer_id', $customer->id)->delete();
        $client = User::create(['name' => 'Client', 'email' => 'client@scale.test', 'password' => 'Portal#Pass2026', 'customer_id' => $customer->id,
            'role_id' => \App\Models\Role::where('slug', \App\Models\Role::CUSTOMER)->value('id'), 'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false]);

        $base = ['billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $customer->id, 'exchange_rate' => 1];
        $from = now()->subDays(30)->toDateString();
        foreach ([[-200, 10000, 10000, 'paid', 'tax'], [-100, 5000, 1000, 'part_paid', 'tax'], [-50, 800, 0, 'issued', 'credit_note'],
                  [-10, 7000, 0, 'issued', 'tax'], [-5, 3000, 0, 'issued', 'tax']] as $i => [$ago, $total, $paid, $status, $type]) {
            Invoice::create($base + ['invoice_no' => "ST/{$i}", 'type' => $type, 'invoice_date' => now()->addDays($ago)->toDateString(), 'due_date' => now()->addDays($ago + 30)->toDateString(),
                'grand_total' => $total, 'grand_total_inr' => $total, 'paid_amount' => $paid, 'status' => $status]);
        }
        foreach ([[-190, 10000], [-90, 1000], [-3, 2500]] as $i => [$ago, $amount]) {
            \App\Models\Receipt::create(['receipt_no' => "RC/ST/{$i}", 'customer_id' => $customer->id, 'billing_entity_id' => $job->billing_entity_id,
                'receipt_date' => now()->addDays($ago)->toDateString(), 'amount' => $amount, 'exchange_rate' => 1, 'created_by' => $this->admin->id]);
        }

        $page = $this->actingAs($client)->get('/portal/statement?from=' . $from)->assertOk();
        // Before the period: billed 10,000 + 5,000 - 800 = 14,200; paid 11,000.
        $this->assertEqualsWithDelta(3200.0, $page->viewData('opening'), 0.01);
        $this->assertEqualsWithDelta(10000.0, $page->viewData('billed'), 0.01);
        $this->assertEqualsWithDelta(2500.0, $page->viewData('received'), 0.01);
        $this->assertSame(['ST/3', 'ST/4'], collect($page->viewData('invoices'))->pluck('invoice_no')->all());
        $this->assertEqualsWithDelta(4000 - 800 + 7000 + 3000, $page->viewData('outstanding'), 0.01, 'everything still owed, whatever its date');

        $account = $this->get('/portal/reports/account')->assertOk();
        $expected = Invoice::where('customer_id', $customer->id)->whereIn('status', ['issued', 'part_paid'])->get()->sum(fn (Invoice $i) => $i->signedBalance());
        $this->assertEqualsWithDelta($expected, $account->viewData('totals')['outstanding'], 0.01);
        $this->assertEqualsWithDelta(13500.0, $account->viewData('totals')['received'], 0.01);
        $this->assertEqualsWithDelta(10000 + 5000 - 800 + 7000 + 3000, $account->viewData('totals')['billed'], 0.01);
        $this->assertEqualsWithDelta(3000 + 7000, $account->viewData('buckets')['Not yet due'], 0.01);
        $this->get('/portal/reports/account?export=xlsx')->assertOk();
    }

    // ------------------------------------------------------------------------------------------------ searches an index can answer

    public function test_job_search_finds_by_number_running_number_sb_vehicle_and_customer_name(): void
    {
        $job = $this->job();
        $other = Job::whereKeyNot($job->id)->whereHas('vehicles')->firstOrFail();
        $job->forceFill(['sb_no' => 'SB7712045'])->save();
        $unit = $job->vehicles()->firstOrFail();
        $unit->update(['vehicle_no' => 'WB99Z1234']);
        $seq = (int) substr(strrchr($job->job_no, '/'), 1);

        $this->actingAs($this->admin);
        $found = fn (string $q) => collect($this->get('/jobs?q=' . urlencode($q))->assertOk()->viewData('jobs')->items())->pluck('id');

        $this->assertContains($job->id, $found($job->job_no));
        $this->assertContains($job->id, $found(substr($job->job_no, 0, -2)), 'the start of the number');
        $this->assertContains($job->id, $found((string) $seq), 'the running number alone');
        $this->assertContains($job->id, $found('SB77120'));
        $this->assertContains($job->id, $found('WB99Z'));
        $this->assertContains($job->id, $found(substr($job->customer->name, 3, 6)), 'part of the customer name');
        $this->assertNotContains($other->id, $found('WB99Z'));
        $this->assertSame([], $found('no-such-%-thing')->all(), 'the user\'s % is taken literally');
    }

    public function test_the_other_lists_search_by_the_start_of_their_numbers(): void
    {
        $job = $this->job();
        $unit = $job->vehicles()->firstOrFail();
        $unit->update(['vehicle_no' => 'WB55Q9001', 'status' => 'in_transit']); // the board lists units still moving
        LrRegister::create(['lr_no' => '26271234567', 'lr_date' => now(), 'status' => 'used', 'job_id' => $job->id, 'job_vehicle_id' => $unit->id, 'vehicle_no' => 'WB55Q9001',
            'consignee_name' => 'Zeta Depot Ltd', 'billing_entity_id' => $job->billing_entity_id]);
        $invoice = Invoice::create(['invoice_no' => 'SLTR2627/777', 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id, 'type' => 'tax',
            'invoice_date' => now(), 'grand_total' => 1, 'grand_total_inr' => 1, 'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1]);

        $this->actingAs($this->admin);
        $this->get('/lr?q=2627123')->assertOk()->assertSee('26271234567');
        $this->get('/lr?q=Zeta')->assertOk()->assertSee('26271234567');
        $this->get('/lr?q=WB55Q')->assertOk()->assertSee('26271234567');
        $this->get('/invoices?q=SLTR2627/77')->assertOk()->assertSee('SLTR2627/777');
        $this->get('/invoices?q=' . urlencode($job->job_no))->assertOk()->assertSee('SLTR2627/777');
        $this->get('/invoices?q=' . urlencode(substr($job->customer->name, 2, 5)))->assertOk()->assertSee('SLTR2627/777');
        $this->get('/vehicles?q=WB55Q')->assertOk()->assertSee('WB55Q9001');
        foreach (['/cost-sheets', '/expenses', '/vendor-bills', '/quotations', '/receipts', '/detention', '/parking'] as $list) {
            $this->get($list . '?q=' . urlencode($job->job_no))->assertOk();
        }
        // Milestone updates now live on the vehicle board's card view; the old list hands the search over to it.
        $this->get('/milestones?q=' . urlencode($job->job_no))
            ->assertRedirect(route('vehicles.board', ['view' => 'cards', 'sort' => 'stale', 'q' => $job->job_no]));
    }

    public function test_a_parking_search_stays_inside_the_jobs_the_user_may_see(): void
    {
        $unit = JobVehicle::whereHas('job')->firstOrFail();
        ParkingEntry::create(['job_vehicle_id' => $unit->id, 'slip_no' => 'PK-HIDDEN-1', 'entry_date' => now()->toDateString(), 'amount' => 100, 'is_billable' => false]);

        // An operation user limited to another mode must not reach it through the search.
        $operation = User::where('email', 'sea.admin@example.com')->first() ?? User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();
        $visible = Job::query()->visibleTo($operation)->whereKey($unit->job_id)->exists();

        $page = $this->actingAs($operation)->get('/parking?q=PK-HIDDEN');
        if ($page->status() === 200) {
            $visible ? $page->assertSee('PK-HIDDEN-1') : $page->assertDontSee('PK-HIDDEN-1');
        } else {
            $page->assertForbidden();
        }
    }
}
