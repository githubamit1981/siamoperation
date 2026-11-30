<?php

namespace Tests\Feature;

use App\Models\ChargeHead;
use App\Models\CostSheet;
use App\Models\Customer;
use App\Models\ExpenseEntry;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\Quotation;
use App\Models\User;
use App\Services\Billing\BillingGate;
use App\Services\Billing\InvoiceBuilder;
use App\Services\CostSheets\CostSheetBuilder;
use App\Services\Quotations\QuotationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * The chain that turns an agreed rate into money collected:
 * quotation → job → expenses → cost sheet → invoice → receipt.
 */
class BillingChainTest extends TestCase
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

    // ------------------------------------------------------------ quotations

    public function test_an_approved_quotation_converts_into_a_job_carrying_its_rates(): void
    {
        $admin = $this->admin();
        $template = Quotation::firstOrFail();

        $quotation = $template->replicate();
        $quotation->fill(['quotation_no' => 'QT/TEST/0001', 'status' => 'approved'])->save();

        foreach ($template->lines as $line) {
            $copy = $line->replicate();
            $copy->quotation_id = $quotation->id;
            $copy->save();
        }

        $job = app(QuotationService::class)->convertToJob($quotation, [
            'job_date' => now()->toDateString(),
            'financial_year_id' => $quotation->financial_year_id,
        ], $admin->id);

        $this->assertSame($quotation->id, $job->quotation_id);
        $this->assertSame($quotation->customer_id, $job->customer_id);
        $this->assertSame('confirmed', $job->status);
        $this->assertSame('converted', $quotation->fresh()->status);

        // The rates come through when the cost sheet is built.
        $sheet = app(CostSheetBuilder::class)->buildFor($job->fresh(), $admin->id);

        $this->assertEqualsWithDelta(
            (float) $quotation->lines->sum('amount'),
            (float) $sheet->revenue_total_inr,
            0.01
        );
    }

    public function test_only_an_approved_quotation_can_be_converted(): void
    {
        $quotation = Quotation::firstOrFail();
        $quotation->forceFill(['status' => 'draft'])->save();

        $this->expectException(RuntimeException::class);

        app(QuotationService::class)->convertToJob($quotation, [], $this->admin()->id);
    }

    public function test_a_revision_keeps_the_previous_version(): void
    {
        $admin = $this->admin();
        $quotation = Quotation::firstOrFail();
        $quotation->forceFill(['status' => 'sent'])->save();

        $revision = app(QuotationService::class)->revise($quotation, $admin->id);

        $this->assertSame(2, $revision->version);
        $this->assertSame($quotation->id, $revision->parent_quotation_id);
        $this->assertSame($quotation->lines()->count(), $revision->lines()->count());
        // The superseded version is retired, not deleted.
        $this->assertSame('expired', $quotation->fresh()->status);
        $this->assertDatabaseHas('quotations', ['id' => $quotation->id]);
    }

    public function test_a_quotation_cannot_jump_straight_from_draft_to_approved(): void
    {
        $quotation = Quotation::firstOrFail();
        $quotation->forceFill(['status' => 'draft'])->save();

        $this->expectException(RuntimeException::class);

        app(QuotationService::class)->transition($quotation, 'approved');
    }

    // ------------------------------------------------------------ cost sheet

    public function test_the_cost_sheet_excludes_expenses_that_are_not_approved(): void
    {
        $admin = $this->admin();
        $job = Job::whereHas('expenses')->firstOrFail();

        $sheetBefore = app(CostSheetBuilder::class)->buildFor($job, $admin->id);
        $costBefore = (float) $sheetBefore->cost_total_inr;

        $pending = $job->expenses()->where('status', '!=', 'approved')->first();
        $this->assertNotNull($pending, 'The seed should leave one expense unapproved.');

        $pending->update(['status' => 'approved']);

        $sheetAfter = app(CostSheetBuilder::class)->buildFor($job->fresh(), $admin->id);

        $this->assertGreaterThan($costBefore, (float) $sheetAfter->cost_total_inr);
    }

    public function test_grand_total_is_revenue_minus_cost(): void
    {
        $sheet = CostSheet::firstOrFail();

        $this->assertEqualsWithDelta(
            (float) $sheet->revenue_total_inr - (float) $sheet->cost_total_inr,
            (float) $sheet->grand_total_inr,
            0.01
        );
    }

    public function test_a_manual_line_survives_a_rebuild(): void
    {
        $admin = $this->admin();
        $sheet = CostSheet::firstOrFail();

        $sheet->lines()->create([
            'description' => 'Ad-hoc escort charge',
            'basis' => 'lumpsum',
            'quantity' => 1,
            'exchange_rate' => 1,
            'payment_terms' => 'prepaid',
            'sale_rate' => 5000, 'sale_amount' => 5000, 'sale_amount_inr' => 5000,
            'cost_rate' => 4000, 'cost_amount' => 4000, 'cost_amount_inr' => 4000,
            'is_manual' => true,
            'sort_order' => 99,
        ]);

        app(CostSheetBuilder::class)->buildFor($sheet->job, $admin->id);

        $this->assertDatabaseHas('cost_sheet_lines', [
            'cost_sheet_id' => $sheet->id,
            'description' => 'Ad-hoc escort charge',
        ]);
    }

    public function test_a_rebuild_does_not_add_again_a_charge_typed_by_hand(): void
    {
        $admin = $this->admin();
        $sheet = app(CostSheetBuilder::class)->buildFor(CostSheet::firstOrFail()->job, $admin->id);
        $derived = $sheet->lines->where('is_manual', false)->whereNotNull('charge_head_id')->firstOrFail();

        // Someone types the same charge on the sheet by hand.
        $sheet->lines()->create([
            'charge_head_id' => $derived->charge_head_id, 'description' => 'Typed by hand', 'basis' => 'lumpsum', 'quantity' => 1,
            'exchange_rate' => 1, 'payment_terms' => 'prepaid', 'sale_rate' => 1000, 'sale_amount' => 1000, 'sale_amount_inr' => 1000,
            'cost_rate' => 800, 'cost_amount' => 800, 'cost_amount_inr' => 800, 'is_manual' => true, 'sort_order' => 99,
        ]);

        $rebuilt = app(CostSheetBuilder::class)->buildFor($sheet->job->fresh(), $admin->id);

        $forHead = $rebuilt->lines->where('charge_head_id', $derived->charge_head_id);
        $this->assertCount(1, $forHead, 'the charge is on the sheet once');
        $this->assertTrue((bool) $forHead->first()->is_manual, 'and it is the hand-typed line');
        $this->assertNull(app(\App\Services\Jobs\JobStatement::class)->drift($rebuilt), 'a fresh rebuild is not called out of date');
    }

    public function test_a_locked_cost_sheet_cannot_be_rebuilt(): void
    {
        $sheet = CostSheet::firstOrFail();
        $sheet->update(['status' => 'locked']);

        $this->expectException(RuntimeException::class);

        app(CostSheetBuilder::class)->buildFor($sheet->job, $this->admin()->id);
    }

    // ------------------------------------------------------------ billing gate

    public function test_billing_is_blocked_until_the_required_originals_are_received(): void
    {
        $job = CostSheet::firstOrFail()->job;
        $gate = app(BillingGate::class);

        $this->assertFalse($gate->passes($job));
        $this->assertStringContainsString('Receiving Challan', $gate->blockReason($job));

        $this->expectException(RuntimeException::class);
        app(InvoiceBuilder::class)->draftFromJob($job, $this->admin()->id);
    }

    public function test_the_gate_opens_once_every_required_document_is_in(): void
    {
        $job = CostSheet::firstOrFail()->job;
        $gate = app(BillingGate::class);

        foreach ($gate->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create([
                'document_type_id' => $type->id,
                'state' => 'received',
                'received_on' => now()->toDateString(),
            ]);
        }

        $this->assertTrue($gate->passes($job->fresh()));
    }

    // ------------------------------------------------------------ invoicing

    private function billableJob(): Job
    {
        $job = CostSheet::firstOrFail()->job;

        foreach (app(BillingGate::class)->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create([
                'document_type_id' => $type->id,
                'state' => 'received',
                'received_on' => now()->toDateString(),
            ]);
        }

        return $job->fresh();
    }

    public function test_a_draft_invoice_carries_no_number_until_it_is_issued(): void
    {
        $admin = $this->admin();
        $invoice = app(InvoiceBuilder::class)->draftFromJob($this->billableJob(), $admin->id);

        $this->assertSame('draft', $invoice->status);
        $this->assertStringStartsWith('DRAFT-', $invoice->invoice_no);

        app(InvoiceBuilder::class)->issue($invoice, $admin->id);

        $issued = $invoice->fresh();
        $this->assertSame('issued', $issued->status);
        $this->assertStringNotContainsString('DRAFT', $issued->invoice_no);
        $this->assertStringContainsString('SLTR', $issued->invoice_no);
    }

    public function test_invoice_numbers_are_gapless_and_sequential(): void
    {
        $admin = $this->admin();
        $builder = app(InvoiceBuilder::class);
        $job = $this->billableJob();

        $numbers = [];

        for ($i = 0; $i < 3; $i++) {
            $invoice = $builder->draftFromJob($job, $admin->id);
            $builder->issue($invoice, $admin->id);
            $numbers[] = (int) substr(strrchr($invoice->fresh()->invoice_no, '/'), 1);
        }

        $this->assertSame([$numbers[0], $numbers[0] + 1, $numbers[0] + 2], $numbers);
    }

    public function test_an_issued_invoice_cannot_be_issued_again(): void
    {
        $admin = $this->admin();
        $invoice = app(InvoiceBuilder::class)->draftFromJob($this->billableJob(), $admin->id);
        app(InvoiceBuilder::class)->issue($invoice, $admin->id);

        $this->expectException(RuntimeException::class);
        app(InvoiceBuilder::class)->issue($invoice->fresh(), $admin->id);
    }

    public function test_a_domestic_invoice_to_a_west_bengal_customer_splits_cgst_and_sgst(): void
    {
        $admin = $this->admin();
        $job = $this->billableJob();

        // The billing entity is in West Bengal; put the customer there too.
        $customer = $job->customer;
        $customer->update([
            'country_state_id' => \App\Models\CountryState::where('name', 'West Bengal')->value('id'),
            'gstin' => '19AABCP1234A1Z5',
        ]);

        $invoice = app(InvoiceBuilder::class)->draftFromJob($job->fresh(), $admin->id, ['is_export' => false]);

        $this->assertGreaterThan(0, (float) $invoice->cgst_total);
        $this->assertEqualsWithDelta((float) $invoice->cgst_total, (float) $invoice->sgst_total, 0.01);
        $this->assertSame(0.0, (float) $invoice->igst_total);
    }

    public function test_a_domestic_invoice_to_another_state_charges_igst(): void
    {
        $admin = $this->admin();
        $job = $this->billableJob();

        $job->customer->update([
            'country_state_id' => \App\Models\CountryState::where('name', 'Delhi')->value('id'),
            'gstin' => '07AAACN2002N1ZQ',
        ]);

        $invoice = app(InvoiceBuilder::class)->draftFromJob($job->fresh(), $admin->id, ['is_export' => false]);

        $this->assertGreaterThan(0, (float) $invoice->igst_total);
        $this->assertSame(0.0, (float) $invoice->cgst_total);
    }

    public function test_an_export_invoice_under_lut_carries_no_tax(): void
    {
        $admin = $this->admin();
        $job = $this->billableJob();

        $invoice = app(InvoiceBuilder::class)->draftFromJob($job, $admin->id, [
            'is_export' => true,
            'is_lut' => true,
        ]);

        $this->assertTrue((bool) $invoice->is_zero_rated);
        $this->assertSame(0.0, (float) $invoice->cgst_total);
        $this->assertSame(0.0, (float) $invoice->sgst_total);
        $this->assertSame(0.0, (float) $invoice->igst_total);
        $this->assertEqualsWithDelta((float) $invoice->basic_total, (float) $invoice->grand_total, 1.0);
    }

    public function test_a_credit_note_reverses_an_issued_invoice_with_its_own_number(): void
    {
        $admin = $this->admin();
        $builder = app(InvoiceBuilder::class);

        $invoice = $builder->draftFromJob($this->billableJob(), $admin->id);
        $builder->issue($invoice, $admin->id);

        $note = $builder->creditNote($invoice->fresh(), $admin->id, 'Rate corrected after the customer query');
        $builder->issue($note, $admin->id);

        $this->assertSame('credit_note', $note->type);
        $this->assertSame($invoice->id, $note->against_invoice_id);
        $this->assertStringContainsString('CN', $note->fresh()->invoice_no);
        $this->assertEqualsWithDelta((float) $invoice->grand_total, (float) $note->fresh()->grand_total, 0.01);
    }

    public function test_a_partial_credit_note_totals_only_its_own_lines_even_when_the_invoice_lines_are_loaded(): void
    {
        $admin = $this->admin();
        $builder = app(InvoiceBuilder::class);

        $invoice = $builder->draftFromJob($this->billableJob(), $admin->id);
        $invoice = $builder->issue($invoice, $admin->id)->fresh();

        // Loading the lines first is what the screens and the seeder do; a copy must not inherit that loaded collection.
        $first = $invoice->lines->first();
        $this->assertGreaterThan(1, $invoice->lines->count());

        $note = $builder->creditNote($invoice, $admin->id, 'One line credited', [$first->id]);

        $this->assertSame(1, $note->lines()->count());
        $this->assertEqualsWithDelta((float) $first->basic_amount, (float) $note->fresh()->basic_total, 0.01);
        $this->assertLessThan((float) $invoice->grand_total, (float) $note->fresh()->grand_total);
    }

    public function test_an_invoice_with_a_payment_against_it_cannot_be_cancelled(): void
    {
        $admin = $this->admin();
        $builder = app(InvoiceBuilder::class);

        $invoice = $builder->draftFromJob($this->billableJob(), $admin->id);
        $builder->issue($invoice, $admin->id);
        $invoice->update(['paid_amount' => 100]);

        $this->expectException(RuntimeException::class);
        $builder->cancel($invoice->fresh(), 'Trying to cancel a paid invoice');
    }

    // ------------------------------------------------------------ receipts

    public function test_a_receipt_allocates_against_an_invoice_and_updates_its_status(): void
    {
        $admin = $this->admin();
        $builder = app(InvoiceBuilder::class);

        $invoice = $builder->draftFromJob($this->billableJob(), $admin->id);
        $builder->issue($invoice, $admin->id);
        $invoice = $invoice->fresh();

        $half = round((float) $invoice->grand_total_inr / 2, 2);

        $this->actingAs($admin)->post('/receipts', [
            'customer_id' => $invoice->customer_id,
            'receipt_date' => now()->toDateString(),
            'amount' => $half,
            'exchange_rate' => 1,
            'mode' => 'NEFT',
            'reference_no' => 'UTR123456',
            'allocations' => [$invoice->id => $half],
        ])->assertRedirect();

        $settled = $invoice->fresh();
        $this->assertSame('part_paid', $settled->status);
        $this->assertEqualsWithDelta($half, (float) $settled->paid_amount, 0.01);

        // Paying the rest closes it.
        $this->actingAs($admin)->post('/receipts', [
            'customer_id' => $invoice->customer_id,
            'receipt_date' => now()->toDateString(),
            'amount' => $settled->balanceDue(),
            'exchange_rate' => 1,
            'mode' => 'NEFT',
            'allocations' => [$invoice->id => $settled->balanceDue()],
        ])->assertRedirect();

        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function test_allocating_more_than_the_receipt_amount_is_rejected(): void
    {
        $admin = $this->admin();
        $builder = app(InvoiceBuilder::class);

        $invoice = $builder->draftFromJob($this->billableJob(), $admin->id);
        $builder->issue($invoice, $admin->id);

        $this->actingAs($admin)->post('/receipts', [
            'customer_id' => $invoice->customer_id,
            'receipt_date' => now()->toDateString(),
            'amount' => 1000,
            'exchange_rate' => 1,
            'allocations' => [$invoice->id => 5000],
        ])->assertSessionHas('error');

        $this->assertDatabaseMissing('receipts', ['amount' => 1000]);
    }

    public function test_an_allocation_never_exceeds_the_invoice_balance(): void
    {
        $admin = $this->admin();
        $builder = app(InvoiceBuilder::class);

        $invoice = $builder->draftFromJob($this->billableJob(), $admin->id);
        $builder->issue($invoice, $admin->id);
        $invoice = $invoice->fresh();

        $overpay = (float) $invoice->grand_total_inr + 10000;

        $this->actingAs($admin)->post('/receipts', [
            'customer_id' => $invoice->customer_id,
            'receipt_date' => now()->toDateString(),
            'amount' => $overpay,
            'exchange_rate' => 1,
            'allocations' => [$invoice->id => $overpay],
        ])->assertRedirect();

        // The surplus stays on account rather than overpaying the invoice.
        $this->assertEqualsWithDelta(
            (float) $invoice->grand_total_inr,
            (float) $invoice->fresh()->paid_amount,
            0.01
        );
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    // ------------------------------------------------------------ permissions

    public function test_operation_cannot_issue_an_invoice(): void
    {
        $admin = $this->admin();
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();

        $invoice = app(InvoiceBuilder::class)->draftFromJob($this->billableJob(), $admin->id);

        $this->actingAs($operation)->post("/invoices/{$invoice->id}/issue")->assertForbidden();
        $this->assertSame('draft', $invoice->fresh()->status);
    }

    public function test_operation_cannot_approve_its_own_expense(): void
    {
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();

        $expense = ExpenseEntry::where('status', '!=', 'approved')->firstOrFail();

        $this->actingAs($operation)
            ->patch("/expenses/{$expense->id}/approve")
            ->assertForbidden();

        $this->assertNotSame('approved', $expense->fresh()->status);
    }

    public function test_finance_can_approve_an_expense(): void
    {
        $finance = User::where('email', 'finance@example.com')->firstOrFail();
        $finance->forceFill(['must_change_password' => false])->save();

        $expense = ExpenseEntry::where('status', '!=', 'approved')->firstOrFail();

        $this->actingAs($finance)
            ->patch("/expenses/{$expense->id}/approve")
            ->assertRedirect();

        $this->assertSame('approved', $expense->fresh()->status);
    }
}
