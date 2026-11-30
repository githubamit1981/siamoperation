<?php

namespace Tests\Feature;

use App\Models\CostSheet;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use App\Services\Accounts\AccountsExport;
use App\Services\Billing\BillingGate;
use App\Services\Billing\InvoiceBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The accounts (Tally) export: balanced vouchers of every kind, well-formed XML, the period, the ledger names and the rights. */
class AccountsExportTest extends TestCase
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

    /** A tax invoice and a credit note against it, a receipt paid net of TDS, a vendor bill and its payment. */
    private function books(): array
    {
        $job = CostSheet::firstOrFail()->job;

        foreach (app(BillingGate::class)->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create(['document_type_id' => $type->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
        }

        $builder = app(InvoiceBuilder::class);
        $invoice = $builder->issue($builder->draftFromJob($job->fresh(), $this->admin->id, ['invoice_date' => '2026-07-10']), $this->admin->id)->fresh();
        $credit = $builder->issue($builder->creditNote($invoice, $this->admin->id, 'Rate corrected'), $this->admin->id)->fresh();
        $credit->forceFill(['invoice_date' => '2026-07-12'])->save();

        $this->post('/receipts', [
            'customer_id' => $invoice->customer_id, 'receipt_date' => '2026-07-20', 'amount' => 9000, 'exchange_rate' => 1, 'mode' => 'NEFT', 'reference_no' => 'UTR9',
            'allocations' => [$invoice->id => 9000], 'tds' => [$invoice->id => 100],
        ])->assertSessionHasNoErrors();

        $vendor = Vendor::firstOrFail();
        $bill = VendorBill::create([
            'vendor_id' => $vendor->id, 'job_id' => $job->id, 'bill_no' => 'TB/EXP/1', 'bill_date' => '2026-07-15', 'due_date' => '2026-08-15', 'basic_amount' => 10000,
            'cgst_amount' => 250, 'sgst_amount' => 250, 'igst_amount' => 0, 'tds_amount' => 100, 'debit_note_amount' => 0, 'total_amount' => 10500, 'payable_amount' => 10400,
            'paid_amount' => 0, 'status' => 'approved', 'exchange_rate' => 1,
        ]);
        VendorPayment::create(['payment_no' => 'VP/EXP/1', 'vendor_id' => $vendor->id, 'payment_date' => '2026-07-25', 'amount' => 10400, 'mode' => 'NEFT']);

        return [$invoice, $credit, $bill, $job];
    }

    public function test_every_kind_of_voucher_is_built_and_every_one_balances_to_the_paisa(): void
    {
        $this->books();

        $vouchers = app(AccountsExport::class)->vouchers('2026-07-01', '2026-07-31');
        $types = $vouchers->pluck('type')->unique()->sort()->values()->all();

        $this->assertSame(['Credit Note', 'Payment', 'Purchase', 'Receipt', 'Sales'], $types);

        foreach ($vouchers as $voucher) {
            $this->assertEqualsWithDelta(0.0, array_sum(array_column($voucher['entries'], 'amount')), 0.005, "{$voucher['type']} {$voucher['number']} does not balance");
        }
    }

    public function test_a_sale_debits_the_customer_and_credits_sales_and_tax_and_a_credit_note_reverses_it(): void
    {
        [$invoice, $credit] = $this->books();
        $vouchers = app(AccountsExport::class)->vouchers('2026-07-01', '2026-07-31')->keyBy('number');

        $sale = collect($vouchers[$invoice->invoice_no]['entries']);
        $this->assertEqualsWithDelta((float) $invoice->grand_total_inr, $sale->firstWhere('ledger', $invoice->customer->name)['amount'], 0.01, 'the customer is debited the invoice total');
        $this->assertEqualsWithDelta(-(float) $invoice->basic_total, $sale->firstWhere('ledger', 'Sales - Freight Services')['amount'], 0.01);

        $reversal = collect($vouchers[$credit->invoice_no]['entries']);
        $this->assertEqualsWithDelta(-(float) $credit->grand_total_inr, $reversal->firstWhere('ledger', $credit->customer->name)['amount'], 0.01, 'the customer is credited');
        $this->assertEqualsWithDelta((float) $credit->basic_total, $reversal->firstWhere('ledger', 'Sales - Freight Services')['amount'], 0.01, 'sales is debited back');
    }

    public function test_a_receipt_net_of_tds_banks_the_cash_and_books_the_deduction_to_the_tds_ledger(): void
    {
        $this->books();
        $receipt = collect(app(AccountsExport::class)->vouchers('2026-07-01', '2026-07-31', ['receipts'])->first()['entries']);

        $this->assertEqualsWithDelta(9000.0, $receipt->firstWhere('ledger', 'Bank Account')['amount'], 0.01);
        $this->assertEqualsWithDelta(100.0, $receipt->firstWhere('ledger', 'TDS Receivable')['amount'], 0.01);
        $this->assertEqualsWithDelta(-9100.0, $receipt->first(fn ($e) => ! in_array($e['ledger'], ['Bank Account', 'TDS Receivable'], true))['amount'], 0.01, 'the customer is credited cash plus TDS');
    }

    public function test_a_purchase_books_the_cost_and_input_tax_and_credits_the_vendor_net_of_tds(): void
    {
        $this->books();
        $purchase = collect(app(AccountsExport::class)->vouchers('2026-07-01', '2026-07-31', ['purchases'])->first()['entries']);

        $this->assertEqualsWithDelta(10000.0, $purchase->firstWhere('ledger', 'Freight and Other Charges')['amount'], 0.01);
        $this->assertEqualsWithDelta(250.0, $purchase->firstWhere('ledger', 'Input CGST')['amount'], 0.01);
        $this->assertEqualsWithDelta(-100.0, $purchase->firstWhere('ledger', 'TDS Payable')['amount'], 0.01);
        $this->assertEqualsWithDelta(-10400.0, $purchase->first(fn ($e) => $e['ledger'] === Vendor::firstOrFail()->name)['amount'], 0.01);
    }

    public function test_only_documents_dated_in_the_period_are_exported_and_kinds_can_be_chosen(): void
    {
        $this->books();
        $export = app(AccountsExport::class);

        $this->assertCount(0, $export->vouchers('2026-08-01', '2026-08-31'));
        $this->assertSame(['Receipt'], $export->vouchers('2026-07-01', '2026-07-31', ['receipts'])->pluck('type')->unique()->all());
    }

    public function test_the_tally_xml_is_well_formed_and_carries_debits_and_credits_the_way_tally_expects(): void
    {
        [$invoice] = $this->books();

        $response = $this->get('/reports/accounts-export?from=2026-07-01&to=2026-07-31&export=xml')->assertOk();
        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));

        $dom = new \DOMDocument;
        $this->assertTrue($dom->loadXML($response->getContent()), 'the XML must parse');
        $xpath = new \DOMXPath($dom);

        $sales = $xpath->query('//VOUCHER[@VCHTYPE="Sales"]')->item(0);
        $this->assertSame('20260710', $xpath->query('DATE', $sales)->item(0)->textContent);
        $this->assertSame($invoice->invoice_no, $xpath->query('VOUCHERNUMBER', $sales)->item(0)->textContent);
        $this->assertSame($invoice->customer->name, $xpath->query('PARTYLEDGERNAME', $sales)->item(0)->textContent);

        $debit = $xpath->query('ALLLEDGERENTRIES.LIST[ISDEEMEDPOSITIVE="Yes"]', $sales)->item(0);
        $this->assertSame($invoice->customer->name, $xpath->query('LEDGERNAME', $debit)->item(0)->textContent);
        // Tally's convention: the party (debit) line is deemed positive with a NEGATIVE amount; credit lines are positive.
        $this->assertEqualsWithDelta(-(float) $invoice->grand_total_inr, (float) $xpath->query('AMOUNT', $debit)->item(0)->textContent, 0.01);
        $credits = $xpath->query('ALLLEDGERENTRIES.LIST[ISDEEMEDPOSITIVE="No"]', $sales);
        $this->assertGreaterThan(0, $credits->length, 'credit lines are present');
        $this->assertGreaterThan(0, (float) $xpath->query('AMOUNT', $credits->item(0))->item(0)->textContent);
    }

    public function test_the_ledger_names_come_from_settings_and_a_named_company_is_written_into_the_xml(): void
    {
        $this->books();
        Setting::put('accounts.sales_ledger', 'Freight Income', 'accounts export');
        Setting::put('accounts.company', 'Example Logistics Pvt Ltd', 'accounts export');

        $xml = $this->get('/reports/accounts-export?from=2026-07-01&to=2026-07-31&export=xml')->getContent();

        $this->assertStringContainsString('<LEDGERNAME>Freight Income</LEDGERNAME>', $xml);
        $this->assertStringNotContainsString('Sales - Freight Services', $xml);
        $this->assertStringContainsString('<SVCURRENTCOMPANY>Example Logistics Pvt Ltd</SVCURRENTCOMPANY>', $xml);
    }

    public function test_special_characters_in_party_names_are_escaped_in_the_xml(): void
    {
        [$invoice] = $this->books();
        $invoice->customer->update(['name' => 'Smith & Sons <Exports> "Ltd"']);

        $xml = $this->get('/reports/accounts-export?from=2026-07-01&to=2026-07-31&export=xml')->getContent();

        $dom = new \DOMDocument;
        $this->assertTrue($dom->loadXML($xml));
        $this->assertStringContainsString('Smith &amp; Sons &lt;Exports&gt;', $xml);
    }

    public function test_the_excel_check_sheet_and_the_preview_page_work(): void
    {
        $this->books();

        $this->get('/reports/accounts-export?from=2026-07-01&to=2026-07-31')->assertOk()->assertSee('Accounts export')->assertSee('Sales - Freight Services')->assertSee('Try it on a practice company');
        $this->get('/reports/accounts-export?from=2026-07-01&to=2026-07-31&export=csv')->assertOk();
        $this->get('/reports')->assertSee('Accounts Export (Tally)');
    }

    public function test_only_people_who_can_see_both_sales_and_purchases_may_export(): void
    {
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();

        if (! $operation->hasPermission('invoices.view') || ! $operation->hasPermission('vendor_bills.view')) {
            $this->actingAs($operation)->get('/reports/accounts-export')->assertForbidden();
        }

        $this->actingAs($this->admin)->get('/reports/accounts-export')->assertOk();
    }

    public function test_the_ledger_names_are_edited_and_saved_on_the_settings_screen(): void
    {
        $this->get('/settings')->assertOk()->assertSee('Sales ledger')->assertSee('Bank ledger');

        $this->put('/settings', ['accounts_bank' => '<b>HDFC Current A/c</b>', 'accounts_sales_ledger' => 'Freight Income'])->assertRedirect();

        $this->assertSame('HDFC Current A/c', Setting::get('accounts.bank', ''), 'markup is stripped');
        $this->assertSame('Freight Income', Setting::get('accounts.sales_ledger', ''));
    }

    public function test_an_invoice_outside_the_period_and_a_draft_are_left_out(): void
    {
        [$invoice] = $this->books();
        $job = Job::firstOrFail();
        Invoice::create([
            'invoice_no' => 'DRAFT-X', 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id, 'type' => 'tax', 'invoice_date' => '2026-07-11',
            'due_date' => '2026-07-30', 'grand_total' => 1, 'grand_total_inr' => 1, 'paid_amount' => 0, 'status' => 'draft', 'exchange_rate' => 1, 'is_export' => false, 'is_lut' => false, 'is_zero_rated' => false,
        ]);

        $numbers = app(AccountsExport::class)->vouchers('2026-07-01', '2026-07-31', ['sales'])->pluck('number')->all();

        $this->assertContains($invoice->invoice_no, $numbers);
        $this->assertNotContains('DRAFT-X', $numbers);
    }
}
