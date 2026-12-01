<?php

namespace Tests\Feature;

use App\Models\ExportRealisation;
use App\Models\Job;
use App\Models\Licence;
use App\Models\MasterShipment;
use App\Models\Port;
use App\Services\Accounts\ExportRealisations;
use App\Services\Jobs\BlRelease;
use App\Services\Jobs\ImportClearance;
use App\Support\ActionQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/**
 * An audit of how the pieces fit together: which panels each mode and direction gets, that the same fact is not asked
 * for twice, and that no feature contradicts another. Each test states the rule it protects.
 */
class ProcessAuditTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    private const PANELS = [
        'clearance' => 'Import clearance', 'duty' => 'Duty estimate', 'stages' => 'Export stages', 'bl' => 'Bill of lading / airway bill',
        'detention' => 'Container detention', 'insurance' => 'Cargo insurance', 'realisation' => 'Export realisation', 'licence' => 'Used against a licence?', 'legs' => 'Add a leg',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    private function licenceFor(Job $job): Licence
    {
        return Licence::create(['type' => 'advance_auth', 'licence_no' => 'L-' . $job->id, 'customer_id' => $job->customer_id, 'valid_to' => now()->addYear()]);
    }

    /** @return array<string, array{0: string, 1: string, 2: array<int, string>}> mode, direction, the panels that must appear */
    public static function matrix(): array
    {
        return [
            'road import' => ['road', 'import', ['clearance', 'duty', 'licence', 'legs']],
            'road export' => ['road', 'export', ['realisation', 'licence', 'legs']],
            'road domestic' => ['road', 'domestic', ['legs']],
            'sea import' => ['sea', 'import', ['clearance', 'duty', 'bl', 'detention', 'insurance', 'licence', 'legs']],
            'sea export' => ['sea', 'export', ['stages', 'bl', 'detention', 'insurance', 'realisation', 'licence', 'legs']],
            'air import' => ['air', 'import', ['clearance', 'duty', 'bl', 'insurance', 'licence', 'legs']],
            'air export' => ['air', 'export', ['stages', 'bl', 'insurance', 'realisation', 'licence', 'legs']],
            'rail import' => ['rail', 'import', ['clearance', 'duty', 'bl', 'insurance', 'licence', 'legs']],
            'rail export' => ['rail', 'export', ['stages', 'bl', 'insurance', 'realisation', 'licence', 'legs']],
        ];
    }

    #[DataProvider('matrix')]
    public function test_each_mode_and_direction_gets_exactly_its_own_panels(string $mode, string $type, array $expected): void
    {
        $job = $this->makeJob($mode, $type);
        $this->licenceFor($job);
        $this->flushSession();
        $page = $this->get("/jobs/{$job->id}")->assertOk();
        $html = $page->getContent();

        foreach (self::PANELS as $key => $marker) {
            in_array($key, $expected, true)
                ? $this->assertStringContainsString($marker, $html, "{$mode} {$type} should show the {$key} panel")
                : $this->assertStringNotContainsString($marker, $html, "{$mode} {$type} should not show the {$key} panel");
        }
    }

    #[DataProvider('modes')]
    public function test_every_mode_takes_a_unit_delivers_it_and_moves_the_job_on_by_itself(string $mode, string $unitNo): void
    {
        $job = $this->makeJob($mode, 'export');
        $this->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => $unitNo, 'weight_type' => 'KGS', 'status' => 'planned'])->assertSessionHasNoErrors();
        $unit = $job->vehicles()->firstOrFail();

        $this->assertGreaterThan(0, $unit->milestones()->count(), 'the mode\'s milestone chain was applied');
        $service = app(\App\Services\Jobs\MilestoneService::class);

        foreach ($unit->milestones()->orderBy('sequence')->get() as $milestone) {
            $service->complete($milestone, now()->toDateString(), null, null, null, $this->admin->id);
        }

        $this->assertSame('delivered', $unit->fresh()->status, "{$mode}: finishing the chain delivers the unit");

        $this->assertContains($job->fresh()->status, ['delivered', 'docs_pending', 'billing_pending'], "{$mode}: the job follows its only unit");
    }

    public static function modes(): array
    {
        return ['road' => ['road', 'WB74AB1234'], 'sea' => ['sea', 'CSQU3054383'], 'air' => ['air', 'PMC-4421'], 'rail' => ['rail', 'WGN 3300 1234']];
    }

    // ------------------------------------------------------------------------------------ BL: telex and waybill

    public function test_a_telex_or_waybill_bill_is_complete_once_released_and_never_flagged_for_surrender(): void
    {
        foreach (['telex', 'seaway'] as $type) {
            $job = $this->makeJob('sea', 'import', ['hbl_awb_cn_no' => "H-{$type}", 'discharge_on' => now()->subDays(3)]);
            $this->post("/jobs/{$job->id}/bl/issue", ['type' => $type])->assertSessionHas('success');
            $this->post("/jobs/{$job->id}/bl/release")->assertSessionHas('success');

            $this->assertNull(app(BlRelease::class)->nextStep($job->fresh()), "a {$type} bill has no surrender step");
            $this->post("/jobs/{$job->id}/bl/surrender")->assertSessionHas('error');
        }

        ActionQueue::forget($this->admin);
        $this->assertArrayNotHasKey('bl-surrender', collect(ActionQueue::for($this->admin))->keyBy('key')->all(), 'nothing to surrender, so nothing to chase');

        $original = $this->makeJob('sea', 'import', ['hbl_awb_cn_no' => 'H-orig', 'discharge_on' => now()->subDays(3)]);
        $this->post("/jobs/{$original->id}/bl/issue", ['type' => 'original']);
        $this->post("/jobs/{$original->id}/bl/release");
        $this->assertSame('surrender', app(BlRelease::class)->nextStep($original->fresh()));
        ActionQueue::forget($this->admin);
        $this->assertSame(1, collect(ActionQueue::for($this->admin))->keyBy('key')['bl-surrender']['count'], 'an original still out is chased');
    }

    // ----------------------------------------------------------------------------- legs do not repeat customs work

    public function test_customs_and_money_panels_belong_to_the_main_job_not_to_its_legs(): void
    {
        $sea = $this->makeJob('sea', 'import');
        $this->post("/jobs/{$sea->id}/legs", ['operation_type' => 'road', 'leg_label' => 'Port to factory']);
        $leg = Job::where('parent_job_id', $sea->id)->firstOrFail();
        $this->licenceFor($leg);
        $this->flushSession();

        $html = $this->get("/jobs/{$leg->id}")->assertOk()->getContent();
        foreach (['Import clearance', 'Duty estimate', 'Used against a licence?'] as $marker) {
            $this->assertStringNotContainsString($marker, $html, "a leg must not repeat: {$marker}");
        }

        $this->assertNull(app(ImportClearance::class)->demurrage($leg), 'no port clock on a leg');
    }

    public function test_a_leg_cannot_be_tracked_for_realisation_or_linked_to_a_licence(): void
    {
        $export = $this->makeJob('sea', 'export', ['sb_date' => now()->subDays(10), 'invoice_value' => 1000]);
        $this->post("/jobs/{$export->id}/legs", ['operation_type' => 'rail', 'leg_label' => 'Factory to port']);
        $leg = Job::where('parent_job_id', $export->id)->firstOrFail();
        $leg->update(['sb_date' => now()->subDays(10), 'invoice_value' => 1000]);

        $this->post("/jobs/{$leg->id}/realisation")->assertSessionHas('error');
        $this->assertSame(0, ExportRealisation::where('job_id', $leg->id)->count());

        $licence = $this->licenceFor($export);
        $this->post("/jobs/{$leg->id}/licence", ['licence_id' => $licence->id])->assertSessionHas('error');
        $this->post("/jobs/{$export->id}/licence", ['licence_id' => $licence->id])->assertSessionHas('success');
    }

    public function test_a_leg_does_not_show_the_shipping_bill_or_let_export_stage(): void
    {
        $road = $this->makeJob('road', 'export');
        $this->post("/jobs/{$road->id}/legs", ['operation_type' => 'sea', 'leg_label' => 'Ocean leg']);
        $leg = Job::where('parent_job_id', $road->id)->firstOrFail();

        $labels = collect(app(\App\Services\Jobs\ExportStages::class)->stages($leg))->pluck('label')->all();
        $this->assertNotContains('Shipping bill filed', $labels);
        $this->assertNotContains('Let export order', $labels);
        $this->assertContains('Gate-in at port / CFS', $labels, 'transport stages remain on a sea leg');
    }

    // --------------------------------------------------------------------------------- master shipment coherence

    public function test_one_master_carries_one_direction_and_one_pair_of_ports(): void
    {
        $master = MasterShipment::create(['master_no' => 'M-1', 'mode' => 'sea', 'status' => 'open', 'port_of_loading_id' => Port::first()->id, 'port_of_discharge_id' => Port::skip(1)->first()->id]);
        $export = $this->makeJob('sea', 'export');
        $import = $this->makeJob('sea', 'import');

        $this->post("/master-shipments/{$master->id}/jobs", ['job_id' => $export->id])->assertSessionHas('success');
        $this->post("/master-shipments/{$master->id}/jobs", ['job_id' => $import->id])->assertSessionHas('error');
        $this->assertNull($import->fresh()->master_shipment_id, 'an import cannot travel on an export master');

        $elsewhere = $this->makeJob('sea', 'export', ['port_of_loading_id' => Port::skip(2)->first()->id]);
        $this->post("/master-shipments/{$master->id}/jobs", ['job_id' => $elsewhere->id])->assertSessionHas('error');
        $this->assertSame(Port::skip(2)->first()->id, $elsewhere->fresh()->port_of_loading_id, 'the job\'s own port is never silently overwritten');
    }

    // ---------------------------------------------------------------- one fact, entered once

    public function test_the_container_leaving_the_port_stops_the_port_clock_and_starts_the_detention_clock_from_one_entry(): void
    {
        $line = \App\Models\Vendor::create(['code' => 'AU1', 'name' => 'Audit Line', 'is_active' => true]);
        \App\Models\PortFreeTimeRule::create(['vendor_id' => $line->id, 'free_days' => 3, 'rate_per_day' => 1000, 'detention_free_days' => 5, 'detention_rate_per_day' => 500, 'effective_from' => now()->subYear(), 'is_active' => true]);
        $job = $this->makeJob('sea', 'import', ['shipping_line_id' => $line->id, 'discharge_on' => now()->subDays(8), 'port_free_days' => 3, 'demurrage_per_day' => 1000]);

        foreach (['CSQU3054383', 'MSKU0000000'] as $i => $no) {
            $body = substr($no, 0, 10);
            $this->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => $no === 'MSKU0000000' ? 'MSKU' . '000000' . \App\Support\Iso6346::checkDigit('MSKU000000') : $no, 'weight_type' => 'KGS', 'status' => 'planned', 'equipment_out_on' => now()->subDays(4 - $i)->toDateString()])->assertSessionHasNoErrors();
        }

        $job = $job->fresh();
        $this->assertNull($job->cfs_out_on, 'nothing is stored twice');
        $this->assertSame(now()->subDays(3)->toDateString(), app(ImportClearance::class)->gateOutOn($job)->toDateString(), 'the last container to leave decides');
        $this->assertTrue(app(ImportClearance::class)->demurrage($job)['ended'], 'the port clock stopped');
        $this->assertTrue(collect(app(ImportClearance::class)->stages($job))->firstWhere('key', 'gate_out')['done']);
    }

    public function test_one_container_still_in_port_keeps_the_clock_running_and_a_recorded_gate_out_wins(): void
    {
        $job = $this->makeJob('sea', 'import', ['discharge_on' => now()->subDays(8), 'port_free_days' => 3, 'demurrage_per_day' => 1000]);
        $this->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => 'CSQU3054383', 'weight_type' => 'KGS', 'status' => 'planned', 'equipment_out_on' => now()->subDays(2)->toDateString()]);
        $this->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => 'CSQU3054383', 'weight_type' => 'KGS', 'status' => 'planned']);

        $this->assertNull(app(ImportClearance::class)->gateOutOn($job->fresh()), 'the second container is still in port');
        $this->assertTrue(app(ImportClearance::class)->demurrage($job->fresh())['running']);

        $job->update(['cfs_out_on' => now()->subDays(6)]);
        $this->assertSame(now()->subDays(6)->toDateString(), app(ImportClearance::class)->gateOutOn($job->fresh())->toDateString());

        $export = $this->makeJob('sea', 'export');
        $this->post("/jobs/{$export->id}/vehicles", ['vehicle_no' => 'CSQU3054383', 'weight_type' => 'KGS', 'status' => 'planned', 'equipment_out_on' => now()->subDays(2)->toDateString()]);
        $this->assertNull(app(ImportClearance::class)->gateOutOn($export->fresh()), 'on an export the empty pick-up is not a port gate-out');
    }

    // --------------------------------------------------------------------------------------------- closing

    public function test_a_job_cannot_be_closed_while_a_leg_is_still_open(): void
    {
        $sea = $this->makeJob('sea', 'import');
        $this->post("/jobs/{$sea->id}/legs", ['operation_type' => 'road']);
        $leg = Job::where('parent_job_id', $sea->id)->firstOrFail();

        $open = app(\App\Services\Jobs\JobClosure::class)->check($sea->fresh());
        $this->assertContains('Every leg closed', $open['open']);

        $leg->update(['status' => 'closed']);
        $this->assertNotContains('Every leg closed', app(\App\Services\Jobs\JobClosure::class)->check($sea->fresh())['open']);
    }

    // ------------------------------------------------------ one fact, whichever screen it was entered on

    private function completeMilestone(\App\Models\JobVehicle $unit, string $code, string $on): void
    {
        $milestone = $unit->milestones()->where('code', $code)->firstOrFail();
        app(\App\Services\Jobs\MilestoneService::class)->complete($milestone, $on, null, null, null, $this->admin->id);
    }

    public function test_export_stages_and_the_cut_off_alert_read_the_tracking_chain_when_the_job_field_is_empty(): void
    {
        $job = $this->makeJob('sea', 'export', ['cut_off_on' => now()->addDay()]);
        $this->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => 'CSQU3054383', 'weight_type' => 'KGS', 'status' => 'planned'])->assertSessionHasNoErrors();
        $unit = $job->vehicles()->firstOrFail();
        $stages = app(\App\Services\Jobs\ExportStages::class);
        $done = fn () => collect($stages->stages($job->fresh()))->keyBy('key');

        $this->assertFalse($done()['gate_in']['done']);
        $this->assertSame(1, $stages->cutOffDays($job->fresh()));

        $this->completeMilestone($unit, 'cfs_gate_in', now()->subDay()->toDateString());
        $this->assertTrue($done()['gate_in']['done'], 'gate-in was recorded as a milestone, so the stage shows it');
        $this->assertSame(now()->subDay()->toDateString(), $done()['gate_in']['on']->toDateString());
        $this->assertNull($stages->cutOffDays($job->fresh()), 'and the cut-off alert is satisfied');
        ActionQueue::forget($this->admin);
        $this->assertArrayNotHasKey('cutoff-near', collect(ActionQueue::for($this->admin))->keyBy('key')->all());

        $this->completeMilestone($unit, 'sob', now()->toDateString());
        $this->assertTrue($done()['shipped']['done']);

        $job->update(['gate_in_on' => now()->subDays(3)]);
        $this->assertSame(now()->subDays(3)->toDateString(), $done()['gate_in']['on']->toDateString(), 'a date entered on the job wins');
    }

    public function test_container_detention_on_a_sea_export_runs_from_the_empty_pickup_to_the_gate_in_milestones(): void
    {
        $line = \App\Models\Vendor::create(['code' => 'AU2', 'name' => 'Audit Line 2', 'is_active' => true]);
        \App\Models\PortFreeTimeRule::create(['vendor_id' => $line->id, 'free_days' => 3, 'rate_per_day' => 1000, 'detention_free_days' => 2, 'detention_rate_per_day' => 100, 'effective_from' => now()->subYear(), 'is_active' => true]);
        $job = $this->makeJob('sea', 'export', ['shipping_line_id' => $line->id]);
        $this->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => 'CSQU3054383', 'weight_type' => 'KGS', 'status' => 'planned'])->assertSessionHasNoErrors();
        $unit = $job->vehicles()->firstOrFail();
        $clock = fn () => app(\App\Services\Jobs\ContainerDetention::class)->status($unit->fresh('job'));

        $this->assertNull($clock(), 'nothing recorded yet');

        $this->completeMilestone($unit, 'empty_pickup', now()->subDays(5)->toDateString());
        $this->assertSame(4, $clock()['chargeable_days']);
        $this->assertTrue($clock()['running']);
        ActionQueue::forget($this->admin);
        $this->assertSame(1, collect(ActionQueue::for($this->admin))->keyBy('key')['container-detention-running']['count']);

        $this->completeMilestone($unit, 'cfs_gate_in', now()->subDays(3)->toDateString());
        $this->assertTrue($clock()['ended'], 'gate-in at the port brings the empty back');
        $this->assertEqualsWithDelta(100.0, $clock()['amount'], 0.01, '3 days held, 2 free, 1 chargeable at 100');
        ActionQueue::forget($this->admin);
        $this->assertArrayNotHasKey('container-detention-running', collect(ActionQueue::for($this->admin))->keyBy('key')->all());
    }
}
