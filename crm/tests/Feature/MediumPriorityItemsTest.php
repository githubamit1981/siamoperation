<?php

namespace Tests\Feature;

use App\Models\CargoInsurance;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Job;
use App\Models\Licence;
use App\Services\Jobs\Licences;
use App\Support\ActionQueue;
use App\Support\ChargeableWeight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/** Air chargeable weight, dangerous goods and reefer cargo, marine insurance, and duty-exemption licences. */
class MediumPriorityItemsTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    // ------------------------------------------------------------------------------- M-1 chargeable weight

    public function test_chargeable_weight_is_the_greater_of_gross_and_volumetric_rounded_up_to_half_a_kilo(): void
    {
        $light = $this->makeJob('air', 'export', ['gross_weight' => 100, 'volume' => 1.0]);
        $result = ChargeableWeight::for($light->fresh());
        $this->assertSame('volumetric', $result['basis']);
        $this->assertEqualsWithDelta(167.0, $result['chargeable_kg'], 0.001, '166.67 kg rounds up to 167');

        $heavy = $this->makeJob('air', 'export', ['gross_weight' => 500, 'volume' => 1.0]);
        $this->assertSame('gross', ChargeableWeight::for($heavy->fresh())['basis']);
        $this->assertEqualsWithDelta(500.0, ChargeableWeight::for($heavy->fresh())['chargeable_kg'], 0.001);

        $this->assertEqualsWithDelta(100.5, ChargeableWeight::roundUpToHalf(100.1), 0.001);
        $this->assertEqualsWithDelta(100.0, ChargeableWeight::roundUpToHalf(100.0), 0.001);
        $this->assertEqualsWithDelta(101.0, ChargeableWeight::roundUpToHalf(100.6), 0.001);
    }

    public function test_tonnes_are_converted_and_a_job_with_no_weight_or_volume_has_none(): void
    {
        $tonnes = $this->makeJob('air', 'export', ['gross_weight' => 2, 'weight_type' => 'MTS', 'volume' => 0.5]);
        $this->assertEqualsWithDelta(2000.0, ChargeableWeight::for($tonnes->fresh())['chargeable_kg'], 0.001);

        $this->assertNull(ChargeableWeight::for($this->makeJob('air', 'export')->fresh()));
    }

    public function test_the_air_job_page_and_the_airway_bill_show_it_and_a_sea_job_does_not(): void
    {
        $air = $this->makeJob('air', 'export', ['gross_weight' => 100, 'volume' => 1.0, 'hbl_awb_cn_no' => 'H1']);
        $this->flushSession();
        $this->get("/jobs/{$air->id}")->assertOk()->assertSee('Chargeable 167 kg (volumetric)');
        $this->get("/jobs/{$air->id}/print/awb-draft")->assertOk()->assertSee('167 kg')->assertSee('greater of gross and volumetric');

        $sea = $this->makeJob('sea', 'export', ['gross_weight' => 100, 'volume' => 1.0]);
        $this->flushSession();
        $this->get("/jobs/{$sea->id}")->assertOk()->assertDontSee('Chargeable 167');
    }

    // --------------------------------------------------------------------------- M-2 dangerous goods and reefer

    private function book(array $overrides): \Illuminate\Testing\TestResponse
    {
        return $this->post('/jobs', $this->jobPayload('sea', 'export', $overrides));
    }

    public function test_dangerous_goods_need_an_imo_class_and_a_un_number_in_the_right_shape(): void
    {
        $this->book(['is_dangerous' => 1])->assertSessionHasErrors(['imo_class', 'un_number']);
        $this->book(['is_dangerous' => 1, 'imo_class' => '12', 'un_number' => 'UN1263'])->assertSessionHasErrors('imo_class');
        $this->book(['is_dangerous' => 1, 'imo_class' => '3', 'un_number' => 'UN12'])->assertSessionHasErrors('un_number');
        $this->assertSame(0, Job::where('is_dangerous', true)->count());

        $this->book(['is_dangerous' => 1, 'imo_class' => '4.1', 'un_number' => 'un 1325'])->assertSessionHasNoErrors();
        $job = Job::latest('id')->firstOrFail();
        $this->assertTrue($job->is_dangerous);
        $this->assertSame('4.1', $job->imo_class);
        $this->assertSame('UN1325', $job->un_number, 'normalised');
    }

    public function test_reefer_cargo_needs_a_temperature_within_range(): void
    {
        $this->book(['is_reefer' => 1])->assertSessionHasErrors('reefer_temp_c');
        $this->book(['is_reefer' => 1, 'reefer_temp_c' => -80])->assertSessionHasErrors('reefer_temp_c');
        $this->book(['is_reefer' => 1, 'reefer_temp_c' => -18.5])->assertSessionHasNoErrors();

        $job = Job::latest('id')->firstOrFail();
        $this->assertTrue($job->is_reefer);
        $this->assertEqualsWithDelta(-18.5, (float) $job->reefer_temp_c, 0.001);
    }

    public function test_unticking_a_box_on_edit_clears_it_and_its_details_and_the_other_boxes_can_be_cleared_too(): void
    {
        $this->book(['is_dangerous' => 1, 'imo_class' => '3', 'un_number' => 'UN1263', 'is_reefer' => 1, 'reefer_temp_c' => 4, 'fumigation_required' => 1, 'phyto_required' => 1]);
        $job = Job::latest('id')->firstOrFail();
        $this->assertTrue($job->fumigation_required);

        $this->put("/jobs/{$job->id}", $this->jobPayload('sea', 'export', ['imo_class' => '3', 'un_number' => 'UN1263', 'phyto_required' => 1]))->assertSessionHasNoErrors();

        $job = $job->fresh();
        $this->assertFalse($job->is_dangerous);
        $this->assertNull($job->imo_class);
        $this->assertNull($job->un_number);
        $this->assertFalse($job->is_reefer);
        $this->assertNull($job->reefer_temp_c);
        $this->assertFalse($job->fumigation_required, 'an unticked box used to stay ticked');
        $this->assertTrue($job->phyto_required);
    }

    public function test_the_documents_print_the_special_cargo_wording_and_ordinary_cargo_prints_nothing(): void
    {
        $this->book(['is_dangerous' => 1, 'imo_class' => '3', 'un_number' => 'UN1263', 'is_reefer' => 1, 'reefer_temp_c' => 4]);
        $special = Job::latest('id')->firstOrFail();

        foreach (['shipping-instruction', 'cargo-declaration', 'bl-draft', 'packing-list'] as $doc) {
            $this->get("/jobs/{$special->id}/print/{$doc}")->assertOk()->assertSee('DANGEROUS GOODS')->assertSee('IMO class 3')->assertSee('UN1263')->assertSee('REFRIGERATED CARGO')->assertSee('+4');
        }

        $plain = $this->makeJob('sea', 'export');
        $this->get("/jobs/{$plain->id}/print/shipping-instruction")->assertOk()->assertDontSee('DANGEROUS GOODS')->assertDontSee('REFRIGERATED CARGO');

        $this->get("/jobs/{$special->id}")->assertOk()->assertSee('DG 3')->assertSee('Reefer +4');
    }

    public function test_the_job_form_has_the_fields(): void
    {
        $this->get('/jobs/create')->assertOk()->assertSee('Dangerous goods')->assertSee('IMO class')->assertSee('UN number')->assertSee('Refrigerated (reefer) cargo');
    }

    // --------------------------------------------------------------------------------- M-3 cargo insurance

    private function policy(array $overrides = []): array
    {
        return $overrides + ['insurer' => 'New India Assurance', 'policy_no' => 'MC/2026/' . (++self::$seq), 'clauses' => 'ICC (A)', 'sum_insured' => 1100000, 'currency_id' => Currency::where('code', 'INR')->value('id'), 'premium' => 2750, 'covered_from' => now()->toDateString(), 'covered_to' => now()->addDays(40)->toDateString()];
    }

    public function test_a_policy_is_recorded_shown_and_removed(): void
    {
        $job = $this->makeJob('sea', 'export');
        $this->post("/jobs/{$job->id}/insurance", $this->policy(['policy_no' => 'MC/9']))->assertSessionHas('success');

        $policy = CargoInsurance::firstOrFail();
        $this->assertSame($job->id, $policy->job_id);
        $this->flushSession();
        $this->get("/jobs/{$job->id}")->assertOk()->assertSee('Cargo insurance')->assertSee('MC/9')->assertSee('New India Assurance')->assertSee('1,100,000.00');

        $this->delete("/jobs/{$job->id}/insurance/{$policy->id}")->assertSessionHas('success');
        $this->assertSame(0, CargoInsurance::count());
    }

    public function test_bad_policies_are_refused_and_markup_is_stripped(): void
    {
        $job = $this->makeJob('sea', 'export');
        $this->post("/jobs/{$job->id}/insurance", $this->policy(['sum_insured' => 0]))->assertSessionHasErrors('sum_insured');
        $this->post("/jobs/{$job->id}/insurance", $this->policy(['covered_to' => now()->subDay()->toDateString()]))->assertSessionHasErrors('covered_to');
        $this->post("/jobs/{$job->id}/insurance", ['insurer' => 'X'])->assertSessionHasErrors('policy_no');
        $this->post("/jobs/{$job->id}/insurance", $this->policy(['remarks' => '<b>ok</b>']))->assertSessionHasNoErrors();
        $this->assertSame('ok', CargoInsurance::firstOrFail()->remarks);
    }

    public function test_the_page_warns_when_cover_ends_before_the_expected_arrival(): void
    {
        $job = $this->makeJob('sea', 'import', ['eta' => now()->addDays(30)]);
        $this->post("/jobs/{$job->id}/insurance", $this->policy(['covered_to' => now()->addDays(10)->toDateString()]));
        $this->flushSession();

        $this->get("/jobs/{$job->id}")->assertOk()->assertSee('Cover ends before the expected arrival');
    }

    public function test_insurance_is_for_non_road_jobs_and_respects_scope(): void
    {
        $road = $this->makeJob('road', 'export');
        $this->get("/jobs/{$road->id}")->assertOk()->assertDontSee('Cargo insurance');

        $sea = $this->makeJob('sea', 'export');
        $this->actingAs($this->userNamed('road.admin@example.com'))->post("/jobs/{$sea->id}/insurance", $this->policy())->assertNotFound();
        $this->actingAs($this->userNamed('sea.admin@example.com'))->post("/jobs/{$sea->id}/insurance", $this->policy())->assertSessionHas('success');

        $policy = CargoInsurance::firstOrFail();
        $this->assertDatabaseHas('activity_logs', ['auditable_type' => CargoInsurance::class, 'auditable_id' => $policy->id]);
    }

    // ------------------------------------------------------------------------------------------ M-5 licences

    private function licence(array $overrides = []): Licence
    {
        $this->post('/licences', $overrides + [
            'type' => 'advance_auth', 'licence_no' => '03100' . (++self::$seq), 'customer_id' => Customer::firstOrFail()->id,
            'issued_on' => now()->subMonths(3)->toDateString(), 'valid_to' => now()->addMonths(9)->toDateString(), 'import_limit_inr' => 5000000, 'export_obligation_inr' => 8000000,
        ])->assertSessionHasNoErrors();

        return Licence::latest('id')->firstOrFail();
    }

    public function test_a_licence_is_created_with_a_unique_number_and_sensible_dates(): void
    {
        $licence = $this->licence(['licence_no' => 'AA-1', 'remarks' => '<i>note</i>']);
        $this->assertSame('note', $licence->remarks);

        $this->post('/licences', ['type' => 'epcg', 'licence_no' => 'AA-1', 'customer_id' => $licence->customer_id])->assertSessionHasErrors('licence_no');
        $this->post('/licences', ['type' => 'epcg', 'licence_no' => 'AA-2', 'customer_id' => $licence->customer_id, 'issued_on' => '2026-05-01', 'valid_to' => '2026-04-01'])->assertSessionHasErrors('valid_to');
        $this->post('/licences', ['type' => 'nonsense', 'licence_no' => 'AA-3', 'customer_id' => $licence->customer_id])->assertSessionHasErrors('type');
    }

    public function test_imports_and_exports_are_totalled_against_the_limit_and_the_obligation(): void
    {
        $licence = $this->licence();
        $import = $this->makeJob('sea', 'import', ['invoice_value' => 1000, 'exchange_rate' => 84]);
        $export = $this->makeJob('sea', 'export', ['invoice_value' => 20000, 'exchange_rate' => 84]);
        $this->post("/jobs/{$import->id}/licence", ['licence_id' => $licence->id])->assertSessionHas('success');
        $this->post("/jobs/{$export->id}/licence", ['licence_id' => $licence->id])->assertSessionHas('success');

        $use = app(Licences::class)->utilisation($licence);
        $this->assertEqualsWithDelta(84000.0, $use['imports_inr'], 0.01);
        $this->assertEqualsWithDelta(1680000.0, $use['exports_inr'], 0.01);
        $this->assertEqualsWithDelta(5000000 - 84000, $use['import_remaining'], 0.01);
        $this->assertEqualsWithDelta(8000000 - 1680000, $use['export_remaining'], 0.01);
        $this->assertEqualsWithDelta(21.0, $use['export_percent'], 0.01);

        $this->get("/licences/{$licence->id}")->assertOk()->assertSee($import->job_no)->assertSee($export->job_no)->assertSee('21%');
        $this->get('/licences')->assertOk()->assertSee($licence->licence_no);
    }

    public function test_a_job_can_only_be_linked_to_its_own_customers_open_licence_and_only_import_or_export(): void
    {
        $licence = $this->licence();
        $other = Customer::where('id', '!=', $licence->customer_id)->firstOrFail();
        $foreign = $this->makeJob('sea', 'import');
        $foreign->update(['customer_id' => $other->id]);
        $this->post("/jobs/{$foreign->id}/licence", ['licence_id' => $licence->id])->assertSessionHas('error');

        $domestic = $this->makeJob('road', 'domestic');
        $this->post("/jobs/{$domestic->id}/licence", ['licence_id' => $licence->id])->assertSessionHas('error');

        $licence->update(['is_closed' => true]);
        $job = $this->makeJob('sea', 'export');
        $this->post("/jobs/{$job->id}/licence", ['licence_id' => $licence->id])->assertSessionHas('error');
        $this->assertNull($job->fresh()->licence_id);

        $licence->update(['is_closed' => false]);
        $this->post("/jobs/{$job->id}/licence", ['licence_id' => $licence->id])->assertSessionHas('success');
        $this->post("/jobs/{$job->id}/licence", ['licence_id' => ''])->assertSessionHas('success');
        $this->assertNull($job->fresh()->licence_id, 'a blank choice unlinks');
    }

    public function test_the_status_and_bell_alerts_follow_the_dates_the_limit_and_closure(): void
    {
        $expired = $this->licence(['valid_to' => now()->subDays(3)->toDateString()]);
        $expiring = $this->licence(['valid_to' => now()->addDays(20)->toDateString()]);
        $closed = $this->licence(['valid_to' => now()->subDays(30)->toDateString(), 'is_closed' => 1]);
        $over = $this->licence(['import_limit_inr' => 1000]);
        $this->post('/jobs/' . $this->makeJob('sea', 'import', ['invoice_value' => 100, 'exchange_rate' => 84])->id . '/licence', ['licence_id' => $over->id]);

        $service = app(Licences::class);
        $this->assertSame('expired', $service->status($expired));
        $this->assertSame('expiring', $service->status($expiring));
        $this->assertSame('closed', $service->status($closed));
        $this->assertSame('active', $service->status($over));

        ActionQueue::forget($this->admin);
        $keys = collect(ActionQueue::for($this->admin))->keyBy('key');
        $this->assertSame(1, $keys['licence-expired']['count'], 'a closed licence is not counted');
        $this->assertSame(1, $keys['licence-expiring']['count']);
        $this->assertSame(1, $keys['licence-over-limit']['count']);
    }

    public function test_a_licence_with_jobs_cannot_be_deleted_and_an_empty_one_can(): void
    {
        $licence = $this->licence();
        $job = $this->makeJob('sea', 'export');
        $this->post("/jobs/{$job->id}/licence", ['licence_id' => $licence->id]);

        $this->delete("/licences/{$licence->id}")->assertSessionHas('error');
        $this->assertNotNull(Licence::find($licence->id));

        $this->post("/jobs/{$job->id}/licence", ['licence_id' => '']);
        $this->delete("/licences/{$licence->id}")->assertSessionHas('success');
        $this->assertNull(Licence::find($licence->id));
    }

    public function test_the_job_page_offers_the_licence_only_to_imports_and_exports_and_a_scoped_user_cannot_link_another_modes_job(): void
    {
        $licence = $this->licence();
        $export = $this->makeJob('sea', 'export');
        $this->flushSession();
        $this->get("/jobs/{$export->id}")->assertOk()->assertSee('Used against a licence?');

        $domestic = $this->makeJob('road', 'domestic');
        $this->flushSession();
        $this->get("/jobs/{$domestic->id}")->assertOk()->assertDontSee('Used against a licence?');

        $this->actingAs($this->userNamed('road.admin@example.com'))->post("/jobs/{$export->id}/licence", ['licence_id' => $licence->id])->assertNotFound();
        $this->assertDatabaseHas('activity_logs', ['auditable_type' => Licence::class, 'auditable_id' => $licence->id]);
    }
}
