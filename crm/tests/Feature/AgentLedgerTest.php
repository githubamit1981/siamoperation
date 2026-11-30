<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentLedgerEntry;
use App\Models\CostSheet;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\User;
use App\Services\Accounts\AgentLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The overseas agent ledger: entries, balances by currency and in rupees, reversals, profit share and the statement. */
class AgentLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($this->admin);
        $this->agent = Agent::create(['code' => 'AGT-T1', 'name' => 'Dhaka Freight Agent', 'is_active' => true, 'country_id' => \App\Models\Country::where('iso2', 'BD')->value('id')]);
        ExchangeRate::create(['from_currency_id' => $this->usd()->id, 'to_currency_id' => $this->inr()->id, 'rate' => 84, 'effective_date' => now()->subDays(3), 'source' => 'test']);
    }

    private function usd(): Currency
    {
        return Currency::where('code', 'USD')->firstOrFail();
    }

    private function inr(): Currency
    {
        return Currency::where('code', 'INR')->firstOrFail();
    }

    private function entry(string $category, float $amount, ?Currency $currency = null, array $extra = []): AgentLedgerEntry
    {
        return app(AgentLedger::class)->record($this->agent, $extra + ['entry_date' => now()->toDateString(), 'category' => $category, 'currency_id' => ($currency ?? $this->usd())->id, 'amount' => $amount], $this->admin);
    }

    public function test_a_category_fixes_its_direction_and_the_rupee_value_uses_the_rate_on_file(): void
    {
        $freight = $this->entry('freight_billed', 1000);
        $charges = $this->entry('agent_charges', 200);

        $this->assertSame('debit', $freight->direction);
        $this->assertSame('credit', $charges->direction);
        $this->assertEqualsWithDelta(84.0, (float) $freight->exchange_rate, 0.001);
        $this->assertEqualsWithDelta(84000.0, (float) $freight->amount_inr, 0.01);
        $this->assertEqualsWithDelta(16800.0, (float) $charges->amount_inr, 0.01);
    }

    public function test_the_balance_is_debits_less_credits_by_currency_and_in_rupees(): void
    {
        $this->entry('freight_billed', 1000);                       // Dr USD 1,000  = 84,000
        $this->entry('payment_received', 400);                      // Cr USD 400    = 33,600
        $this->entry('agent_charges', 100);                         // Cr USD 100    =  8,400
        $this->entry('charges_billed', 5000, $this->inr());         // Dr INR 5,000

        $balance = app(AgentLedger::class)->balance($this->agent)['by_currency']->keyBy('code');
        $this->assertEqualsWithDelta(500.0, $balance['USD']['balance'], 0.01, '1,000 - 400 - 100');
        $this->assertEqualsWithDelta(5000.0, $balance['INR']['balance'], 0.01);
        $this->assertEqualsWithDelta(84000 - 33600 - 8400 + 5000, app(AgentLedger::class)->balance($this->agent)['inr'], 0.01);
    }

    public function test_an_entry_of_the_other_type_needs_a_direction_and_bad_amounts_and_missing_rates_are_refused(): void
    {
        $this->post("/agent-ledger/{$this->agent->id}/entries", ['category' => 'other', 'entry_date' => now()->toDateString(), 'currency_id' => $this->inr()->id, 'amount' => 10])->assertSessionHas('error');
        $this->post("/agent-ledger/{$this->agent->id}/entries", ['category' => 'other', 'direction' => 'credit', 'entry_date' => now()->toDateString(), 'currency_id' => $this->inr()->id, 'amount' => 10])->assertSessionHas('success');
        $this->post("/agent-ledger/{$this->agent->id}/entries", ['category' => 'freight_billed', 'entry_date' => now()->toDateString(), 'currency_id' => $this->inr()->id, 'amount' => 0])->assertSessionHasErrors('amount');

        $eur = Currency::where('code', 'EUR')->firstOrFail();
        $this->post("/agent-ledger/{$this->agent->id}/entries", ['category' => 'freight_billed', 'entry_date' => now()->toDateString(), 'currency_id' => $eur->id, 'amount' => 50])->assertSessionHas('error');
        $this->post("/agent-ledger/{$this->agent->id}/entries", ['category' => 'freight_billed', 'entry_date' => now()->toDateString(), 'currency_id' => $eur->id, 'amount' => 50, 'exchange_rate' => 91])->assertSessionHas('success');

        $this->assertSame(2, AgentLedgerEntry::count(), 'only the two valid entries were recorded');
    }

    public function test_a_mistake_is_reversed_with_an_opposite_entry_never_deleted_and_only_once(): void
    {
        $entry = $this->entry('freight_billed', 1000);

        $this->post("/agent-ledger/{$this->agent->id}/entries/{$entry->id}/reverse")->assertSessionHas('success');
        $this->post("/agent-ledger/{$this->agent->id}/entries/{$entry->id}/reverse")->assertSessionHas('error');

        $reversal = AgentLedgerEntry::where('reversal_of_id', $entry->id)->firstOrFail();
        $this->assertSame('credit', $reversal->direction);
        $this->assertEqualsWithDelta((float) $entry->amount_inr, (float) $reversal->amount_inr, 0.01);
        $this->assertEqualsWithDelta(0.0, app(AgentLedger::class)->balance($this->agent)['inr'], 0.01, 'the two cancel');
        $this->post("/agent-ledger/{$this->agent->id}/entries/{$reversal->id}/reverse")->assertSessionHas('error');
        $this->assertSame(2, AgentLedgerEntry::count(), 'nothing was deleted');
    }

    public function test_profit_share_credits_the_agent_a_percentage_of_the_jobs_margin(): void
    {
        $sheet = CostSheet::firstOrFail();
        $sheet->update(['revenue_total_inr' => 200000, 'cost_total_inr' => 150000, 'grand_total_inr' => 50000]);

        $this->post("/agent-ledger/{$this->agent->id}/profit-share", ['job_id' => $sheet->job_id, 'percent' => 30])->assertSessionHas('success');

        $entry = AgentLedgerEntry::firstOrFail();
        $this->assertSame('profit_share', $entry->category);
        $this->assertSame('credit', $entry->direction);
        $this->assertEqualsWithDelta(15000.0, (float) $entry->amount_inr, 0.01, '30% of 50,000');
        $this->assertSame($sheet->job_id, $entry->job_id);
        $this->assertStringContainsString('30%', $entry->narration);
    }

    public function test_profit_share_is_refused_without_a_profitable_cost_sheet_or_a_sensible_percentage(): void
    {
        $sheet = CostSheet::firstOrFail();
        $sheet->update(['grand_total_inr' => -500]);

        $this->post("/agent-ledger/{$this->agent->id}/profit-share", ['job_id' => $sheet->job_id, 'percent' => 30])->assertSessionHas('error');
        $this->post("/agent-ledger/{$this->agent->id}/profit-share", ['job_id' => $sheet->job_id, 'percent' => 150])->assertSessionHasErrors('percent');
        $this->assertSame(0, AgentLedgerEntry::count());
    }

    public function test_the_statement_shows_a_running_balance_the_agent_list_totals_and_a_csv(): void
    {
        $this->entry('freight_billed', 1000, null, ['entry_date' => now()->subDays(2)->toDateString(), 'reference' => 'INV-77']);
        $this->entry('payment_received', 250, null, ['entry_date' => now()->subDay()->toDateString(), 'narration' => 'Part payment']);

        $page = $this->get("/agent-ledger/{$this->agent->id}")->assertOk()->assertSee('Dhaka Freight Agent')->assertSee('INV-77')->assertSee('Part payment')->assertSee('Freight billed to the agent');
        $running = $page->viewData('entries')->pluck('running_inr')->all();
        $this->assertEqualsWithDelta(84000.0, $running[0], 0.01);
        $this->assertEqualsWithDelta(84000 - 21000, $running[1], 0.01);

        $this->get('/agent-ledger')->assertOk()->assertSee('Dhaka Freight Agent')->assertSee('Agents owe us');

        $csv = $this->get("/agent-ledger/{$this->agent->id}?csv=1")->assertOk()->streamedContent();
        $this->assertStringContainsString('INV-77', $csv);
        $this->assertStringContainsString('Part payment', $csv);
    }

    public function test_narrations_are_stripped_of_markup_and_finance_rights_are_needed(): void
    {
        $this->post("/agent-ledger/{$this->agent->id}/entries", ['category' => 'freight_billed', 'entry_date' => now()->toDateString(), 'currency_id' => $this->inr()->id, 'amount' => 5, 'narration' => '<script>x</script>Fee'])->assertSessionHas('success');
        $this->assertSame('xFee', AgentLedgerEntry::firstOrFail()->narration);

        $ops = User::where('email', 'road.admin@example.com')->firstOrFail();
        $ops->forceFill(['must_change_password' => false])->save();
        $finance = User::where('email', 'finance@example.com')->firstOrFail();
        $finance->forceFill(['must_change_password' => false])->save();

        // Agent balances are finance data: Operation, which can see vendor bills, cannot see them.
        $this->assertTrue($ops->hasPermission('vendor_bills.view'));
        $this->actingAs($ops)->get('/agent-ledger')->assertForbidden();
        $this->actingAs($ops)->post("/agent-ledger/{$this->agent->id}/entries", ['category' => 'freight_billed', 'entry_date' => now()->toDateString(), 'currency_id' => $this->inr()->id, 'amount' => 1])->assertForbidden();
        $this->actingAs($finance)->get('/agent-ledger')->assertOk();
        $this->actingAs($finance)->post("/agent-ledger/{$this->agent->id}/entries", ['category' => 'freight_billed', 'entry_date' => now()->toDateString(), 'currency_id' => $this->inr()->id, 'amount' => 1])->assertSessionHas('success');
    }
}
