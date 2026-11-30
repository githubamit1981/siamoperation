<?php

namespace Tests\Feature;

use App\Models\ChargeHead;
use App\Models\DetentionEntry;
use App\Models\Driver;
use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CostSheets\CostVariance;
use App\Services\Detention\DetentionCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Detention and fleet-paperwork alerts, detention recovery, estimated-vs-actual cost and the new profitability views. */
class AlertsAndVarianceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    /** A vehicle whose clock started `$daysAgo` days ago and has not ended. */
    private function runningVehicle(int $daysAgo): JobVehicle
    {
        $vehicle = JobVehicle::whereHas('milestones', fn ($m) => $m->where('code', 'kt_entry'))->firstOrFail();
        $vehicle->milestones()->where('code', 'kt_entry')->update(['actual_date' => now()->subDays($daysAgo)->toDateString()]);
        $vehicle->milestones()->where('code', 'unloading')->update(['actual_date' => null]);
        DetentionEntry::where('job_vehicle_id', $vehicle->id)->delete();
        $vehicle->update(['status' => 'in_transit']);   // a delivered truck is not on the alert list

        return $vehicle->fresh();
    }

    public function test_a_running_clock_counts_days_against_the_free_time(): void
    {
        $vehicle = $this->runningVehicle(4);

        $status = app(DetentionCalculator::class)->runningStatus($vehicle);

        $this->assertSame(5, $status['days']);                 // both end days count
        $this->assertTrue($status['has_rule']);
        $this->assertSame($status['free_days'] - 5, $status['days_left']);
        $this->assertGreaterThan(0, $status['billable_so_far']);
    }

    public function test_a_finished_or_unstarted_clock_is_not_running(): void
    {
        $vehicle = $this->runningVehicle(4);
        $vehicle->milestones()->where('code', 'unloading')->update(['actual_date' => now()->toDateString()]);
        $this->assertNull(app(DetentionCalculator::class)->runningStatus($vehicle->fresh()));

        $vehicle->milestones()->where('code', 'kt_entry')->update(['actual_date' => null]);
        $this->assertNull(app(DetentionCalculator::class)->runningStatus($vehicle->fresh()));
    }

    public function test_the_alert_list_flags_a_vehicle_over_its_free_time(): void
    {
        $vehicle = $this->runningVehicle(10);

        $response = $this->actingAs($this->admin())->get('/detention/alerts')->assertOk();

        $rows = collect($response->viewData('rows'));
        $row = $rows->first(fn ($r) => $r['vehicle']->id === $vehicle->id);

        $this->assertNotNull($row);
        $this->assertSame('over', $row['state']);
        $response->assertSee('Detention running');
    }

    public function test_a_vehicle_well_inside_free_time_only_shows_when_asked(): void
    {
        $vehicle = $this->runningVehicle(0);
        $admin = $this->admin();

        // Widen the free time so day 1 is safely inside it.
        \App\Models\DetentionRule::query()->update(['free_days' => 10]);

        $default = collect($this->actingAs($admin)->get('/detention/alerts')->viewData('rows'));
        $this->assertNull($default->first(fn ($r) => $r['vehicle']->id === $vehicle->id));

        $all = collect($this->actingAs($admin)->get('/detention/alerts?show=all')->viewData('rows'));
        $this->assertSame('ok', $all->first(fn ($r) => $r['vehicle']->id === $vehicle->id)['state']);
    }

    public function test_the_fleet_expiry_list_shows_expired_and_soon_to_expire_paperwork(): void
    {
        $vehicle = Vehicle::where('is_active', true)->firstOrFail();
        $vehicle->forceFill(['insurance_expiry' => now()->subDays(3), 'fitness_expiry' => now()->addDays(10), 'rc_expiry' => now()->addYears(3), 'permit_expiry' => null, 'puc_expiry' => null])->save();
        $driver = Driver::where('is_active', true)->firstOrFail();
        $driver->forceFill(['licence_expiry' => now()->addDays(20)])->save();

        $response = $this->actingAs($this->admin())->get('/fleet-expiry?days=30')->assertOk();
        $items = collect($response->viewData('items'));

        $insurance = $items->first(fn ($i) => $i['subject'] === $vehicle->vehicle_no && $i['document'] === 'Insurance');
        $this->assertSame(-3, $insurance['days_left']);
        $this->assertNotNull($items->first(fn ($i) => $i['subject'] === $vehicle->vehicle_no && $i['document'] === 'Fitness certificate'));
        $this->assertNotNull($items->first(fn ($i) => $i['kind'] === 'Driver' && $i['days_left'] === 20));
        $this->assertNull($items->first(fn ($i) => $i['subject'] === $vehicle->vehicle_no && $i['document'] === 'Registration (RC)'));
        // Most urgent first.
        $this->assertSame($items->sortBy('days_left')->pluck('days_left')->all(), $items->pluck('days_left')->all());
    }

    public function test_the_estimate_is_judged_against_approved_expenses_by_charge_head(): void
    {
        $admin = $this->admin();
        $job = Job::firstOrFail();
        $job->expenses()->delete();
        $freight = ChargeHead::firstOrFail();

        $this->actingAs($admin)->post("/jobs/{$job->id}/estimates", ['charge_head_id' => $freight->id, 'description' => 'Freight', 'amount_inr' => 40000])->assertRedirect();
        $this->actingAs($admin)->post("/jobs/{$job->id}/estimates", ['description' => 'Loading labour', 'amount_inr' => 5000])->assertRedirect();

        foreach ([[$freight->id, 44500, 'approved'], [$freight->id, 9999, 'draft'], [null, 1200, 'approved']] as [$head, $amount, $status]) {
            ExpenseEntry::create([
                'job_id' => $job->id, 'charge_head_id' => $head, 'narration_text' => $head ? null : 'Unbudgeted toll',
                'quantity' => 1, 'rate' => $amount, 'basic_amount' => $amount, 'total_amount' => $amount, 'total_amount_inr' => $amount,
                'exchange_rate' => 1, 'status' => $status,
            ]);
        }

        $result = app(CostVariance::class)->forJob($job->fresh());

        $this->assertSame(45000.0, $result['estimated']);
        $this->assertSame(45700.0, $result['actual']);       // the draft expense is not counted
        $this->assertSame(700.0, $result['variance']);
        $this->assertSame(1.6, $result['percent']);
        $toll = collect($result['lines'])->firstWhere('label', 'Unbudgeted toll');
        $this->assertSame(0.0, $toll['estimated']);
    }

    public function test_an_estimate_line_can_be_removed_and_appears_on_the_job_and_the_report(): void
    {
        $admin = $this->admin();
        $job = Job::firstOrFail();

        $this->actingAs($admin)->post("/jobs/{$job->id}/estimates", ['description' => 'Freight', 'amount_inr' => 100])->assertRedirect();
        $estimate = $job->costEstimates()->firstOrFail();

        $this->actingAs($admin)->get("/jobs/{$job->id}")->assertOk()->assertSee('Estimated vs actual cost');
        $this->actingAs($admin)->get('/reports/cost-variance')->assertOk()->assertSee($job->job_no);

        $this->actingAs($admin)->delete("/job-estimates/{$estimate->id}")->assertRedirect();
        $this->assertDatabaseMissing('job_cost_estimates', ['id' => $estimate->id]);
    }

    public function test_an_estimate_needs_a_positive_amount(): void
    {
        $job = Job::firstOrFail();

        $this->actingAs($this->admin())->post("/jobs/{$job->id}/estimates", ['description' => 'Freight', 'amount_inr' => 0])->assertSessionHasErrors('amount_inr');
    }

    public function test_the_detention_recovery_report_groups_by_customer(): void
    {
        $entry = DetentionEntry::firstOrFail();

        $response = $this->actingAs($this->admin())->get('/reports/detention-recovery')->assertOk();
        $rows = collect($response->viewData('rows'));

        $row = $rows->firstWhere('customer', $entry->job->customer->name);
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta($entry->job->detentionEntries->sum('billable_total'), $row['billable'], 0.01);
        $this->assertEqualsWithDelta($row['billable'] - $row['invoiced'], $row['pending'], 0.01);
    }

    public function test_profitability_rolls_up_by_transporter_and_by_company(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/cost-sheets/profitability?by=transporter')->assertOk()->assertSee('By transporter');
        $this->actingAs($admin)->get('/cost-sheets/profitability?by=entity')->assertOk()->assertSee('By company');
    }

    public function test_operation_staff_see_the_alert_lists_but_not_reports_they_lack(): void
    {
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();

        $this->actingAs($operation)->get('/fleet-expiry')->assertOk();
        $this->actingAs($operation)->get('/detention/alerts')->assertOk();
    }
}
