<?php

namespace Tests\Feature;

use App\Models\CostSheet;
use App\Models\ExportRealisation;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\Setting;
use App\Services\Billing\BillingGate;
use App\Services\Billing\InvoiceBuilder;
use App\Services\Jobs\JobClosure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/**
 * A whole job, start to finish, through the screens and services a person would use: booked, tracked, documented, billed, paid,
 * released, realised and closed. Each scenario is a different mode and direction, so a break between two features shows up here.
 */
class EndToEndProcessTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    /** The demo job that has an approved cost sheet, turned into the mode and direction under test, with its originals in hand. */
    private function readyJob(string $mode, string $type, array $extra = []): Job
    {
        $job = CostSheet::firstOrFail()->job;
        $job->forceFill(['operation_type' => $mode, 'shipment_type' => $type, 'hbl_awb_cn_no' => 'HB-' . $mode, 'status' => 'delivered'] + $extra)->save();

        foreach (app(BillingGate::class)->check($job->fresh())['missing'] as $docType) {
            $job->documentSubmissions()->create(['document_type_id' => $docType->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
        }

        return $job->fresh();
    }

    private function billAndCollect(Job $job, bool $export): Invoice
    {
        $builder = app(InvoiceBuilder::class);
        $invoice = $builder->issue($builder->draftFromJob($job, $this->admin->id, ['is_export' => $export, 'is_lut' => $export, 'invoice_date' => now()->toDateString()]), $this->admin->id)->fresh();

        $this->assertNotSame('', (string) $invoice->invoice_no);
        $this->assertNotSame('draft', $invoice->status);

        return $invoice;
    }

    private function pay(Invoice $invoice): void
    {
        $amount = $invoice->fresh()->balanceDue();
        $this->post('/receipts', ['customer_id' => $invoice->customer_id, 'receipt_date' => now()->toDateString(), 'amount' => $amount, 'exchange_rate' => 1, 'mode' => 'NEFT', 'reference_no' => 'UTR-E2E', 'allocations' => [$invoice->id => $amount]])->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function test_a_sea_export_runs_from_booking_to_closure_with_the_bill_held_until_paid(): void
    {
        Setting::put('bl.hold_until_paid', true);
        $job = $this->readyJob('sea', 'export', ['sb_no' => 'SB-E2E', 'sb_date' => now()->subDays(12), 'leo_date' => now()->subDays(10), 'invoice_value' => 20000, 'cut_off_on' => now()->subDays(11)]);

        // export stages, then the bill of lading is issued
        $this->patch("/jobs/{$job->id}/export-stages", ['gate_in_on' => now()->subDays(12)->toDateString(), 'stuffing_on' => now()->subDays(12)->toDateString(), 'vgm_no' => 'V1', 'vgm_weight' => 15000, 'vgm_on' => now()->subDays(11)->toDateString(), 'shipped_on_board_on' => now()->subDays(9)->toDateString()])->assertSessionHas('success');
        $this->post("/jobs/{$job->id}/bl/issue", ['type' => 'original'])->assertSessionHas('success');

        // billed: the invoice is raised, so the release is now held until it is paid
        $invoice = $this->billAndCollect($job->fresh(), true);
        $this->assertSame('billed', $job->fresh()->status, 'issuing the tax invoice moves a delivered job to billed');
        $this->post("/jobs/{$job->id}/bl/release")->assertSessionHas('error');

        $this->pay($invoice);
        $this->post("/jobs/{$job->id}/bl/release")->assertSessionHas('success');
        $this->assertSame('released', $job->fresh()->bl_status);

        // sale proceeds come home
        $this->post("/jobs/{$job->id}/realisation")->assertSessionHas('success');
        $realisation = ExportRealisation::firstOrFail();
        $this->assertSame(now()->subDays(12)->addDays(270)->toDateString(), $realisation->due_on->toDateString());

        // closing: the only thing left is the destination-country certificate the demo lane requires; costs are approved here first
        $job->expenses()->whereIn('status', ['draft', 'submitted'])->get()->each(fn ($e) => $this->patch("/expenses/{$e->id}/approve")->assertSessionHas('success'));
        $closure = app(JobClosure::class)->check($job->fresh());
        $this->assertSame(['Destination-country certificates in hand'], $closure['open'], 'billing, delivery, drafts and costs are all clear: ' . implode('; ', $closure['open']));
    }

    public function test_an_air_import_flows_from_arrival_through_duty_and_billing_to_payment(): void
    {
        $hsn = \App\Models\HsnSacCode::create(['code' => '8479999', 'type' => 'hsn', 'description' => 'Machines', 'is_active' => true]);
        \App\Models\DutyRate::create(['hsn_sac_code_id' => $hsn->id, 'bcd_percent' => 10, 'sws_percent' => 10, 'cess_percent' => 0, 'igst_percent' => 18, 'effective_from' => now()->subYear(), 'is_active' => true]);
        $job = $this->readyJob('air', 'import', ['hsn_sac_code_id' => $hsn->id, 'invoice_value' => 100000, 'exchange_rate' => 1, 'gross_weight' => 100, 'volume' => 1, 'hbl_awb_cn_no' => 'HAWB-1']);

        // duty is estimated, taken as the duty amount, paid, and booked as a cost billed to the customer at cost
        $this->post("/jobs/{$job->id}/duty-estimate/apply", ['landing' => 1])->assertSessionHas('success');
        $this->assertGreaterThan(0, (float) $job->fresh()->duty_amount);
        $this->patch("/jobs/{$job->id}/clearance", ['be_no' => null, 'duty_paid_on' => now()->subDays(2)->toDateString(), 'duty_amount' => $job->fresh()->duty_amount, 'out_of_charge_on' => now()->subDay()->toDateString()])->assertSessionHas('success');
        $this->post("/jobs/{$job->id}/clearance/book-duty")->assertSessionHas('success');
        $duty = $job->expenses()->whereHas('chargeHead', fn ($q) => $q->where('code', 'DUTY'))->firstOrFail();
        $this->assertEqualsWithDelta((float) $job->fresh()->duty_amount, (float) $duty->basic_amount, 0.01);

        // the air waybill is issued and released as a telex, which needs no surrender
        $this->post("/jobs/{$job->id}/bl/issue", ['type' => 'telex'])->assertSessionHas('success');
        $this->post("/jobs/{$job->id}/bl/release")->assertSessionHas('success');
        $this->assertNull(app(\App\Services\Jobs\BlRelease::class)->nextStep($job->fresh()));

        $invoice = $this->billAndCollect($job->fresh(), false);
        $this->pay($invoice);
        $this->assertSame('billed', $job->fresh()->status);
    }

    public function test_a_sea_import_with_a_road_leg_keeps_customs_on_the_main_job_and_closes_only_when_both_are_done(): void
    {
        $sea = $this->readyJob('sea', 'import', ['discharge_on' => now()->subDays(6), 'port_free_days' => 4, 'demurrage_per_day' => 1000, 'eta' => now()->subDays(7)]);
        $this->post("/jobs/{$sea->id}/legs", ['operation_type' => 'road', 'leg_label' => 'Port to factory'])->assertSessionHas('success');
        $leg = Job::where('parent_job_id', $sea->id)->firstOrFail();

        $this->assertNotNull(\App\Services\Jobs\ImportClearance::class);
        $this->assertNotNull(app(\App\Services\Jobs\ImportClearance::class)->demurrage($sea->fresh()), 'the port clock runs on the main job');
        $this->assertNull(app(\App\Services\Jobs\ImportClearance::class)->demurrage($leg), 'and not on the leg');
        $this->post("/jobs/{$leg->id}/clearance/book-duty")->assertNotFound();

        $this->assertContains('Every leg closed', app(JobClosure::class)->check($sea->fresh())['open'], 'the main job waits for its leg');
        $leg->update(['status' => 'cancelled']);
        $this->assertNotContains('Every leg closed', app(JobClosure::class)->check($sea->fresh())['open']);
    }

    public function test_a_road_export_and_a_rail_import_use_the_same_chain_without_the_sea_and_air_panels(): void
    {
        foreach ([['road', 'export'], ['rail', 'import']] as [$mode, $type]) {
            $job = $this->readyJob($mode, $type, ['sb_date' => now()->subDays(5), 'invoice_value' => 5000]);
            $this->flushSession();
            $html = $this->get("/jobs/{$job->id}")->assertOk()->getContent();

            $this->assertStringNotContainsString('Container detention', $html);
            $this->assertStringNotContainsString('Port free time', $html);
            $invoice = $this->billAndCollect($job, $type === 'export');
            $this->pay($invoice);
            Invoice::query()->delete();
        }
    }
}
