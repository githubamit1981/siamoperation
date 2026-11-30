<?php

namespace Tests\Feature;

use App\Models\CostSheet;
use App\Models\Invoice;
use App\Models\JobSellChange;
use App\Models\User;
use App\Services\Billing\BillingGate;
use App\Services\Billing\InvoiceBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Removing a sale charge from a quotation carries through the job: its cost sheet, its draft invoices and its sell changes. */
class QuotationLineSyncTest extends TestCase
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
    }

    /** @return array{0: \App\Models\Job, 1: \App\Models\QuotationLine} the job, and the quotation charge that will be removed */
    private function setUpJob(): array
    {
        $job = CostSheet::firstOrFail()->job;

        foreach (app(BillingGate::class)->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create(['document_type_id' => $type->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
        }

        $quotation = $job->quotation;
        $this->assertGreaterThan(1, $quotation->lines()->count());
        $line = $quotation->lines()->whereNotNull('charge_head_id')->orderByDesc('sort_order')->firstOrFail();

        return [$job->fresh(), $line];
    }

    public function test_removing_a_charge_takes_it_off_the_cost_sheet_and_the_draft_invoice(): void
    {
        [$job, $line] = $this->setUpJob();
        $draft = app(InvoiceBuilder::class)->draftFromJob($job, $this->admin->id);
        $this->assertTrue($draft->lines->contains('charge_head_id', $line->charge_head_id));
        $totalBefore = (float) $draft->grand_total;

        $this->delete("/quotations/{$job->quotation_id}/lines/{$line->id}")->assertSessionHas('success');

        $sheet = $job->costSheet()->with('lines')->first();
        $this->assertFalse($sheet->lines->contains(fn ($l) => (int) $l->charge_head_id === (int) $line->charge_head_id && (float) $l->sale_amount != 0.0), 'the cost sheet no longer sells it');

        $draft = $draft->fresh('lines');
        $this->assertFalse($draft->lines->contains('charge_head_id', $line->charge_head_id), 'the draft no longer bills it');
        $this->assertLessThan($totalBefore, (float) $draft->grand_total);
        $this->assertEqualsWithDelta((float) $draft->lines->sum('basic_amount'), (float) $draft->basic_total, 0.01);
    }

    public function test_a_draft_billing_only_that_charge_is_deleted_and_an_issued_invoice_is_never_touched(): void
    {
        [$job, $line] = $this->setUpJob();
        $builder = app(InvoiceBuilder::class);

        $issued = $builder->issue($builder->draftFromJob($job, $this->admin->id), $this->admin->id)->fresh('lines');
        $issuedTotal = (float) $issued->grand_total;

        $only = $builder->draftFromJob($job->fresh(), $this->admin->id, ['type' => 'proforma']);
        $only->lines()->where('charge_head_id', '!=', $line->charge_head_id)->delete();
        $builder->recalculate($only);

        $this->delete("/quotations/{$job->quotation_id}/lines/{$line->id}")
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'deleted') && str_contains($m, 'already billed'));

        $this->assertNull(Invoice::find($only->id), 'the draft that billed only this charge is gone');
        $this->assertEqualsWithDelta($issuedTotal, (float) $issued->fresh()->grand_total, 0.01, 'an issued invoice never changes');
        $this->assertTrue($issued->fresh('lines')->lines->contains('charge_head_id', $line->charge_head_id));
    }

    public function test_an_admin_rate_change_for_the_removed_charge_is_cleared(): void
    {
        [$job, $line] = $this->setUpJob();
        $key = 'head:' . $line->charge_head_id;
        JobSellChange::create(['job_id' => $job->id, 'kind' => 'rate', 'line_key' => $key, 'charge_head_id' => $line->charge_head_id, 'description' => 'x', 'quantity' => 1, 'old_rate' => 1, 'new_rate' => 2, 'reason' => 'test', 'created_by' => $this->admin->id]);

        $this->delete("/quotations/{$job->quotation_id}/lines/{$line->id}")->assertSessionHas('success');

        $this->assertSame(0, JobSellChange::where('job_id', $job->id)->where('line_key', $key)->count());
    }

    public function test_changing_a_rate_names_the_draft_that_still_shows_the_old_figure(): void
    {
        [$job, $line] = $this->setUpJob();
        app(InvoiceBuilder::class)->draftFromJob($job, $this->admin->id);

        $this->put("/quotations/{$job->quotation_id}/lines/{$line->id}", [
            'charge_head_id' => $line->charge_head_id, 'description' => $line->description, 'basis' => $line->basis,
            'quantity' => (float) $line->quantity, 'rate' => (float) $line->rate + 500,
        ])->assertSessionHas('success', fn ($m) => str_contains($m, 'still shows the old figure'));
    }
}
