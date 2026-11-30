<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\Incoterm;
use App\Models\Job;
use App\Models\User;
use App\Services\Documents\JobDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Shipping documents printed from a job: the right ones for each mode, filled from the job, as print pages and PDF. */
class JobDocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin);
    }

    /** A job with a cargo description, weights, a vessel and one unit. */
    private function job(string $mode, string $type = 'export'): Job
    {
        $this->post('/jobs', [
            'job_date' => now()->toDateString(), 'financial_year_id' => FinancialYear::where('is_current', true)->value('id'),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'), 'shipment_type' => $type, 'operation_type' => $mode,
            'customer_id' => Customer::firstOrFail()->id, 'quotation_id' => $this->approvedQuotationId(Customer::firstOrFail()->id, $mode, $type), 'weight_type' => 'KGS', 'exchange_rate' => 1, 'status' => 'confirmed',
            'item_details' => 'Handloom cotton fabric in rolls', 'gross_weight' => 21500, 'net_weight' => 21000, 'no_of_packages' => 480, 'packing_type' => 'Cartons',
            'vessel_name' => 'MV Ocean Star', 'voyage_no' => 'V-220', 'hbl_awb_cn_no' => 'HBL778899', 'mawb_no' => '098-12345678', 'carrier_name' => 'Air India',
            'etd' => '2026-10-10', 'incoterm_id' => Incoterm::where('code', 'CIF')->value('id'), 'customer_order_no' => 'PO-7788', 'remarks' => 'Keep dry',
        ])->assertSessionHasNoErrors();

        $job = Job::latest('id')->firstOrFail();
        $job->vehicles()->create(['vehicle_no' => $mode === 'sea' ? 'CSQU3054383' : 'UNIT-1', 'vehicle_size' => '40HC', 'seal_no' => 'SL9911', 'unit_ref' => 'BKG-5566', 'weight' => 21500, 'no_of_packages' => 480, 'weight_type' => 'KGS', 'status' => 'planned']);

        return $job;
    }

    public function test_each_mode_and_direction_is_offered_only_the_documents_that_suit_it(): void
    {
        $docs = app(JobDocuments::class);

        $this->assertSame(['packing-list', 'shipping-instruction', 'cargo-declaration', 'bl-draft'], array_keys($docs->available($this->job('sea'))));
        $this->assertSame(['packing-list', 'shipping-instruction', 'cargo-declaration', 'awb-draft'], array_keys($docs->available($this->job('air'))));
        $this->assertSame(['packing-list', 'shipping-instruction', 'cargo-declaration'], array_keys($docs->available($this->job('rail'))));
        $this->assertSame(['packing-list', 'cargo-declaration', 'delivery-order', 'bl-draft'], array_keys($docs->available($this->job('sea', 'import'))));
        $this->assertSame(['packing-list', 'cargo-declaration'], array_keys($docs->available($this->job('road'))));
        $this->assertSame(['packing-list'], array_keys($docs->available($this->job('road', 'domestic'))));
    }

    public function test_the_packing_list_carries_the_units_totals_and_goods(): void
    {
        $job = $this->job('sea');

        $this->get("/jobs/{$job->id}/print/packing-list")->assertOk()->assertSee('Packing list')->assertSee($job->job_no)->assertSee('CSQU3054383')->assertSee('SL9911')->assertSee('40HC')
            ->assertSee('Handloom cotton fabric in rolls')->assertSee('480')->assertSee('21,500')->assertSee('Cartons')->assertSee('PO-7788');
    }

    public function test_the_shipping_instruction_names_the_carrier_booking_and_freight_terms(): void
    {
        $job = $this->job('sea');

        $this->get("/jobs/{$job->id}/print/shipping-instruction")->assertOk()->assertSee('BKG-5566')->assertSee('Air India')->assertSee('Freight prepaid')->assertSee('Keep dry')
            ->assertSee('three originals');

        $job->update(['incoterm_id' => Incoterm::where('code', 'FOB')->value('id')]);
        $this->get("/jobs/{$job->id}/print/shipping-instruction")->assertSee('Freight collect');
    }

    public function test_the_bill_of_lading_draft_is_marked_draft_with_the_vessel_and_containers(): void
    {
        $job = $this->job('sea');

        $this->get("/jobs/{$job->id}/print/bl-draft")->assertOk()->assertSee('DRAFT')->assertSee('MV Ocean Star')->assertSee('V-220')->assertSee('HBL778899')->assertSee('CSQU3054383 / SL9911')->assertSee('Three (3)');
    }

    public function test_the_airway_bill_draft_shows_the_master_and_house_numbers_and_the_flight(): void
    {
        $job = $this->job('air');

        $this->get("/jobs/{$job->id}/print/awb-draft")->assertOk()->assertSee('DRAFT')->assertSee('098-12345678')->assertSee('HBL778899')->assertSee('BKG-5566')->assertSee('480');
    }

    public function test_the_delivery_order_uses_the_clearance_details_of_an_import(): void
    {
        $job = $this->job('sea', 'import');
        $job->update(['do_no' => 'DO-4455', 'do_date' => '2026-09-12', 'cfs_name' => 'Kolkata CFS Ltd', 'be_no' => '7654321', 'igm_no' => 'IGM/9', 'out_of_charge_on' => '2026-09-11']);

        $this->get("/jobs/{$job->id}/print/delivery-order")->assertOk()->assertSee('DO-4455')->assertSee('Kolkata CFS Ltd')->assertSee('7654321')->assertSee('IGM/9')->assertSee('11 Sep 2026');
    }

    public function test_the_cargo_declaration_lists_certificates_and_carries_the_declaration_wording(): void
    {
        $job = $this->job('sea');
        $job->forceFill(['fumigation_required' => true, 'coo_required' => true])->save();

        $this->get("/jobs/{$job->id}/print/cargo-declaration")->assertOk()->assertSee('Declaration')->assertSee('fumigation, certificate of origin')->assertSee('true and complete');
    }

    public function test_every_document_also_downloads_as_a_pdf(): void
    {
        $sea = $this->job('sea');

        foreach (['packing-list', 'shipping-instruction', 'cargo-declaration', 'bl-draft'] as $document) {
            $response = $this->get("/jobs/{$sea->id}/print/{$document}?pdf=1")->assertOk();
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'), "{$document} did not produce a PDF");
        }

        $air = $this->job('air');
        $this->get("/jobs/{$air->id}/print/awb-draft?pdf=1")->assertOk();
        $import = $this->job('sea', 'import');
        $this->get("/jobs/{$import->id}/print/delivery-order?pdf=1")->assertOk();
    }

    public function test_a_document_that_does_not_suit_the_job_is_refused_and_the_menu_lists_only_what_suits(): void
    {
        $road = $this->job('road');
        $sea = $this->job('sea');

        $this->get("/jobs/{$road->id}/print/bl-draft")->assertNotFound();
        $this->get("/jobs/{$sea->id}/print/awb-draft")->assertNotFound();
        $this->get("/jobs/{$sea->id}/print/nonsense")->assertNotFound();

        $this->get("/jobs/{$sea->id}")->assertOk()->assertSee('Bill of lading (draft)')->assertSee('Shipping instruction')->assertDontSee('Airway bill (draft)');
        $this->get("/jobs/{$road->id}")->assertOk()->assertDontSee('Bill of lading (draft)');
    }

    public function test_a_user_scoped_to_another_mode_cannot_open_the_documents(): void
    {
        $sea = $this->job('sea');
        $road = User::where('email', 'road.admin@example.com')->firstOrFail();
        $road->forceFill(['must_change_password' => false])->save();

        $this->actingAs($road)->get("/jobs/{$sea->id}/print/packing-list")->assertForbidden();
    }
}
