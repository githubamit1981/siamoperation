<?php

namespace Tests\Feature;

use App\Models\Job;
use App\Services\Jobs\SeaBooking;
use App\Support\ActionQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/** Freight forwarding phase 1: the carrier booking, its cut-offs, load type, freight terms and the house B/L series. */
class SeaBookingTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    public function test_the_booking_is_saved_and_shown_on_the_job(): void
    {
        $job = $this->makeJob('sea', 'export');

        $this->patch("/jobs/{$job->id}/sea-booking", [
            'load_type' => 'fcl', 'freight_terms' => 'prepaid', 'booking_no' => 'MAEU123456', 'booking_on' => now()->toDateString(),
            'booking_valid_until' => now()->addDays(10)->toDateString(), 'equipment_requested' => '2 x 40HC', 'empty_depot' => 'CWC Garden Reach',
            'si_cut_off_on' => now()->addDays(5)->toDateString(), 'vgm_cut_off_on' => now()->addDays(6)->toDateString(), 'cut_off_on' => now()->addDays(7)->toDateString(),
            'mawb_no' => 'MBL-777',
        ])->assertSessionHas('success');

        $job = $job->fresh();
        $this->assertSame('MAEU123456', $job->booking_no);
        $this->assertSame('MBL-777', $job->mawb_no);
        $this->assertSame('fcl', $job->load_type);

        $this->get("/jobs/{$job->id}")->assertOk()
            ->assertSee('Carrier booking')->assertSee('MAEU123456')->assertSee('2 x 40HC')
            ->assertSee('FCL (full container)')->assertSee('Freight prepaid')->assertSee('SI cut-off');

        $this->get("/jobs/{$job->id}/print/bl-draft")->assertOk()->assertSee('MAEU123456')->assertSee('Freight prepaid');
    }

    public function test_bad_values_are_refused_and_road_jobs_have_no_booking(): void
    {
        $job = $this->makeJob('sea', 'export');

        $this->patch("/jobs/{$job->id}/sea-booking", ['load_type' => 'bulk', 'freight_terms' => 'free'])->assertSessionHasErrors(['load_type', 'freight_terms']);
        $this->patch("/jobs/{$job->id}/sea-booking", ['booking_on' => now()->toDateString(), 'booking_valid_until' => now()->subDay()->toDateString()])->assertSessionHasErrors('booking_valid_until');

        $road = $this->makeJob('road', 'export');
        $this->patch("/jobs/{$road->id}/sea-booking", ['booking_no' => 'X'])->assertNotFound();
        $this->get("/jobs/{$road->id}")->assertOk()->assertDontSee('Carrier booking');
    }

    public function test_house_bl_numbers_come_from_the_company_series_without_duplicates(): void
    {
        $first = $this->makeJob('sea', 'export');
        $second = $this->makeJob('sea', 'export');
        $fy = preg_replace('/\D/', '', $first->financialYear->short_label);

        $this->post("/jobs/{$first->id}/hbl-number")->assertSessionHas('success');
        $this->assertSame("SLHBL{$fy}/0001", $first->fresh()->hbl_awb_cn_no);

        // A number typed by hand that the series would reach next is skipped, not repeated.
        $third = $this->makeJob('sea', 'export', ['hbl_awb_cn_no' => "SLHBL{$fy}/0002"]);
        $this->post("/jobs/{$second->id}/hbl-number")->assertSessionHas('success');
        $this->assertSame("SLHBL{$fy}/0003", $second->fresh()->hbl_awb_cn_no);

        // A job keeps the number it has.
        $this->post("/jobs/{$first->id}/hbl-number")->assertSessionHas('error');
        $this->assertSame("SLHBL{$fy}/0001", $first->fresh()->hbl_awb_cn_no);

        $this->assertTrue(app(SeaBooking::class)->hblTaken("SLHBL{$fy}/0002", $first->id));
        $this->assertFalse(app(SeaBooking::class)->hblTaken("SLHBL{$fy}/0002", $third->id));

        // An import carries the overseas agent's bill, which may repeat one of ours.
        $import = $this->makeJob('sea', 'import', ['hbl_awb_cn_no' => "SLHBL{$fy}/0001"]);
        $this->assertNotNull($import->id);
    }

    public function test_the_job_form_refuses_a_house_bl_number_already_on_another_sea_job(): void
    {
        $this->makeJob('sea', 'export', ['hbl_awb_cn_no' => 'HBL-1']);

        $this->post('/jobs', array_merge($this->jobPayload('sea', 'export'), ['hbl_awb_cn_no' => 'HBL-1']))->assertSessionHasErrors('hbl_awb_cn_no');
        $this->post('/jobs', array_merge($this->jobPayload('sea', 'export'), ['hbl_awb_cn_no' => 'HBL-2', 'load_type' => 'lcl', 'freight_terms' => 'collect']))->assertSessionHasNoErrors();
        $this->assertSame('collect', Job::latest('id')->first()->freight_terms);
    }

    public function test_si_and_vgm_cut_offs_alert_until_their_step_is_done(): void
    {
        $job = $this->makeJob('sea', 'export', ['si_cut_off_on' => now()->addDay(), 'vgm_cut_off_on' => now()->subDay()]);

        $alerts = app(SeaBooking::class)->alerts(auth()->user());
        $this->assertSame(1, $alerts['si_near']);
        $this->assertSame(1, $alerts['vgm_missed']);

        ActionQueue::forget(auth()->user());
        $keys = collect(ActionQueue::for(auth()->user()))->pluck('key')->all();
        $this->assertContains('si-cutoff-near', $keys);
        $this->assertContains('vgm-cutoff-missed', $keys);

        $job->update(['si_sent_on' => today(), 'vgm_no' => 'VGM-1']);
        $this->assertSame(['si_near' => 0, 'si_missed' => 0, 'vgm_near' => 0, 'vgm_missed' => 0], app(SeaBooking::class)->alerts(auth()->user()));

        // Once the vessel has sailed no cut-off is chased.
        $other = $this->makeJob('sea', 'export', ['si_cut_off_on' => now()->subDays(3), 'shipped_on_board_on' => now()->subDay()]);
        $this->assertSame(0, app(SeaBooking::class)->alerts(auth()->user())['si_missed']);
        $this->assertTrue(collect(app(SeaBooking::class)->cutOffs($other))->every(fn ($c) => $c['cleared']));
    }
}
