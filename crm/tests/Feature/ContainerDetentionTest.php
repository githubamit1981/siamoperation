<?php

namespace Tests\Feature;

use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\PortFreeTimeRule;
use App\Models\Vendor;
use App\Services\Jobs\ContainerDetention;
use App\Support\ActionQueue;
use App\Support\Iso6346;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/** Equipment detention: the shipping line's per-day charge for a container kept outside the port after its free days. */
class ContainerDetentionTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    private function line(int $free = 7, float $rate = 1500): Vendor
    {
        $line = Vendor::create(['code' => 'SL' . (++self::$seq), 'name' => 'Line ' . self::$seq, 'is_active' => true]);
        PortFreeTimeRule::create(['vendor_id' => $line->id, 'free_days' => 5, 'rate_per_day' => 2000, 'detention_free_days' => $free, 'detention_rate_per_day' => $rate, 'effective_from' => now()->subYear(), 'is_active' => true]);

        return $line;
    }

    private function container(Job $job, array $extra = []): JobVehicle
    {
        $body = 'MSKU' . str_pad((string) (100000 + ++self::$seq), 6, '0', STR_PAD_LEFT);
        $number = $body . Iso6346::checkDigit($body);

        $this->post("/jobs/{$job->id}/vehicles", $extra + ['vehicle_no' => $number, 'weight_type' => 'KGS', 'status' => 'planned'])->assertSessionHasNoErrors();

        return $job->vehicles()->latest('id')->firstOrFail();
    }

    private function clock(JobVehicle $unit): ?array
    {
        return app(ContainerDetention::class)->status($unit->fresh('job'));
    }

    public function test_free_days_then_a_daily_rate_counting_the_day_the_container_left_as_day_one(): void
    {
        $job = $this->makeJob('sea', 'import', ['shipping_line_id' => $this->line(7, 1500)->id]);
        $unit = $this->container($job, ['equipment_out_on' => now()->subDays(9)->toDateString()]);

        $status = $this->clock($unit);
        $this->assertSame(7, $status['free_days']);
        $this->assertSame(10, $status['held_days'], 'days 1 to 10 inclusive');
        $this->assertSame(3, $status['chargeable_days']);
        $this->assertEqualsWithDelta(4500.0, $status['amount'], 0.01);
        $this->assertTrue($status['running']);
        $this->assertSame(now()->subDays(3)->toDateString(), $status['last_free_day']->toDateString(), 'the seventh day');
    }

    public function test_inside_free_days_nothing_is_charged_and_the_clock_stops_when_the_empty_returns(): void
    {
        $job = $this->makeJob('sea', 'import', ['shipping_line_id' => $this->line(7, 1500)->id]);
        $inside = $this->container($job, ['equipment_out_on' => now()->subDays(3)->toDateString()]);
        $status = $this->clock($inside);
        $this->assertSame(0, $status['chargeable_days']);
        $this->assertFalse($status['running']);
        $this->assertSame(3, $status['days_left']);

        $late = $this->container($job, ['equipment_out_on' => now()->subDays(20)->toDateString(), 'equipment_in_on' => now()->subDays(10)->toDateString()]);
        $status = $this->clock($late);
        $this->assertTrue($status['ended']);
        $this->assertFalse($status['running']);
        $this->assertSame(11, $status['held_days']);
        $this->assertSame(4, $status['chargeable_days']);
        $this->assertEqualsWithDelta(6000.0, $status['amount'], 0.01);
    }

    public function test_terms_typed_on_the_job_beat_the_lines_rule_and_no_terms_means_no_clock(): void
    {
        $job = $this->makeJob('sea', 'export', ['shipping_line_id' => $this->line(7, 1500)->id]);
        $unit = $this->container($job, ['equipment_out_on' => now()->subDays(5)->toDateString()]);
        $this->assertSame(0, $this->clock($unit)['chargeable_days']);

        $this->patch("/jobs/{$job->id}/equipment-terms", ['shipping_line_id' => $job->shipping_line_id, 'equipment_free_days' => 2, 'equipment_rate_per_day' => 900])->assertSessionHas('success');
        $status = $this->clock($unit);
        $this->assertSame(2, $status['free_days']);
        $this->assertSame(4, $status['chargeable_days']);
        $this->assertEqualsWithDelta(3600.0, $status['amount'], 0.01);

        $bare = $this->makeJob('sea', 'import');
        $this->assertNull($this->clock($this->container($bare, ['equipment_out_on' => now()->subDays(30)->toDateString()])), 'no line and no typed days: nothing to count against');
    }

    public function test_the_rule_for_the_line_and_container_type_is_the_one_used(): void
    {
        $line = $this->line(7, 1500);
        PortFreeTimeRule::create(['vendor_id' => $line->id, 'unit_type' => '40HC', 'free_days' => 5, 'rate_per_day' => 2000, 'detention_free_days' => 3, 'detention_rate_per_day' => 2500, 'effective_from' => now()->subYear(), 'is_active' => true]);

        $job = $this->makeJob('sea', 'import', ['shipping_line_id' => $line->id]);
        $unit = $this->container($job, ['vehicle_size' => '40HC', 'equipment_out_on' => now()->subDays(5)->toDateString()]);

        $this->assertSame(3, $this->clock($unit)['free_days'], 'the container-type rule is more specific');
        $this->assertEqualsWithDelta(2500.0, $this->clock($unit)['rate'], 0.01);
    }

    public function test_the_return_date_cannot_precede_the_out_date_and_only_sea_units_keep_these_fields(): void
    {
        $job = $this->makeJob('sea', 'import');
        $body = 'MSKU' . str_pad((string) (100000 + ++self::$seq), 6, '0', STR_PAD_LEFT);
        $this->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => $body . Iso6346::checkDigit($body), 'weight_type' => 'KGS', 'status' => 'planned',
            'equipment_out_on' => now()->toDateString(), 'equipment_in_on' => now()->subDay()->toDateString()])->assertSessionHasErrors('equipment_in_on');

        $air = $this->makeJob('air', 'import');
        $this->post("/jobs/{$air->id}/vehicles", ['vehicle_no' => 'PMC-1', 'weight_type' => 'KGS', 'status' => 'planned', 'equipment_out_on' => now()->toDateString(), 'depot_name' => 'X'])->assertSessionHasNoErrors();
        $this->assertNull($air->vehicles()->firstOrFail()->equipment_out_on);
        $this->assertNull($air->vehicles()->firstOrFail()->depot_name);
        $this->patch("/jobs/{$air->id}/equipment-terms", ['equipment_free_days' => 3])->assertSessionHas('error');
    }

    public function test_the_job_page_lists_each_container_with_its_charge_and_the_edit_form_takes_the_dates(): void
    {
        $job = $this->makeJob('sea', 'import', ['shipping_line_id' => $this->line(7, 1500)->id]);
        $unit = $this->container($job, ['equipment_out_on' => now()->subDays(9)->toDateString(), 'depot_name' => 'Haldia Depot']);

        $this->get("/jobs/{$job->id}")->assertOk()->assertSee('Container detention')->assertSee('Haldia Depot')->assertSee('running')->assertSee('4,500');
        $this->get("/vehicles/{$unit->id}/edit")->assertOk()->assertSee('Container left the port / CFS on')->assertSee('Empty returned to the depot on');

        $export = $this->makeJob('sea', 'export');
        $this->get("/jobs/{$export->id}/vehicles/create")->assertOk()->assertSee('Empty container picked up on')->assertSee('Gated in at the port on');

        $road = $this->makeJob('road', 'import');
        $this->get("/jobs/{$road->id}")->assertOk()->assertDontSee('Container detention');
    }

    public function test_the_bell_counts_containers_running_and_about_to_run_and_clears_when_returned(): void
    {
        $job = $this->makeJob('sea', 'import', ['shipping_line_id' => $this->line(7, 1500)->id]);
        $running = $this->container($job, ['equipment_out_on' => now()->subDays(9)->toDateString()]);
        $this->container($job, ['equipment_out_on' => now()->subDays(6)->toDateString()]);   // day 7: last free day, 0 left
        $this->container($job, ['equipment_out_on' => now()->subDays(1)->toDateString()]);   // 5 days left: no alert
        ActionQueue::forget($this->admin);

        $keys = collect(ActionQueue::for($this->admin))->keyBy('key');
        $this->assertSame(1, $keys['container-detention-running']['count']);
        $this->assertSame(1, $keys['container-detention-ending']['count']);

        $this->put("/vehicles/{$running->id}", ['vehicle_no' => $running->vehicle_no, 'weight_type' => 'KGS', 'status' => 'planned', 'equipment_out_on' => $running->equipment_out_on->toDateString(), 'equipment_in_on' => now()->toDateString()])->assertSessionHasNoErrors();
        ActionQueue::forget($this->admin);
        $this->assertArrayNotHasKey('container-detention-running', collect(ActionQueue::for($this->admin))->keyBy('key')->all());
    }

    public function test_a_user_scoped_to_another_mode_cannot_set_the_terms(): void
    {
        $job = $this->makeJob('sea', 'import');
        $this->actingAs($this->userNamed('road.admin@example.com'))->patch("/jobs/{$job->id}/equipment-terms", ['equipment_free_days' => 9])->assertNotFound();
        $this->assertNull($job->fresh()->equipment_free_days);
    }

    public function test_the_master_screen_takes_the_detention_terms_for_a_rule(): void
    {
        $this->get('/masters/port-free-time')->assertOk()->assertSee('Detention free days');
        $this->get('/masters/port-free-time/create')->assertOk()->assertSee('Container detention free days');
    }
}
