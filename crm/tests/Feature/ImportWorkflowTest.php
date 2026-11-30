<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\ChargeHead;
use App\Models\Customer;
use App\Models\ExpenseEntry;
use App\Models\FinancialYear;
use App\Models\Job;
use App\Models\PortFreeTimeRule;
use App\Models\User;
use App\Models\Vendor;
use App\Services\CostSheets\CostSheetBuilder;
use App\Services\Jobs\ImportClearance;
use App\Support\ActionQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Import depth: clearance stages, port free time and demurrage by shipping line, and duty billed to the customer at cost. */
class ImportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($this->admin);
    }

    private function job(string $type = 'import', string $mode = 'sea'): Job
    {
        $this->post('/jobs', [
            'job_date' => now()->toDateString(), 'financial_year_id' => FinancialYear::where('is_current', true)->value('id'),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'), 'shipment_type' => $type, 'operation_type' => $mode,
            'customer_id' => Customer::firstOrFail()->id, 'quotation_id' => $this->approvedQuotationId(Customer::firstOrFail()->id, $mode, $type), 'weight_type' => 'KGS', 'exchange_rate' => 1, 'status' => 'confirmed', 'currency_id' => \App\Models\Currency::where('code', 'INR')->value('id'),
        ])->assertSessionHasNoErrors();

        return Job::latest('id')->firstOrFail();
    }

    private function line(string $name = 'Maersk Line'): Vendor
    {
        return Vendor::create(['code' => 'ML' . (++self::$seq), 'name' => $name, 'is_active' => true]);
    }

    private function containers(Job $job, int $count, string $size = '40HC'): void
    {
        foreach (['CSQU3054383', 'MSKU0000000'] as $i => $number) {
            if ($i >= $count) {
                break;
            }

            $job->vehicles()->create(['vehicle_no' => $number, 'vehicle_size' => $size, 'weight_type' => 'KGS', 'status' => 'planned']);
        }
    }

    // ------------------------------------------------------------------------------------------------ stages

    public function test_the_stages_are_saved_shown_in_order_and_only_offered_on_import_jobs(): void
    {
        $import = $this->job();
        $export = $this->job('export');

        $this->patch("/jobs/{$import->id}/clearance", [
            'igm_no' => 'IGM/778', 'igm_date' => '2026-09-01', 'discharge_on' => '2026-09-02', 'duty_amount' => 125000.5, 'duty_paid_on' => '2026-09-04',
            'examination_on' => '2026-09-05', 'out_of_charge_on' => '2026-09-06', 'do_no' => 'DO-91', 'do_date' => '2026-09-06', 'cfs_name' => 'Kolkata CFS', 'cfs_in_on' => '2026-09-07',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $stages = collect(app(ImportClearance::class)->stages($import->fresh()))->keyBy('key');
        $this->assertSame(['igm', 'boe', 'duty', 'exam', 'ooc', 'do', 'cfs_in', 'gate_out'], $stages->keys()->all());
        $this->assertTrue($stages['igm']['done']);
        $this->assertSame('IGM/778', $stages['igm']['ref']);
        $this->assertTrue($stages['duty']['done']);
        $this->assertFalse($stages['boe']['done'], 'no Bill of Entry number yet');
        $this->assertFalse($stages['gate_out']['done']);

        $this->get("/jobs/{$import->id}")->assertOk()->assertSee('Import clearance')->assertSee('Delivery order issued')->assertSee('Update stages');
        $this->get("/jobs/{$export->id}")->assertOk()->assertDontSee('Import clearance');
        $this->patch("/jobs/{$export->id}/clearance", ['igm_no' => 'X'])->assertNotFound();
    }

    public function test_a_road_user_cannot_touch_a_sea_jobs_clearance(): void
    {
        $job = $this->job();
        $ops = User::where('email', 'road.admin@example.com')->firstOrFail();
        $ops->forceFill(['must_change_password' => false])->save();

        $this->actingAs($ops)->patch("/jobs/{$job->id}/clearance", ['igm_no' => 'X'])->assertForbidden();
        $this->assertNull($job->fresh()->igm_no);
    }

    public function test_gate_out_cannot_precede_discharge(): void
    {
        $job = $this->job();

        $this->patch("/jobs/{$job->id}/clearance", ['discharge_on' => '2026-09-10', 'cfs_out_on' => '2026-09-01'])->assertSessionHasErrors('cfs_out_on');
    }

    // ------------------------------------------------------------------------------------------------ free time rules

    public function test_the_shipping_lines_rule_fills_in_free_days_and_rate_and_the_most_specific_rule_wins(): void
    {
        $job = $this->job();
        $line = $this->line();
        $job->update(['port_of_discharge_id' => \App\Models\Port::firstOrFail()->id]);
        $this->containers($job, 1, '40HC');
        PortFreeTimeRule::create(['vendor_id' => $line->id, 'free_days' => 5, 'rate_per_day' => 900, 'effective_from' => '2026-01-01']);
        PortFreeTimeRule::create(['vendor_id' => $line->id, 'port_id' => $job->port_of_discharge_id, 'unit_type' => '40HC', 'free_days' => 10, 'rate_per_day' => 1500, 'effective_from' => '2026-01-01']);

        $this->patch("/jobs/{$job->id}/clearance", ['shipping_line_id' => $line->id, 'discharge_on' => '2026-09-01'])->assertSessionHas('success');

        $job->refresh();
        $this->assertSame(10, $job->port_free_days, 'the port and container-type rule beats the general one');
        $this->assertEqualsWithDelta(1500.0, (float) $job->demurrage_per_day, 0.01);
    }

    public function test_typed_free_days_are_kept_and_an_expired_or_inactive_rule_is_ignored(): void
    {
        $job = $this->job();
        $line = $this->line();
        PortFreeTimeRule::create(['vendor_id' => $line->id, 'free_days' => 5, 'rate_per_day' => 900, 'effective_from' => '2026-01-01', 'effective_to' => '2026-06-30']);
        PortFreeTimeRule::create(['vendor_id' => $line->id, 'free_days' => 8, 'rate_per_day' => 700, 'effective_from' => '2026-01-01', 'is_active' => false]);

        $this->patch("/jobs/{$job->id}/clearance", ['shipping_line_id' => $line->id, 'discharge_on' => '2026-09-01'])->assertSessionHasNoErrors();
        $this->assertNull($job->fresh()->port_free_days, 'no valid rule applies');

        PortFreeTimeRule::create(['vendor_id' => $line->id, 'free_days' => 7, 'rate_per_day' => 500, 'effective_from' => '2026-01-01']);
        $this->patch("/jobs/{$job->id}/clearance", ['shipping_line_id' => $line->id, 'discharge_on' => '2026-09-01', 'port_free_days' => 3])->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertSame(3, $job->port_free_days, 'what somebody typed is kept');
        $this->assertEqualsWithDelta(500.0, (float) $job->demurrage_per_day, 0.01, 'the empty rate is filled');
    }

    // ------------------------------------------------------------------------------------------------ demurrage

    public function test_demurrage_counts_the_discharge_day_as_day_one_and_charges_per_container_per_day(): void
    {
        $job = $this->job();
        $this->containers($job, 2);
        $today = Carbon::parse('2026-09-20');
        $job->update(['discharge_on' => '2026-09-10', 'port_free_days' => 7, 'demurrage_per_day' => 100]);

        $clock = app(ImportClearance::class)->demurrage($job->fresh(), $today);

        $this->assertSame('2026-09-16', $clock['last_free_day']->toDateString(), 'day one is 10 Sep, so seven free days end on 16 Sep');
        $this->assertSame(4, $clock['chargeable_days'], '11 days held, 7 free');
        $this->assertSame(2, $clock['units']);
        $this->assertEqualsWithDelta(800.0, $clock['amount'], 0.01, '4 days x 100 x 2 containers');
        $this->assertTrue($clock['running']);
    }

    public function test_the_clock_stops_when_the_cargo_leaves_and_is_silent_inside_free_time(): void
    {
        $job = $this->job();
        $this->containers($job, 1);
        $today = Carbon::parse('2026-09-20');
        $job->update(['discharge_on' => '2026-09-10', 'port_free_days' => 7, 'demurrage_per_day' => 100, 'cfs_out_on' => '2026-09-18']);

        $stopped = app(ImportClearance::class)->demurrage($job->fresh(), $today);
        $this->assertSame(2, $stopped['chargeable_days'], 'held 9 days, gone on the 18th');
        $this->assertEqualsWithDelta(200.0, $stopped['amount'], 0.01);
        $this->assertFalse($stopped['running']);
        $this->assertTrue($stopped['ended']);

        $job->update(['cfs_out_on' => '2026-09-14']);
        $this->assertSame(0, app(ImportClearance::class)->demurrage($job->fresh(), $today)['chargeable_days'], 'out inside the free time');

        $job->update(['discharge_on' => null]);
        $this->assertNull(app(ImportClearance::class)->demurrage($job->fresh(), $today), 'no clock before discharge');
    }

    public function test_the_bell_warns_when_free_time_is_ending_and_when_demurrage_is_running(): void
    {
        $ending = $this->job();
        $ending->update(['discharge_on' => now()->subDays(5)->toDateString(), 'port_free_days' => 7, 'demurrage_per_day' => 100]);   // last free day tomorrow
        $running = $this->job();
        $running->update(['discharge_on' => now()->subDays(12)->toDateString(), 'port_free_days' => 7, 'demurrage_per_day' => 100]);
        $safe = $this->job();
        $safe->update(['discharge_on' => now()->toDateString(), 'port_free_days' => 14, 'demurrage_per_day' => 100]);

        ActionQueue::forget($this->admin);
        $queue = collect(ActionQueue::for($this->admin))->keyBy('key');

        $this->assertSame(1, $queue['demurrage-running']['count']);
        $this->assertSame(1, $queue['free-time-ending']['count']);

        $running->update(['cfs_out_on' => now()->toDateString()]);
        ActionQueue::forget($this->admin);
        $this->assertArrayNotHasKey('demurrage-running', collect(ActionQueue::for($this->admin))->keyBy('key')->all(), 'once the cargo is out the alert clears');
    }

    // ------------------------------------------------------------------------------------------------ duty pass-through

    public function test_duty_is_booked_once_and_billed_to_the_customer_at_cost_on_the_cost_sheet(): void
    {
        $job = $this->job();
        $job->update(['duty_amount' => 50000, 'be_no' => '7654321']);

        $this->post("/jobs/{$job->id}/clearance/book-duty")->assertSessionHas('success');
        $this->post("/jobs/{$job->id}/clearance/book-duty")->assertSessionHas('error');

        $expense = ExpenseEntry::where('job_id', $job->id)->firstOrFail();
        $this->assertSame('DUTY', $expense->chargeHead->code);
        $this->assertEqualsWithDelta(50000.0, (float) $expense->basic_amount, 0.01);
        $this->assertSame('submitted', $expense->status);
        $this->assertStringContainsString('7654321', $expense->narration_text);

        $expense->update(['status' => 'approved']);
        $sheet = app(CostSheetBuilder::class)->buildFor($job->fresh());
        $line = $sheet->lines->firstWhere('charge_head_id', $expense->charge_head_id);

        $this->assertEqualsWithDelta(50000.0, (float) $line->cost_amount, 0.01);
        $this->assertEqualsWithDelta(50000.0, (float) $line->sale_amount, 0.01, 'billed at cost');
        $this->assertEqualsWithDelta(0.0, (float) $sheet->grand_total_inr, 0.01, 'a pass-through earns no margin');
    }

    public function test_only_pass_through_heads_are_billed_at_cost_and_a_quoted_price_is_kept(): void
    {
        $job = $this->job();
        $expense = fn (string $code, float $amount) => tap(new ExpenseEntry([
            'job_id' => $job->id, 'charge_head_id' => ChargeHead::where('code', $code)->value('id'), 'narration_text' => $code, 'basis' => 'lumpsum', 'quantity' => 1, 'rate' => $amount,
            'exchange_rate' => 1, 'status' => 'approved', 'created_by' => $this->admin->id,
        ]), function ($e) {
            $e->recalculate();
            $e->save();
        });

        $expense('DO', 3000);          // pass-through: billed at cost
        $expense('IGM', 1000);         // the company's own service: no sale unless quoted

        $lines = app(CostSheetBuilder::class)->buildFor($job->fresh())->lines->keyBy('charge_head_id');

        $this->assertEqualsWithDelta(3000.0, (float) $lines[ChargeHead::where('code', 'DO')->value('id')]->sale_amount, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $lines[ChargeHead::where('code', 'IGM')->value('id')]->sale_amount, 0.01);
    }

    public function test_the_heads_and_masters_are_in_place_and_the_book_button_needs_a_duty_amount(): void
    {
        $this->assertTrue((bool) ChargeHead::where('code', 'DUTY')->value('is_pass_through'));
        $this->assertTrue((bool) ChargeHead::where('code', 'DO')->value('is_pass_through'));
        $this->assertTrue((bool) ChargeHead::where('code', 'CFS')->value('is_pass_through'));
        $this->assertFalse((bool) ChargeHead::where('code', 'IGM')->value('is_pass_through'));

        $job = $this->job();
        $this->get("/jobs/{$job->id}")->assertOk()->assertDontSee('Book duty as expense');
        $job->update(['duty_amount' => 100]);
        $this->get("/jobs/{$job->id}")->assertOk()->assertSee('Book duty as expense');

        $this->get('/masters/port-free-time')->assertOk()->assertSee('Port Free Time');
        $this->get('/masters/charge-heads')->assertOk();
        $this->get('/masters/charge-heads/' . ChargeHead::where('code', 'DUTY')->value('id') . '/edit')->assertOk()->assertSee('Pass-through');
    }
}
