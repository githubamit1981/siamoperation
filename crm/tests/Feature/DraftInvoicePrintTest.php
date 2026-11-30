<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Billing\BillingGate;
use App\Services\Billing\InvoiceBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A draft invoice can be viewed, printed and saved as PDF, each copy marked DRAFT; an issued one is not. */
class DraftInvoicePrintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@example.com')->firstOrFail());
    }

    private function draft(): \App\Models\Invoice
    {
        $job = \App\Models\CostSheet::firstOrFail()->job;

        foreach (app(BillingGate::class)->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create(['document_type_id' => $type->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
        }

        return app(InvoiceBuilder::class)->draftFromJob($job->fresh(), auth()->id());
    }

    public function test_a_draft_offers_view_print_and_pdf_and_every_copy_is_marked_draft(): void
    {
        $invoice = $this->draft();

        $this->get("/invoices/{$invoice->id}")->assertOk()->assertSee('View draft')->assertSee('Print draft')->assertSee('Draft PDF');

        $this->get("/invoices/{$invoice->id}/print")->assertOk()->assertSee('not a valid tax invoice')->assertDontSee('window.print(); });', false);
        $this->get("/invoices/{$invoice->id}/print?print=1")->assertOk()->assertSee('window.print(); });', false);

        $pdf = $this->get("/invoices/{$invoice->id}/pdf")->assertOk();
        $this->assertStringContainsString('Draft invoice ' . $invoice->id . '.pdf', $pdf->headers->get('content-disposition'));
    }

    public function test_an_issued_invoice_prints_without_the_draft_marks(): void
    {
        $invoice = app(InvoiceBuilder::class)->issue($this->draft(), auth()->id())->fresh();

        $this->get("/invoices/{$invoice->id}")->assertOk()->assertDontSee('View draft');
        $this->get("/invoices/{$invoice->id}/print")->assertOk()->assertDontSee('not a valid tax invoice')->assertSee($invoice->invoice_no);
    }
}
