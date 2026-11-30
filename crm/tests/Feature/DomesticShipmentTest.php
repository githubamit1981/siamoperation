<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\Job;
use App\Models\MilestoneTemplate;
use App\Models\NumberSequence;
use App\Models\TradeLane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A domestic shipment stays inside India: no border, customs, Shipping Bill or
 * Bill of Entry, its own DOM job series, and its own milestone chain.
 */
class DomesticShipmentTest extends TestCase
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

    private function jobPayload(string $type, array $overrides = []): array
    {
        $payload = array_merge([
            'job_date' => now()->toDateString(),
            'financial_year_id' => FinancialYear::where('is_current', true)->value('id'),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'),
            'shipment_type' => $type,
            'operation_type' => 'road',
            'customer_id' => Customer::value('id'),
            'weight_type' => 'KGS',
            'exchange_rate' => 1,
            'status' => 'draft',
        ], $overrides);
        $payload['quotation_id'] ??= $this->approvedQuotationId($payload['customer_id'], $payload['operation_type'], $payload['shipment_type']);

        return $payload;
    }

    private function book(string $type, array $overrides = []): Job
    {
        $this->actingAs($this->admin())
            ->post('/jobs', $this->jobPayload($type, $overrides))
            ->assertSessionHasNoErrors();

        return Job::latest('id')->firstOrFail();
    }

    public function test_a_domestic_job_can_be_booked_and_carries_the_road_domestic_series(): void
    {
        $job = $this->book('domestic');

        $this->assertSame('domestic', $job->shipment_type);
        $this->assertMatchesRegularExpression('#^SLRD\d{4}/0001$#', $job->job_no);
    }

    public function test_export_import_and_domestic_each_number_from_one(): void
    {
        $export = $this->book('export');
        $import = $this->book('import');
        $domestic = $this->book('domestic');
        $secondDomestic = $this->book('domestic');

        $this->assertStringStartsWith('SLRE', $export->job_no);
        $this->assertStringStartsWith('SLRI', $import->job_no);
        $this->assertStringEndsWith('/0001', $import->job_no, 'imports must not share the export counter');
        $this->assertStringEndsWith('/0001', $domestic->job_no);
        $this->assertStringEndsWith('/0002', $secondDomestic->job_no);
    }

    public function test_formats_without_a_segment_keep_a_single_counter(): void
    {
        $fy = FinancialYear::where('is_current', true)->value('id');
        $entity = BillingEntity::value('id');
        $format = ['prefix' => 'ZZ', 'format' => '{PREFIX}/{FY}/{SEQ}'];

        $first = NumberSequence::nextFor('probe', $entity, $fy, null, $format + ['segment' => 'EXP']);
        $second = NumberSequence::nextFor('probe', $entity, $fy, null, $format + ['segment' => 'DOM']);

        $this->assertStringEndsWith('/1', $first);
        $this->assertStringEndsWith('/2', $second, 'quotation-style numbers must not split by shipment type');
    }

    public function test_a_domestic_road_job_gets_the_domestic_chain_with_no_border_steps(): void
    {
        $job = $this->book('domestic');

        $this->actingAs($this->admin())
            ->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => 'WB33F1743', 'weight_type' => 'KGS', 'status' => 'planned'])
            ->assertSessionHasNoErrors();

        $codes = $job->fresh()->milestones()->orderBy('sequence')->pluck('code')->all();

        $this->assertSame(['placement', 'reporting', 'loading', 'lr_issue', 'release', 'unloading'], $codes);
        $this->assertNotContains('kt_entry', $codes);
    }

    public function test_the_domestic_lane_is_picked_up_by_a_domestic_job(): void
    {
        $lane = TradeLane::where('code', 'IN-IN-ROAD-DOM')->firstOrFail();
        $job = $this->book('domestic', ['trade_lane_id' => $lane->id]);

        $this->assertSame('domestic', $lane->shipment_type);
        $this->assertSame($lane->milestone_template_id, $job->milestone_template_id);
        $this->assertSame('Road - Domestic (India)', MilestoneTemplate::find($job->milestone_template_id)->name);
    }

    public function test_the_domestic_cover_sheet_has_no_shipping_bill_or_bill_of_entry(): void
    {
        $job = $this->book('domestic');

        $response = $this->actingAs($this->admin())->get("/jobs/{$job->id}/cover-sheet")->assertOk();

        $response->assertSee('FILE FOR DOMESTIC SHIPMENTS');
        $response->assertDontSee('S.B. NO.');
        $response->assertDontSee('B.E. NO.');
    }

    public function test_the_export_and_import_cover_sheets_are_unchanged(): void
    {
        $admin = $this->admin();

        $export = $this->book('export');
        $this->actingAs($admin)->get("/jobs/{$export->id}/cover-sheet")
            ->assertOk()->assertSee('FILE FOR EXPORT SHIPMENTS')->assertSee('S.B. NO.');

        $import = $this->book('import');
        $this->actingAs($admin)->get("/jobs/{$import->id}/cover-sheet")
            ->assertOk()->assertSee('FILE FOR IMPORT SHIPMENTS')->assertSee('B.E. NO.');
    }

    public function test_an_unknown_shipment_type_is_still_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post('/jobs', $this->jobPayload('coastal', ['quotation_id' => $this->approvedQuotationId()]))
            ->assertSessionHasErrors('shipment_type');
    }

    public function test_the_job_register_can_be_filtered_to_domestic(): void
    {
        $job = $this->book('domestic');

        $this->actingAs($this->admin())->get('/jobs?shipment_type=domestic')
            ->assertOk()->assertSee($job->job_no);
    }
}
