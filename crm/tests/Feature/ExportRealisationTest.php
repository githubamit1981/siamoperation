<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\ExportRealisation;
use App\Models\FinancialYear;
use App\Models\Job;
use App\Models\Setting;
use App\Models\User;
use App\Services\Accounts\ExportRealisations;
use App\Support\ActionQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Export realisation: the RBI time limit from the shipping bill, remittances against it, incentives, alerts and access. */
class ExportRealisationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($this->admin);
        ExchangeRate::create(['from_currency_id' => $this->usd()->id, 'to_currency_id' => Currency::where('code', 'INR')->value('id'), 'rate' => 84, 'effective_date' => now()->subDays(400), 'source' => 'test']);
    }

    private function usd(): Currency
    {
        return Currency::where('code', 'USD')->firstOrFail();
    }

    private function job(string $type = 'export', ?string $sbDate = null, float $value = 10000): Job
    {
        $this->post('/jobs', [
            'job_date' => now()->toDateString(), 'financial_year_id' => FinancialYear::where('is_current', true)->value('id'),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'), 'shipment_type' => $type, 'operation_type' => 'sea',
            'customer_id' => Customer::firstOrFail()->id, 'quotation_id' => $this->approvedQuotationId(Customer::firstOrFail()->id, 'sea', $type), 'weight_type' => 'KGS', 'exchange_rate' => 84, 'status' => 'confirmed', 'currency_id' => $this->usd()->id,
        ])->assertSessionHasNoErrors();

        $job = Job::latest('id')->firstOrFail();
        $job->forceFill(['sb_no' => 'SB123', 'sb_date' => $sbDate, 'invoice_value' => $value])->save();

        return $job;
    }

    private function track(Job $job): ExportRealisation
    {
        $this->post("/jobs/{$job->id}/realisation")->assertSessionHas('success');

        return ExportRealisation::where('job_id', $job->id)->firstOrFail();
    }

    public function test_tracking_starts_from_an_export_job_with_the_due_date_from_the_shipping_bill_and_the_setting(): void
    {
        $job = $this->job('export', '2026-01-10');
        $realisation = $this->track($job);

        $this->assertSame('2026-10-07', $realisation->due_on->toDateString(), '10 Jan + 270 days');
        $this->assertEqualsWithDelta(10000.0, (float) $realisation->invoice_value, 0.01);
        $this->assertSame('USD', $realisation->currency->code);

        Setting::put('export.realisation_days', 180);
        $second = $this->job('export', '2026-01-10');
        $this->assertSame('2026-07-09', $this->track($second)->due_on->toDateString(), 'the limit is a setting');
    }

    public function test_it_is_refused_for_imports_without_a_shipping_bill_date_without_a_value_and_twice(): void
    {
        $this->post('/jobs/' . $this->job('import', '2026-01-10')->id . '/realisation')->assertSessionHas('error');
        $this->post('/jobs/' . $this->job('export', null)->id . '/realisation')->assertSessionHas('error');
        $this->post('/jobs/' . $this->job('export', '2026-01-10', 0)->id . '/realisation')->assertSessionHas('error');

        $job = $this->job('export', '2026-01-10');
        $this->track($job);
        $this->post("/jobs/{$job->id}/realisation")->assertSessionHas('error');
        $this->assertSame(1, ExportRealisation::count());
    }

    public function test_remittances_reduce_what_is_outstanding_use_the_rate_on_file_and_cannot_overpay(): void
    {
        $realisation = $this->track($this->job('export', now()->subDays(20)->toDateString()));

        $this->post("/export-realisation/{$realisation->id}/receipts", ['received_on' => now()->toDateString(), 'amount' => 4000, 'reference' => 'FIRC-1'])->assertSessionHas('success');
        $realisation = $realisation->fresh(['receipts']);
        $this->assertEqualsWithDelta(6000.0, $realisation->outstanding(), 0.01);
        $this->assertEqualsWithDelta(336000.0, (float) $realisation->receipts->first()->amount_inr, 0.01, '4,000 x 84');
        $this->assertSame('part', $realisation->status(1));

        $this->post("/export-realisation/{$realisation->id}/receipts", ['received_on' => now()->toDateString(), 'amount' => 6500])->assertSessionHas('error');
        $this->post("/export-realisation/{$realisation->id}/receipts", ['received_on' => now()->addDay()->toDateString(), 'amount' => 10])->assertSessionHasErrors('received_on');

        $this->post("/export-realisation/{$realisation->id}/receipts", ['received_on' => now()->toDateString(), 'amount' => 6000, 'exchange_rate' => 85])->assertSessionHas('success');
        $this->assertTrue($realisation->fresh(['receipts'])->isRealised());
        $this->assertSame('realised', $realisation->fresh(['receipts'])->status());
    }

    public function test_a_late_export_is_overdue_and_a_late_one_that_is_paid_is_not(): void
    {
        $late = $this->track($this->job('export', now()->subDays(300)->toDateString()));
        $this->assertSame('overdue', $late->status());
        $this->assertLessThan(0, $late->daysLeft());

        $soon = $this->track($this->job('export', now()->subDays(250)->toDateString()));
        $this->assertSame('due_soon', $soon->status());

        $paidLate = $this->track($this->job('export', now()->subDays(320)->toDateString(), 100));
        $this->post("/export-realisation/{$paidLate->id}/receipts", ['received_on' => now()->toDateString(), 'amount' => 100])->assertSessionHas('success');
        $this->assertSame('realised', $paidLate->fresh(['receipts'])->status());

        $alerts = app(ExportRealisations::class)->alerts();
        $this->assertSame(1, $alerts['overdue']);
        $this->assertSame(1, $alerts['soon']);
    }

    public function test_the_bell_and_dashboard_queue_show_overdue_and_due_soon_exports(): void
    {
        $this->track($this->job('export', now()->subDays(300)->toDateString()));
        $this->track($this->job('export', now()->subDays(250)->toDateString()));
        ActionQueue::forget($this->admin);

        $keys = collect(ActionQueue::for($this->admin))->keyBy('key');
        $this->assertSame(1, $keys['realisation-overdue']['count']);
        $this->assertSame(1, $keys['realisation-soon']['count']);
    }

    public function test_details_incentives_and_the_brc_are_saved_and_the_value_cannot_drop_below_what_has_come(): void
    {
        $realisation = $this->track($this->job('export', now()->subDays(20)->toDateString()));
        $this->post("/export-realisation/{$realisation->id}/receipts", ['received_on' => now()->toDateString(), 'amount' => 3000])->assertSessionHas('success');

        $base = ['invoice_value' => 10000, 'due_on' => $realisation->due_on->toDateString()];
        $this->patch("/export-realisation/{$realisation->id}", $base + ['brc_no' => 'BRC-9', 'brc_date' => now()->toDateString(), 'drawback_amount' => 12500.5, 'rodtep_amount' => 8000,
            'bank_name' => 'HDFC', 'ad_code' => '0510001', 'remarks' => '<b>ok</b>'])->assertSessionHas('success');

        $fresh = $realisation->fresh();
        $this->assertSame('BRC-9', $fresh->brc_no);
        $this->assertEqualsWithDelta(12500.5, (float) $fresh->drawback_amount, 0.01);
        $this->assertSame('ok', $fresh->remarks, 'markup stripped');

        $this->patch("/export-realisation/{$realisation->id}", ['invoice_value' => 2000, 'due_on' => $realisation->due_on->toDateString()])->assertSessionHas('error');
        $this->assertEqualsWithDelta(10000.0, (float) $realisation->fresh()->invoice_value, 0.01);
    }

    public function test_a_remittance_can_be_removed_and_the_balance_returns(): void
    {
        $realisation = $this->track($this->job('export', now()->subDays(20)->toDateString()));
        $this->post("/export-realisation/{$realisation->id}/receipts", ['received_on' => now()->toDateString(), 'amount' => 10000])->assertSessionHas('success');
        $receipt = $realisation->fresh(['receipts'])->receipts->first();

        $this->delete("/export-realisation/{$realisation->id}/receipts/{$receipt->id}")->assertSessionHas('success');
        $this->assertEqualsWithDelta(10000.0, $realisation->fresh(['receipts'])->outstanding(), 0.01);
    }

    public function test_the_register_filters_by_status_lists_the_job_and_exports_csv(): void
    {
        $late = $this->track($this->job('export', now()->subDays(300)->toDateString()));
        $this->track($this->job('export', now()->subDays(5)->toDateString()));

        $this->get('/export-realisation')->assertOk()->assertSee($late->job->job_no)->assertSee('Overdue');
        $rows = $this->get('/export-realisation?status=overdue')->assertOk()->viewData('rows');
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('SB123', $this->get('/export-realisation?csv=1')->streamedContent());
        $this->get("/export-realisation/{$late->id}")->assertOk()->assertSee('Record a remittance');
    }

    public function test_the_job_page_offers_tracking_on_exports_only_and_links_when_tracked(): void
    {
        $export = $this->job('export', now()->subDays(20)->toDateString());
        $this->get("/jobs/{$export->id}")->assertOk()->assertSee('Track realisation');

        $this->track($export);
        $this->get("/jobs/{$export->id}")->assertOk()->assertDontSee('Track realisation')->assertSee('Export realisation');

        $import = $this->job('import', now()->subDays(20)->toDateString());
        $this->get("/jobs/{$import->id}")->assertOk()->assertDontSee('Export realisation');
    }

    public function test_operation_cannot_see_it_but_finance_can(): void
    {
        $realisation = $this->track($this->job('export', now()->subDays(20)->toDateString()));

        $ops = User::where('email', 'road.admin@example.com')->firstOrFail();
        $ops->forceFill(['must_change_password' => false])->save();
        $finance = User::where('email', 'finance@example.com')->firstOrFail();
        $finance->forceFill(['must_change_password' => false])->save();

        $this->actingAs($ops)->get('/export-realisation')->assertForbidden();
        $this->actingAs($ops)->get("/export-realisation/{$realisation->id}")->assertForbidden();
        $this->actingAs($ops)->post("/export-realisation/{$realisation->id}/receipts", ['received_on' => now()->toDateString(), 'amount' => 1])->assertForbidden();
        $this->actingAs($finance)->get('/export-realisation')->assertOk();
        $this->actingAs($finance)->post("/export-realisation/{$realisation->id}/receipts", ['received_on' => now()->toDateString(), 'amount' => 1])->assertSessionHas('success');
    }

    public function test_changes_are_audited(): void
    {
        $realisation = $this->track($this->job('export', now()->subDays(20)->toDateString()));
        $this->post("/export-realisation/{$realisation->id}/receipts", ['received_on' => now()->toDateString(), 'amount' => 50])->assertSessionHas('success');

        $this->assertDatabaseHas('activity_logs', ['auditable_type' => ExportRealisation::class, 'auditable_id' => $realisation->id]);
        $this->assertDatabaseHas('activity_logs', ['auditable_type' => \App\Models\ExportRealisationReceipt::class]);
    }

    public function test_the_detail_page_lists_remittances_with_who_recorded_them(): void
    {
        $realisation = $this->track($this->job('export', now()->subDays(20)->toDateString()));
        $this->post("/export-realisation/{$realisation->id}/receipts", ['received_on' => now()->toDateString(), 'amount' => 250, 'reference' => 'FIRC-55'])->assertSessionHas('success');

        $this->get("/export-realisation/{$realisation->id}")->assertOk()->assertSee('FIRC-55')->assertSee('Remove');
    }
}
