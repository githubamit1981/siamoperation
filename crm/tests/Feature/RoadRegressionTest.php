<?php

namespace Tests\Feature;

use App\Models\Job;
use App\Models\User;
use App\Support\ActionQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/** Road is the mode in daily use: everything added for sea, air and rail must leave a road user's day untouched. */
class RoadRegressionTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    private User $road;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
        $this->road = $this->userNamed('road.admin@example.com');
    }

    public function test_a_road_user_books_edits_and_runs_a_road_export_from_the_forms(): void
    {
        $this->actingAs($this->road);
        $this->post('/jobs', $this->jobPayload('road', 'export'))->assertSessionHasNoErrors();
        $job = Job::latest('id')->firstOrFail();
        $this->assertSame('road', $job->operation_type);
        $this->get("/jobs/{$job->id}")->assertOk()->assertSee('Add LR');

        // The truck comes in through its LR, which carries the road job's customs and certificate details.
        $this->post('/lr/document', [
            'for_job_id' => $job->id, 'billing_entity_id' => $job->billing_entity_id, 'lr_date' => now()->toDateString(),
            'consignor_name' => 'Road Consignor', 'consignee_name' => 'Road Consignee', 'from_place' => 'KOLKATA', 'to_place' => 'PETRAPOLE',
            'vehicle_no' => 'wb74ab1234', 'weight_unit' => 'MTS', 'risk_type' => 'owner', 'freight_terms' => 'to_pay', 'fumigation_required' => 1,
        ])->assertSessionHasNoErrors();
        $unit = $job->vehicles()->firstOrFail();
        $this->assertSame('WB74AB1234', $unit->vehicle_no);
        $this->assertGreaterThan(0, $unit->milestones()->count());
        $this->assertTrue($job->fresh()->fumigation_required, 'the LR fills the job');

        // Editing the road job never clears what its LR set.
        $this->put("/jobs/{$job->id}", $this->jobPayload('road', 'export'))->assertSessionHasNoErrors();
        $this->assertTrue($job->fresh()->fumigation_required);
        $this->get("/vehicles/{$unit->id}/edit")->assertOk()->assertDontSee('Container left the port')->assertDontSee('Seal number');
    }

    public function test_the_road_job_page_and_the_form_show_no_sea_air_or_rail_fields_beyond_the_neutral_ones(): void
    {
        $this->actingAs($this->road);
        $this->post('/jobs', $this->jobPayload('road', 'domestic'))->assertSessionHasNoErrors();
        $job = Job::latest('id')->firstOrFail();
        $this->flushSession();

        $html = $this->get("/jobs/{$job->id}")->assertOk()->getContent();
        foreach (['Container detention', 'Export stages', 'Bill of lading / airway bill', 'Cargo insurance', 'Chargeable', 'Master bill'] as $sea) {
            $this->assertStringNotContainsString($sea, $html, "road job should not show: {$sea}");
        }
    }

    public function test_a_road_users_bell_and_menu_carry_nothing_from_other_modes(): void
    {
        // sea, air and export-money items exist in the system ...
        $this->makeJob('sea', 'export', ['cut_off_on' => now()->subDay()]);
        $this->makeJob('sea', 'import', ['discharge_on' => now()->subDays(3), 'bl_status' => 'released', 'bl_type' => 'original']);
        $this->makeJob('air', 'export', ['cut_off_on' => now()->subDay()]);

        // ... but the road user is told about none of them
        ActionQueue::forget($this->road);
        $keys = collect(ActionQueue::for($this->road))->pluck('key')->all();
        foreach (['cutoff-missed', 'cutoff-near', 'bl-surrender', 'bl-unreleased', 'container-detention-running', 'container-detention-ending', 'realisation-overdue', 'realisation-soon'] as $key) {
            $this->assertNotContains($key, $keys, "a road user should not see {$key}");
        }

        $menu = $this->actingAs($this->road)->get('/dashboard')->assertOk()->getContent();
        foreach (['Agent Ledger', 'Export Realisation'] as $finance) {
            $this->assertStringNotContainsString($finance, $menu, "{$finance} is finance-only");
        }
    }

    public function test_the_road_import_still_has_its_clearance_and_the_border_detention_still_works(): void
    {
        $job = $this->makeJob('road', 'import');
        $this->flushSession();

        $this->get("/jobs/{$job->id}")->assertOk()->assertSee('Import clearance')->assertDontSee('Container detention');
        $this->get('/detention')->assertOk();
        $this->get('/vehicles')->assertOk();
        $this->get('/lr')->assertOk();
    }
}
