<?php

namespace Tests\Feature;

use App\Models\ChargeHead;
use App\Models\CostSheet;
use App\Models\CostSheetLine;
use App\Models\Invoice;
use App\Models\InvoiceCategory;
use App\Models\Job;
use App\Models\JobSellChange;
use App\Models\Role;
use App\Models\User;
use App\Services\Billing\InvoiceBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A draft proforma changed straight into the tax invoice, and charges added to a proforma (draft or issued) so they get billed. */
class ProformaToTaxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Job $job;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->admin->forceFill(['must_change_password' => false])->save();

        // Billed inside West Bengal (CGST + SGST at 9% for service), with one sell line: SERVICE 30,000.
        $this->job = CostSheet::firstOrFail()->job;
        $entity = $this->job->billingEntity;
        $this->job->customer->forceFill(['country_state_id' => $entity->country_state_id, 'country_id' => $entity->country_id, 'gstin' => '19AADCH6006H1ZP'])->save();
        $sheet = $this->job->costSheet;
        $sheet->lines()->delete();
        $sheet->forceFill(['status' => 'draft'])->save();
        $sheet->lines()->create([
            'charge_head_id' => $this->headId('SERVICE'), 'description' => 'Service charge', 'basis' => 'lumpsum', 'quantity' => 1,
            'exchange_rate' => 1, 'payment_terms' => 'prepaid', 'sale_rate' => 30000, 'sale_amount' => 30000, 'sale_amount_inr' => 30000,
            'cost_rate' => 0, 'cost_amount' => 0, 'cost_amount_inr' => 0, 'is_manual' => true, 'sort_order' => 0,
        ]);
        $sheet->refresh()->recalculateTotals();
        $sheet->save();
        $this->job->refresh();
    }

    private function headId(string $code): int
    {
        return (int) ChargeHead::where('code', $code)->value('id');
    }

    private function draft(string $type): Invoice
    {
        return app(InvoiceBuilder::class)->draftFromJob($this->job->fresh(), $this->admin->id, [
            'type' => $type, 'invoice_category_id' => InvoiceCategory::where('code', 'SERVICE')->value('id'), 'override_gate' => true,
            'line_ids' => [$this->job->costSheet->lines()->value('id')],
        ]);
    }

    private function addCharge(Invoice $invoice, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->post("/invoices/{$invoice->id}/charges", [
            'charge_head_id' => $this->headId('SERVICE'), 'description' => 'Extra handling', 'quantity' => 2, 'rate' => 500, 'reason' => 'Customer asked for extra handling',
        ]);
    }

    public function test_a_draft_proforma_becomes_a_tax_invoice_draft(): void
    {
        $pi = $this->draft('proforma');
        $lineIds = $pi->lines->pluck('cost_sheet_line_id')->all();

        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/to-tax")->assertSessionHas('success');

        $pi->refresh();
        $this->assertSame('tax', $pi->type);
        $this->assertSame('draft', $pi->status);
        $this->assertSame($lineIds, $pi->lines()->pluck('cost_sheet_line_id')->all());

        app(InvoiceBuilder::class)->issue($pi, $this->admin->id);
        $this->assertStringStartsNotWith('PI', $pi->fresh()->invoice_no);
    }

    public function test_refused_when_a_charge_is_already_billed(): void
    {
        app(InvoiceBuilder::class)->issue($this->draft('tax'), $this->admin->id);
        $pi = $this->draft('proforma');

        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/to-tax")->assertSessionHas('error', fn ($m) => str_contains($m, 'Service charge'));

        $this->assertSame('proforma', $pi->fresh()->type);
    }

    public function test_an_issued_proforma_cannot_change(): void
    {
        $pi = $this->draft('proforma');
        app(InvoiceBuilder::class)->issue($pi, $this->admin->id);

        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/to-tax")->assertSessionHas('error');

        $this->assertSame('proforma', $pi->fresh()->type);
    }

    public function test_admin_adds_a_charge_to_a_draft_proforma(): void
    {
        $pi = $this->draft('proforma');
        $before = (float) $pi->grand_total;

        $this->addCharge($pi)->assertSessionHas('success');

        $sheetLine = CostSheetLine::where('description', 'Extra handling')->firstOrFail();
        $this->assertEquals(1000, (float) $sheetLine->sale_amount);
        $this->assertTrue((bool) $sheetLine->is_manual);
        $this->assertSame('Customer asked for extra handling', JobSellChange::where('cost_sheet_line_id', $sheetLine->id)->value('reason'));

        $line = $pi->lines()->where('cost_sheet_line_id', $sheetLine->id)->firstOrFail();
        $this->assertEquals(1000, (float) $line->basic_amount);
        $this->assertEquals(90, (float) $line->cgst_amount);
        $this->assertEquals(90, (float) $line->sgst_amount);
        $this->assertEqualsWithDelta($before + 1180, (float) $pi->fresh()->grand_total, 0.01);
    }

    public function test_adding_to_an_issued_proforma_keeps_the_old_version(): void
    {
        $pi = $this->draft('proforma');
        app(InvoiceBuilder::class)->issue($pi, $this->admin->id);
        $before = (float) $pi->fresh()->grand_total;

        $this->addCharge($pi)->assertSessionHas('success');

        $this->assertSame(1, $pi->revisions()->count());
        $this->assertSame('Customer asked for extra handling', $pi->revisions()->value('reason'));
        $this->assertEqualsWithDelta($before + 1180, (float) $pi->fresh()->grand_total, 0.01);
    }

    public function test_an_added_charge_is_billed_once(): void
    {
        $pi = $this->draft('proforma');
        $this->addCharge($pi)->assertSessionHas('success');
        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/to-tax")->assertSessionHas('success');
        app(InvoiceBuilder::class)->issue($pi->fresh(), $this->admin->id);

        $added = CostSheetLine::where('description', 'Extra handling')->value('id');
        $this->assertContains($added, app(InvoiceBuilder::class)->billedSheetLineIds($this->job->fresh()));
    }

    public function test_only_admin_adds_charges(): void
    {
        $finance = User::create([
            'name' => 'Finance Person', 'email' => uniqid('fin') . '@siamglobal.in', 'role_id' => Role::where('slug', Role::FINANCE)->value('id'),
            'password' => bcrypt('irrelevant'), 'is_active' => true, 'must_change_password' => false,
            'password_changed_at' => now(), 'email_verified_at' => now(),
        ]);
        $pi = $this->draft('proforma');

        $this->addCharge($pi, $finance)->assertForbidden();

        $this->assertSame(1, $pi->lines()->count());
    }

    public function test_the_proforma_page_offers_the_change_and_the_add_charge_form(): void
    {
        $pi = $this->draft('proforma');

        $this->actingAs($this->admin)->get("/invoices/{$pi->id}")->assertOk()
            ->assertSee('action="' . route('invoices.to-tax', $pi) . '"', false)
            ->assertSee('action="' . route('invoices.add-charge', $pi) . '"', false);

        $finance = User::where('email', 'finance@example.com')->firstOrFail();
        $finance->forceFill(['must_change_password' => false])->save();
        $this->actingAs($finance)->get("/invoices/{$pi->id}")->assertOk()
            ->assertSee(route('invoices.to-tax', $pi))
            ->assertDontSee(route('invoices.add-charge', $pi));

        $tax = $this->draft('tax');
        $this->actingAs($this->admin)->get("/invoices/{$tax->id}")->assertOk()
            ->assertDontSee(route('invoices.to-tax', $tax))
            ->assertDontSee(route('invoices.add-charge', $tax));
    }

    /** An extra sell charge comes on top of the quoted charge with the same head: a rebuild must keep both. */
    public function test_an_extra_charge_does_not_wipe_the_quoted_charge_on_rebuild(): void
    {
        $builder = app(\App\Services\CostSheets\CostSheetBuilder::class);
        $this->job->costSheet->lines()->delete();
        $sheet = $builder->buildFor($this->job->fresh(), $this->admin->id);
        $derived = $sheet->lines()->where('is_manual', false)->where('sale_amount', '>', 0)->whereNotNull('charge_head_id')->firstOrFail();
        $revenue = (float) $sheet->lines()->sum('sale_amount');
        $this->assertGreaterThan(0, $revenue);

        app(\App\Services\Jobs\JobSell::class)->addExtra($this->job->fresh(), $this->admin, $derived->charge_head_id, 'Extra on the same head', 1, 500, 'Customer asked');
        $sheet = $builder->buildFor($this->job->fresh(), $this->admin->id);

        $this->assertTrue($sheet->lines()->where('is_manual', false)->where('charge_head_id', $derived->charge_head_id)->exists());
        $this->assertEqualsWithDelta($revenue + 500, (float) $sheet->lines()->sum('sale_amount'), 0.01);
    }

    public function test_refused_when_the_charges_changed_since_the_proforma(): void
    {
        $pi = $this->draft('proforma');
        $this->job->costSheet->lines()->update(['sale_rate' => 35000, 'sale_amount' => 35000, 'sale_amount_inr' => 35000]);

        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/to-tax")->assertSessionHas('error', fn ($m) => str_contains($m, 'changed'));
        $this->assertSame('proforma', $pi->fresh()->type);

        // A rebuild drops the link from the proforma's lines to the cost sheet altogether.
        $this->job->costSheet->lines()->delete();
        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/to-tax")->assertSessionHas('error', fn ($m) => str_contains($m, 'changed'));
        $this->assertSame('proforma', $pi->fresh()->type);
    }

    public function test_the_tax_invoice_is_dated_the_day_it_is_changed(): void
    {
        $this->job->customer->forceFill(['credit_days' => 15])->save();
        $pi = $this->draft('proforma');
        $pi->update(['invoice_date' => today()->subDays(40), 'due_date' => today()->subDays(25)]);

        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/to-tax")->assertSessionHas('success');

        $pi->refresh();
        $this->assertSame(today()->toDateString(), $pi->invoice_date->toDateString());
        $this->assertSame(today()->addDays(15)->toDateString(), $pi->due_date->toDateString());
    }

    public function test_a_charge_of_another_bill_type_is_refused(): void
    {
        $pi = $this->draft('proforma'); // a Service bill

        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/charges", [
            'charge_head_id' => $this->headId('TRANS'), 'description' => 'Truck', 'quantity' => 1, 'rate' => 500, 'reason' => 'Asked',
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'Transport'));

        $this->assertSame(1, $pi->lines()->count());
        $this->assertSame(0, CostSheetLine::where('description', 'Truck')->count());
    }

    /** Transport (Exempted Item) bills the same transport charges as the Transport bill, without GST. */
    public function test_transport_charges_can_be_added_to_an_exempted_transport_proforma(): void
    {
        $pi = app(InvoiceBuilder::class)->draftFromJob($this->job->fresh(), $this->admin->id, [
            'type' => 'proforma', 'invoice_category_id' => InvoiceCategory::where('code', 'TRANSPORT_EXEMPT')->value('id'),
            'override_gate' => true, 'exemption_confirmed' => true, 'line_ids' => [$this->job->costSheet->lines()->value('id')],
        ]);
        $trans = ChargeHead::findOrFail($this->headId('TRANS'));

        $this->actingAs($this->admin)->get("/invoices/{$pi->id}")->assertOk()
            ->assertSee('<option value="' . $trans->id . '"', false);

        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/charges", [
            'charge_head_id' => $trans->id, 'description' => 'Second container', 'quantity' => 1, 'rate' => 48000, 'reason' => 'Extra container',
        ])->assertSessionHas('success');

        $line = $pi->lines()->where('narration_text', 'Second container')->firstOrFail();
        $this->assertEquals(48000, (float) $line->basic_amount);
        $this->assertEquals(0, (float) $line->cgst_amount + (float) $line->sgst_amount + (float) $line->igst_amount);
    }

    public function test_the_same_charge_is_not_added_twice_in_a_row(): void
    {
        $pi = $this->draft('proforma');

        $this->addCharge($pi)->assertSessionHas('success');
        $this->addCharge($pi)->assertSessionHas('error');

        $this->assertSame(2, $pi->lines()->count());
        $this->assertSame(1, CostSheetLine::where('description', 'Extra handling')->count());
    }

    /** A second charge on the job's cost sheet, not on the proforma yet: Loading 2,500 (a Service charge). */
    private function loadingLine(): CostSheetLine
    {
        return $this->job->costSheet->lines()->create([
            'charge_head_id' => $this->headId('SERVICE'), 'description' => 'Loading Charges', 'basis' => 'lumpsum', 'quantity' => 1,
            'exchange_rate' => 1, 'payment_terms' => 'prepaid', 'sale_rate' => 2500, 'sale_amount' => 2500, 'sale_amount_inr' => 2500,
            'cost_rate' => 0, 'cost_amount' => 0, 'cost_amount_inr' => 0, 'is_manual' => true, 'sort_order' => 1,
        ]);
    }

    private function finance(): User
    {
        $finance = User::where('email', 'finance@example.com')->firstOrFail();
        $finance->forceFill(['must_change_password' => false])->save();

        return $finance;
    }

    public function test_ticked_job_charges_are_added_to_a_draft_proforma(): void
    {
        $pi = $this->draft('proforma');
        $loading = $this->loadingLine();
        $before = (float) $pi->grand_total;

        $this->actingAs($this->finance())->get("/invoices/{$pi->id}")->assertOk()
            ->assertSee('Charges to bill')
            ->assertSee('name="line_ids[]" value="' . $loading->id . '"', false)
            ->assertDontSee('name="line_ids[]" value="' . $pi->lines()->value('cost_sheet_line_id') . '"', false);

        $this->actingAs($this->finance())->post("/invoices/{$pi->id}/lines", ['line_ids' => [$loading->id]])->assertSessionHas('success');

        $line = $pi->lines()->where('cost_sheet_line_id', $loading->id)->firstOrFail();
        $this->assertEquals(2500, (float) $line->basic_amount);
        $this->assertEquals(225, (float) $line->cgst_amount);
        $this->assertEqualsWithDelta($before + 2950, (float) $pi->fresh()->grand_total, 0.01);
        $this->assertSame(0, JobSellChange::count()); // the job's sell does not change
    }

    public function test_ticking_refuses_charges_already_on_the_proforma_or_from_another_job(): void
    {
        $pi = $this->draft('proforma');
        $other = CostSheetLine::whereHas('costSheet', fn ($q) => $q->where('job_id', '!=', $this->job->id))->first();

        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/lines", ['line_ids' => [$pi->lines()->value('cost_sheet_line_id')]])->assertSessionHas('error');
        if ($other) {
            $this->actingAs($this->admin)->post("/invoices/{$pi->id}/lines", ['line_ids' => [$other->id]])->assertSessionHas('error');
        }

        $this->assertSame(1, $pi->lines()->count());
    }

    public function test_ticking_on_an_issued_proforma_is_admins_and_keeps_history(): void
    {
        $pi = $this->draft('proforma');
        app(InvoiceBuilder::class)->issue($pi, $this->admin->id);
        $loading = $this->loadingLine();

        $this->actingAs($this->finance())->get("/invoices/{$pi->id}")->assertOk()->assertDontSee('Charges to bill');
        $this->actingAs($this->finance())->post("/invoices/{$pi->id}/lines", ['line_ids' => [$loading->id], 'reason' => 'x'])->assertForbidden();

        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/lines", ['line_ids' => [$loading->id]])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/lines", ['line_ids' => [$loading->id], 'reason' => 'Loading was done too'])->assertSessionHas('success');

        $this->assertSame(2, $pi->lines()->count());
        $this->assertSame('Loading was done too', $pi->revisions()->value('reason'));
    }

    public function test_charges_already_on_a_tax_invoice_show_where(): void
    {
        $loading = $this->loadingLine();
        $tax = app(InvoiceBuilder::class)->draftFromJob($this->job->fresh(), $this->admin->id, [
            'type' => 'tax', 'invoice_category_id' => InvoiceCategory::where('code', 'SERVICE')->value('id'), 'override_gate' => true, 'line_ids' => [$loading->id],
        ]);
        app(InvoiceBuilder::class)->issue($tax, $this->admin->id);
        $pi = $this->draft('proforma');

        $this->actingAs($this->admin)->get("/invoices/{$pi->id}")->assertOk()
            ->assertSee('Billed on ' . $tax->fresh()->invoice_no);
    }

    private function removeLine(Invoice $invoice, int $lineId, ?User $as = null, array $data = [])
    {
        return $this->actingAs($as ?? $this->admin)->delete("/invoices/{$invoice->id}/lines/{$lineId}", $data);
    }

    public function test_a_ticked_charge_is_removed_from_the_proforma_but_stays_on_the_job(): void
    {
        $pi = $this->draft('proforma');
        $loading = $this->loadingLine();
        $this->actingAs($this->finance())->post("/invoices/{$pi->id}/lines", ['line_ids' => [$loading->id]])->assertSessionHas('success');
        $before = (float) $pi->fresh()->grand_total;
        $piLine = $pi->lines()->where('cost_sheet_line_id', $loading->id)->firstOrFail();

        $this->removeLine($pi, $piLine->id, $this->finance())->assertSessionHas('success', fn ($m) => str_contains($m, 'removed'));

        $this->assertNull($piLine->fresh());
        $this->assertEqualsWithDelta($before - 2950, (float) $pi->fresh()->grand_total, 0.01);
        $this->assertNotNull($loading->fresh()); // still on the job, can be ticked again
    }

    public function test_a_new_charge_removed_from_the_proforma_leaves_the_cost_sheet_too(): void
    {
        $pi = $this->draft('proforma');
        $this->addCharge($pi)->assertSessionHas('success');
        $sheetLine = CostSheetLine::where('description', 'Extra handling')->firstOrFail();
        $piLine = $pi->lines()->where('cost_sheet_line_id', $sheetLine->id)->firstOrFail();

        // Not Admin: it changes the job's sell.
        $this->removeLine($pi, $piLine->id, $this->finance())->assertSessionHas('error');
        $this->assertNotNull($piLine->fresh());

        $this->removeLine($pi, $piLine->id)->assertSessionHas('success', fn ($m) => str_contains($m, 'removed'));

        $this->assertNull($piLine->fresh());
        $this->assertNull($sheetLine->fresh());
        $this->assertSame(0, JobSellChange::where('cost_sheet_line_id', $sheetLine->id)->count());
    }

    public function test_a_new_charge_on_another_invoice_stays_on_the_cost_sheet(): void
    {
        $pi = $this->draft('proforma');
        $this->addCharge($pi)->assertSessionHas('success');
        $sheetLine = CostSheetLine::where('description', 'Extra handling')->firstOrFail();
        $other = $this->draft('proforma');
        $this->actingAs($this->admin)->post("/invoices/{$other->id}/lines", ['line_ids' => [$sheetLine->id]])->assertSessionHas('success');

        $this->removeLine($pi, $pi->lines()->where('cost_sheet_line_id', $sheetLine->id)->value('id'))->assertSessionHas('success', fn ($m) => str_contains($m, 'removed'));

        $this->assertNotNull($sheetLine->fresh());
    }

    public function test_the_last_charge_cannot_be_removed(): void
    {
        $pi = $this->draft('proforma');

        $this->removeLine($pi, $pi->lines()->value('id'))->assertSessionHas('error');

        $this->assertSame(1, $pi->lines()->count());
    }

    public function test_removing_from_an_issued_proforma_is_admins_with_a_reason(): void
    {
        $pi = $this->draft('proforma');
        $loading = $this->loadingLine();
        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/lines", ['line_ids' => [$loading->id]]);
        app(InvoiceBuilder::class)->issue($pi->fresh(), $this->admin->id);
        $lineId = $pi->lines()->where('cost_sheet_line_id', $loading->id)->value('id');

        $this->removeLine($pi, $lineId, $this->finance(), ['reason' => 'x'])->assertForbidden();
        $this->removeLine($pi, $lineId)->assertSessionHasErrors('reason');
        $this->removeLine($pi, $lineId, null, ['reason' => 'Loading not done'])->assertSessionHas('success', fn ($m) => str_contains($m, 'removed'));

        $this->assertSame(1, $pi->lines()->count());
        $this->assertSame('Loading not done', $pi->revisions()->value('reason'));
    }

    public function test_only_this_proformas_lines_can_be_removed(): void
    {
        $pi = $this->draft('proforma');
        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/lines", ['line_ids' => [$this->loadingLine()->id]]);
        $tax = $this->draft('tax');

        $this->removeLine($pi, $tax->lines()->value('id'))->assertNotFound();
        $this->removeLine($tax, $tax->lines()->value('id'))->assertSessionHas('error');
        $this->assertSame(2, $pi->lines()->count());
    }

    public function test_the_proforma_page_offers_remove_on_its_lines(): void
    {
        $pi = $this->draft('proforma');
        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/lines", ['line_ids' => [$this->loadingLine()->id]]);
        $tax = $this->draft('tax');

        $this->actingAs($this->admin)->get("/invoices/{$pi->id}")->assertOk()
            ->assertSee(route('invoices.remove-line', [$pi, $pi->lines()->value('id')]));
        $this->actingAs($this->admin)->get("/invoices/{$tax->id}")->assertOk()
            ->assertDontSee(route('invoices.remove-line', [$tax, $tax->lines()->value('id')]));
    }

    private function issuedProforma(): Invoice
    {
        $pi = $this->draft('proforma');
        $pi->update(['ref_no' => 'PO-77', 'invoice_date' => today()->subDays(20)]);
        app(InvoiceBuilder::class)->issue($pi->fresh(), $this->admin->id);

        return $pi->fresh();
    }

    public function test_an_issued_proforma_makes_a_new_tax_invoice_draft(): void
    {
        $pi = $this->issuedProforma();

        $response = $this->actingAs($this->finance())->post("/invoices/{$pi->id}/make-tax")->assertSessionHas('success');

        $tax = Invoice::where('type', 'tax')->where('job_id', $this->job->id)->latest('id')->firstOrFail();
        $response->assertRedirect(route('invoices.show', $tax));
        $this->assertSame('draft', $tax->status);
        $this->assertSame($pi->lines()->pluck('cost_sheet_line_id')->all(), $tax->lines()->pluck('cost_sheet_line_id')->all());
        $this->assertSame($pi->customer_id, $tax->customer_id);
        $this->assertSame($pi->invoice_category_id, $tax->invoice_category_id);
        $this->assertSame('PO-77', $tax->ref_no);
        $this->assertSame(today()->toDateString(), $tax->invoice_date->toDateString());
        $this->assertStringContainsString($pi->invoice_no, (string) $tax->remarks);
        $this->assertEqualsWithDelta((float) $pi->grand_total, (float) $tax->grand_total, 0.01);

        // The proforma stays as it was: the record of what the customer was asked for.
        $this->assertSame('proforma', $pi->fresh()->type);
        $this->assertSame('issued', $pi->fresh()->status);
    }

    public function test_the_same_proforma_does_not_make_two_tax_invoices(): void
    {
        $pi = $this->issuedProforma();
        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/make-tax")->assertSessionHas('success');
        $count = Invoice::where('type', 'tax')->count();

        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/make-tax")->assertSessionHas('error', fn ($m) => str_contains($m, 'Already on a tax invoice'));

        $this->assertSame($count, Invoice::where('type', 'tax')->count());
    }

    public function test_make_tax_refused_when_the_charges_changed(): void
    {
        $pi = $this->issuedProforma();
        $this->job->costSheet->lines()->update(['sale_rate' => 35000, 'sale_amount' => 35000, 'sale_amount_inr' => 35000]);

        $this->actingAs($this->admin)->post("/invoices/{$pi->id}/make-tax")->assertSessionHas('error', fn ($m) => str_contains($m, 'changed'));

        $this->assertSame(0, Invoice::where('type', 'tax')->where('job_id', $this->job->id)->count());
    }

    public function test_make_tax_is_for_issued_proformas_and_shown_there(): void
    {
        $draft = $this->draft('proforma');
        $this->actingAs($this->admin)->post("/invoices/{$draft->id}/make-tax")->assertSessionHas('error');
        $this->actingAs($this->admin)->get("/invoices/{$draft->id}")->assertOk()->assertDontSee(route('invoices.make-tax', $draft));

        $pi = $this->issuedProforma();
        $this->actingAs($this->admin)->get("/invoices/{$pi->id}")->assertOk()
            ->assertSee('action="' . route('invoices.make-tax', $pi) . '"', false)
            ->assertDontSee(route('invoices.to-tax', $pi));
    }

    public function test_no_charges_added_to_a_tax_invoice(): void
    {
        $invoice = $this->draft('tax');

        $this->addCharge($invoice)->assertSessionHas('error');

        $this->assertSame(1, $invoice->lines()->count());
        $this->assertSame(0, CostSheetLine::where('description', 'Extra handling')->count());
    }
}
