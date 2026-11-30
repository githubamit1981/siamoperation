<?php

namespace Tests\Feature;

use App\Models\ChargeHead;
use App\Models\CostSheet;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Billing\BillingGate;
use App\Services\Billing\Gstr3bSummary;
use App\Services\Billing\InvoiceBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Debit notes, the credit-note sign in receivables and the GST reports, invoice PDF and the GSTR-3B summary. */
class BillingNotesAndReturnsTest extends TestCase
{
    use RefreshDatabase;

    private Invoice $invoice;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // The period tests ask for "this month" and date records "today". On the last day of a month, SQLite compares
        // today's timestamp with the bare end date and leaves it out; mid-month the result does not depend on the day.
        $this->travelTo(now()->startOfMonth()->addDays(14)->setTime(12, 0));
        $this->seed();

        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->admin->forceFill(['must_change_password' => false])->save();

        $job = CostSheet::firstOrFail()->job;

        foreach (app(BillingGate::class)->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create(['document_type_id' => $type->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
        }

        $builder = app(InvoiceBuilder::class);
        $draft = $builder->draftFromJob($job->fresh(), $this->admin->id);
        $this->invoice = $builder->issue($draft, $this->admin->id)->fresh();
    }

    public function test_the_invoice_downloads_as_a_pdf(): void
    {
        $response = $this->actingAs($this->admin)->get("/invoices/{$this->invoice->id}/pdf")->assertOk();

        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('application/pdf', $response->headers->get('content-type'));
    }

    public function test_a_debit_note_keeps_the_invoices_tax_treatment_and_takes_a_dn_number(): void
    {
        $head = ChargeHead::whereNotNull('hsn_sac_code_id')->firstOrFail();

        $this->actingAs($this->admin)->post("/invoices/{$this->invoice->id}/debit-note", [
            'reason' => 'Extra detention agreed with the customer',
            'lines' => [['charge_head_id' => $head->id, 'description' => 'Extra detention, 2 days', 'amount' => 3000], ['description' => '', 'amount' => '']],
        ])->assertRedirect();

        $note = Invoice::where('type', 'debit_note')->firstOrFail();

        $this->assertSame($this->invoice->id, $note->against_invoice_id);
        $this->assertSame('draft', $note->status);
        $this->assertCount(1, $note->lines);
        $this->assertEquals(3000, $note->basic_total);
        $this->assertSame($this->invoice->place_of_supply, $note->place_of_supply);
        $this->assertGreaterThan(3000, (float) $note->grand_total);   // tax was added

        app(InvoiceBuilder::class)->issue($note, $this->admin->id);
        $this->assertStringContainsString('DN', $note->fresh()->invoice_no);
    }

    public function test_a_debit_note_needs_an_issued_tax_invoice_and_at_least_one_charge(): void
    {
        $admin = $this->admin;

        $this->actingAs($admin)->post("/invoices/{$this->invoice->id}/debit-note", ['reason' => 'No lines given', 'lines' => [['amount' => 0]]])
            ->assertSessionHas('error');

        $creditNote = app(InvoiceBuilder::class)->creditNote($this->invoice, $admin->id, 'Rate corrected');
        app(InvoiceBuilder::class)->issue($creditNote, $admin->id);

        $this->actingAs($admin)->post("/invoices/{$creditNote->id}/debit-note", ['reason' => 'Nope nope', 'lines' => [['amount' => 100]]])
            ->assertSessionHas('error');
        $this->assertSame(0, Invoice::where('type', 'debit_note')->count());
    }

    public function test_a_credit_note_reduces_what_the_customer_owes(): void
    {
        $builder = app(InvoiceBuilder::class);
        $customer = $this->invoice->customer;
        $before = $customer->outstandingAmount();

        $this->assertEqualsWithDelta((float) $this->invoice->grand_total_inr, $before, 0.01);

        $note = $builder->creditNote($this->invoice, $this->admin->id, 'Full reversal of the invoice');
        $builder->issue($note, $this->admin->id);

        $this->assertEqualsWithDelta(0.0, $customer->fresh()->outstandingAmount(), 0.01);

        // The receivables tiles agree with the customer's own figure.
        $this->actingAs($this->admin)->get('/invoices')->assertOk();
        $this->assertEqualsWithDelta(0.0, (float) $this->actingAs($this->admin)->get('/invoices')->viewData('stats')['outstanding'], 0.01);
    }

    public function test_the_gst_register_nets_credit_notes_off_the_period_totals(): void
    {
        $builder = app(InvoiceBuilder::class);
        $note = $builder->creditNote($this->invoice, $this->admin->id, 'Full reversal of the invoice');
        $builder->issue($note, $this->admin->id);

        $from = now()->startOfMonth()->toDateString();
        $to = now()->endOfMonth()->toDateString();
        $totals = $this->actingAs($this->admin)->get("/reports/gst-register?from={$from}&to={$to}")->assertOk()->viewData('totals');

        $this->assertEqualsWithDelta(0.0, (float) $totals->taxable, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $totals->cgst, 0.01);
    }

    public function test_gstr3b_splits_supplies_and_nets_credit_notes(): void
    {
        $from = now()->startOfMonth()->toDateString();
        $to = now()->endOfMonth()->toDateString();

        $summary = app(Gstr3bSummary::class)->build($from, $to);

        $this->assertEqualsWithDelta((float) $this->invoice->basic_total, $summary['outward']['3.1a']['taxable'] + $summary['outward']['3.1c']['taxable'], 0.01);
        $this->assertEqualsWithDelta((float) $this->invoice->cgst_total, $summary['outward']['3.1a']['cgst'], 0.01);
        $this->assertEqualsWithDelta(0.0, $summary['outward']['3.1b']['taxable'], 0.01);

        $builder = app(InvoiceBuilder::class);
        $builder->issue($builder->creditNote($this->invoice, $this->admin->id, 'Full reversal of the invoice'), $this->admin->id);

        $net = app(Gstr3bSummary::class)->build($from, $to);
        $this->assertEqualsWithDelta(0.0, $net['outward']['3.1a']['taxable'] + $net['outward']['3.1c']['taxable'], 0.01);
        $this->assertEqualsWithDelta(0.0, $net['outward']['3.1a']['cgst'], 0.01);
    }

    public function test_gstr3b_treats_an_export_as_zero_rated_and_takes_credit_from_approved_expenses(): void
    {
        $this->invoice->forceFill(['is_zero_rated' => true])->save();
        $job = $this->invoice->job;
        \App\Models\ExpenseEntry::create([
            'job_id' => $job->id, 'narration_text' => 'Toll', 'quantity' => 1, 'rate' => 1000, 'basic_amount' => 1000,
            'cgst_percent' => 9, 'cgst_amount' => 90, 'sgst_percent' => 9, 'sgst_amount' => 90, 'total_amount' => 1180, 'total_amount_inr' => 1180,
            'exchange_rate' => 1, 'status' => 'approved', 'approved_at' => now(),
        ]);
        \App\Models\ExpenseEntry::create([
            'job_id' => $job->id, 'narration_text' => 'Unapproved', 'quantity' => 1, 'rate' => 1000, 'basic_amount' => 1000,
            'cgst_amount' => 500, 'total_amount' => 1500, 'total_amount_inr' => 1500, 'exchange_rate' => 1, 'status' => 'draft',
        ]);

        $summary = app(Gstr3bSummary::class)->build(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString());

        $this->assertEqualsWithDelta((float) $this->invoice->basic_total, $summary['outward']['3.1b']['taxable'], 0.01);
        $this->assertEqualsWithDelta(90.0, $summary['itc']['cgst'], 0.01);
        $this->assertSame(1, $summary['itc']['bills']);
    }

    public function test_the_gstr3b_screen_and_csv_load(): void
    {
        $from = now()->startOfMonth()->toDateString();
        $to = now()->endOfMonth()->toDateString();

        $this->actingAs($this->admin)->get("/reports/gstr3b?from={$from}&to={$to}")->assertOk()->assertSee('not a return');
        $csv = $this->actingAs($this->admin)->get("/reports/gstr3b?from={$from}&to={$to}&export=csv")->assertOk();
        $this->assertStringContainsString('Outward taxable supplies', $csv->streamedContent());
    }
}
