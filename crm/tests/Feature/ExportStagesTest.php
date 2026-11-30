<?php

namespace Tests\Feature;

use App\Models\Job;
use App\Services\Jobs\ExportStages;
use App\Support\ActionQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/** Export stages: forwarding note, gate-in, stuffing, VGM, shipped on board, and the cut-off alert. */
class ExportStagesTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    private function stage(Job $job, array $data)
    {
        return $this->patch("/jobs/{$job->id}/export-stages", $data);
    }

    public function test_a_sea_export_saves_its_stages_and_shows_them_in_order(): void
    {
        $job = $this->makeJob('sea', 'export', ['sb_no' => 'SB55', 'sb_date' => now()->subDays(6), 'leo_date' => now()->subDay()]);

        $this->stage($job, [
            'forwarding_note_on' => now()->subDays(8)->toDateString(), 'gate_in_on' => now()->subDays(5)->toDateString(), 'stuffing_on' => now()->subDays(4)->toDateString(),
            'vgm_no' => 'VGM-9', 'vgm_weight' => 18250.5, 'vgm_on' => now()->subDays(3)->toDateString(), 'shipped_on_board_on' => now()->toDateString(), 'cfs_name' => 'Kolkata CFS',
        ])->assertSessionHas('success');

        $job->update(['si_sent_on' => now()->subDays(4)]);
        $job = $job->fresh();
        $this->assertSame('VGM-9', $job->vgm_no);
        $this->assertEqualsWithDelta(18250.5, (float) $job->vgm_weight, 0.001);

        $labels = collect(app(ExportStages::class)->stages($job))->pluck('label')->all();
        $this->assertSame(['Forwarding note', 'Shipping bill filed', 'Gate-in at port / CFS', 'Stuffing', 'Shipping instruction sent', 'VGM submitted', 'Let export order', 'Shipped on board'], $labels);
        $this->assertTrue(collect(app(ExportStages::class)->stages($job))->every(fn ($s) => $s['done']));

        $this->get("/jobs/{$job->id}")->assertOk()->assertSee('Export stages')->assertSee('VGM-9')->assertSee('Kolkata CFS');
    }

    public function test_air_and_rail_use_their_own_short_lists_and_ignore_sea_only_fields(): void
    {
        $air = $this->makeJob('air', 'export');
        $this->assertSame(['Shipping bill filed', 'Let export order', 'Flown'], collect(app(ExportStages::class)->stages($air))->pluck('label')->all());

        $this->stage($air, ['gate_in_on' => now()->toDateString(), 'vgm_no' => 'X', 'shipped_on_board_on' => now()->toDateString()])->assertSessionHas('success');
        $air = $air->fresh();
        $this->assertNull($air->gate_in_on, 'gate-in is a sea stage');
        $this->assertNull($air->vgm_no);
        $this->assertNotNull($air->shipped_on_board_on);

        $rail = $this->makeJob('rail', 'export');
        $this->assertSame('Dispatched', collect(app(ExportStages::class)->stages($rail))->last()['label']);
    }

    public function test_it_applies_only_to_sea_air_rail_exports(): void
    {
        $road = $this->makeJob('road', 'export');
        $import = $this->makeJob('sea', 'import');

        $this->stage($road, ['shipped_on_board_on' => now()->toDateString()])->assertSessionHas('error');
        $this->stage($import, ['gate_in_on' => now()->toDateString()])->assertSessionHas('error');
        $this->flushSession();
        $this->get("/jobs/{$road->id}")->assertOk()->assertDontSee('Export stages');
        $this->get("/jobs/{$import->id}")->assertOk()->assertDontSee('Export stages');
    }

    public function test_dates_must_be_in_order_and_the_vgm_weight_positive(): void
    {
        $job = $this->makeJob('sea', 'export', ['leo_date' => now()->subDays(2)]);

        $this->stage($job, ['gate_in_on' => now()->toDateString(), 'shipped_on_board_on' => now()->subDay()->toDateString()])->assertSessionHasErrors('shipped_on_board_on');
        $this->stage($job, ['stuffing_on' => now()->toDateString(), 'shipped_on_board_on' => now()->subDay()->toDateString()])->assertSessionHasErrors('shipped_on_board_on');
        $this->stage($job, ['shipped_on_board_on' => now()->subDays(5)->toDateString()])->assertSessionHas('error');
        $this->stage($job, ['vgm_weight' => 0])->assertSessionHasErrors('vgm_weight');
        $this->assertNull($job->fresh()->shipped_on_board_on);
    }

    public function test_the_shipping_bill_and_let_export_dates_are_not_changed_here(): void
    {
        $job = $this->makeJob('sea', 'export', ['sb_no' => 'SB1', 'leo_date' => now()->subDays(3)]);

        $this->stage($job, ['sb_no' => 'HACK', 'leo_date' => now()->toDateString(), 'gate_in_on' => now()->toDateString()])->assertSessionHas('success');
        $job = $job->fresh();
        $this->assertSame('SB1', $job->sb_no, 'the compliance-gated shipping bill is untouched');
        $this->assertSame(now()->subDays(3)->toDateString(), $job->leo_date->toDateString());
    }

    public function test_the_cut_off_alert_counts_near_and_missed_exports_and_clears_when_gated_in_or_shipped(): void
    {
        $near = $this->makeJob('sea', 'export', ['cut_off_on' => now()->addDay()]);
        $missed = $this->makeJob('sea', 'export', ['cut_off_on' => now()->subDay()]);
        $far = $this->makeJob('sea', 'export', ['cut_off_on' => now()->addDays(9)]);
        $import = $this->makeJob('sea', 'import', ['cut_off_on' => now()->addDay()]);
        ActionQueue::forget($this->admin);

        $keys = collect(ActionQueue::for($this->admin))->keyBy('key');
        $this->assertSame(1, $keys['cutoff-near']['count']);
        $this->assertSame(1, $keys['cutoff-missed']['count']);
        $this->assertSame(1, app(ExportStages::class)->cutOffDays($near));
        $this->assertSame(-1, app(ExportStages::class)->cutOffDays($missed));
        $this->assertNull(app(ExportStages::class)->cutOffDays($import));

        $this->stage($near, ['gate_in_on' => now()->toDateString()])->assertSessionHas('success');
        $missed->update(['shipped_on_board_on' => now()]);
        ActionQueue::forget($this->admin);
        $keys = collect(ActionQueue::for($this->admin))->keyBy('key');
        $this->assertArrayNotHasKey('cutoff-near', $keys->all());
        $this->assertArrayNotHasKey('cutoff-missed', $keys->all());
    }

    public function test_a_user_scoped_to_another_mode_cannot_change_the_stages_and_viewers_without_edit_cannot_see_the_button(): void
    {
        $job = $this->makeJob('sea', 'export');
        $road = $this->userNamed('road.admin@example.com');

        $this->actingAs($road)->patch("/jobs/{$job->id}/export-stages", ['gate_in_on' => now()->toDateString()])->assertNotFound();
        $this->assertNull($job->fresh()->gate_in_on);
        $this->actingAs($this->userNamed('sea.admin@example.com'))->get("/jobs/{$job->id}")->assertOk()->assertSee('Update stages');
    }
}
