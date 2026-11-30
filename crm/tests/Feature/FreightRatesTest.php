<?php

namespace Tests\Feature;

use App\Models\ChargeHead;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\FreightRate;
use App\Models\Port;
use App\Models\Quotation;
use App\Models\TradeLane;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Quotations\FreightRates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Freight rate cards for sea, air and rail: which ones fit a quotation, and how they become quotation lines. */
class FreightRatesTest extends TestCase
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

    private function usd(): Currency
    {
        return Currency::where('code', 'USD')->firstOrFail();
    }

    private function inr(): Currency
    {
        return Currency::where('code', 'INR')->firstOrFail();
    }

    private function rate(): void
    {
        ExchangeRate::create(['from_currency_id' => $this->usd()->id, 'to_currency_id' => $this->inr()->id, 'rate' => 84, 'effective_date' => now()->subDays(5), 'source' => 'test']);
    }

    private function carrier(string $name = 'Maersk Line'): Vendor
    {
        return Vendor::create(['code' => 'C' . (++self::$seq), 'name' => $name, 'is_active' => true]);
    }

    private function card(array $extra = []): FreightRate
    {
        return FreightRate::create($extra + [
            'operation_type' => 'sea', 'vendor_id' => $this->carrier()->id, 'basis' => 'per_40ft', 'currency_id' => $this->usd()->id, 'buy_rate' => 1000, 'sell_rate' => 1200,
            'surcharge_buy' => 100, 'surcharge_sell' => 150, 'surcharge_note' => 'BAF, THC', 'valid_from' => now()->subMonth(), 'valid_to' => now()->addMonth(), 'is_active' => true,
        ]);
    }

    private function quotation(array $extra = []): Quotation
    {
        return Quotation::create($extra + [
            'quotation_no' => 'Q/FR/' . (++self::$seq), 'quotation_date' => now(), 'direction' => 'sale', 'customer_id' => Customer::firstOrFail()->id, 'operation_type' => 'sea',
            'shipment_type' => 'export', 'status' => 'draft', 'currency_id' => $this->inr()->id, 'exchange_rate' => 1, 'created_by' => $this->admin->id,
        ]);
    }

    // ------------------------------------------------------------------------------------------------ which cards fit

    public function test_only_valid_active_cards_for_the_mode_are_offered_cheapest_for_the_customer_first(): void
    {
        $dear = $this->card(['sell_rate' => 1500]);
        $cheap = $this->card(['sell_rate' => 1100]);
        $this->card(['is_active' => false]);
        $this->card(['valid_to' => now()->subDay()]);
        $this->card(['valid_from' => now()->addDays(3)]);
        $this->card(['operation_type' => 'air']);

        $ids = app(FreightRates::class)->candidates($this->quotation())->pluck('id')->all();

        $this->assertSame([$cheap->id, $dear->id], $ids);
        $this->assertCount(0, app(FreightRates::class)->candidates($this->quotation(['operation_type' => 'road'])), 'road has its own rate cards');
    }

    public function test_a_card_tied_to_a_lane_or_ports_is_offered_only_for_that_lane(): void
    {
        $lane = TradeLane::where('operation_type', 'sea')->whereNotNull('origin_port_id')->firstOrFail();
        $otherLane = TradeLane::where('operation_type', 'sea')->where('id', '!=', $lane->id)->firstOrFail();
        $any = $this->card();
        $forLane = $this->card(['trade_lane_id' => $lane->id]);
        $forOther = $this->card(['trade_lane_id' => $otherLane->id]);
        $wrongPort = $this->card(['origin_port_id' => Port::where('id', '!=', $lane->origin_port_id)->firstOrFail()->id]);

        $offered = app(FreightRates::class)->candidates($this->quotation(['trade_lane_id' => $lane->id]))->pluck('id')->all();

        $this->assertContains($any->id, $offered);
        $this->assertContains($forLane->id, $offered);
        $this->assertNotContains($forOther->id, $offered);
        $this->assertNotContains($wrongPort->id, $offered);
    }

    // ------------------------------------------------------------------------------------------------ lines

    public function test_a_card_becomes_a_freight_line_and_a_surcharge_line_converted_to_the_quotation_currency(): void
    {
        $this->rate();
        $card = $this->card();
        $quotation = $this->quotation();

        $result = app(FreightRates::class)->addTo($quotation, $card, 2);

        $lines = $quotation->fresh()->lines()->orderBy('sort_order')->get();
        $this->assertCount(2, $lines);
        $this->assertEqualsWithDelta(201600.0, (float) $lines[0]->amount, 0.01, '2 x USD 1,200 x 84');
        $this->assertSame(ChargeHead::where('code', 'OFRT')->value('id'), $lines[0]->charge_head_id);
        $this->assertStringContainsString('Maersk Line', $lines[0]->description);
        $this->assertStringContainsString('per 40 ft container', $lines[0]->description);
        $this->assertEqualsWithDelta(25200.0, (float) $lines[1]->amount, 0.01, '2 x USD 150 x 84');
        $this->assertStringContainsString('BAF, THC', $lines[1]->description);
        $this->assertEqualsWithDelta(226800.0, (float) $quotation->fresh()->grand_total, 0.01, 'totals follow the lines');
        $this->assertEqualsWithDelta(42000.0, $result['margin_inr'], 0.01, '(1,350 - 1,100) x 2 x 84');
    }

    public function test_a_minimum_charge_is_honoured_and_a_rupee_card_needs_no_exchange_rate(): void
    {
        $card = $this->card(['currency_id' => $this->inr()->id, 'basis' => 'per_kg', 'buy_rate' => 40, 'sell_rate' => 50, 'surcharge_buy' => 0, 'surcharge_sell' => 0, 'min_charge' => 2000]);
        $quotation = $this->quotation();

        app(FreightRates::class)->addTo($quotation, $card, 10);   // 500 < the 2,000 minimum

        $line = $quotation->fresh()->lines()->firstOrFail();
        $this->assertEqualsWithDelta(2000.0, (float) $line->amount, 0.01);
        $this->assertSame(1, $quotation->fresh()->lines()->count(), 'no surcharge line when there are no surcharges');
    }

    public function test_a_rate_enquiry_to_a_vendor_takes_the_buy_side(): void
    {
        $this->rate();
        $card = $this->card();
        $enquiry = $this->quotation(['direction' => 'purchase', 'customer_id' => null, 'vendor_id' => $card->vendor_id]);

        app(FreightRates::class)->addTo($enquiry, $card, 1);

        $this->assertEqualsWithDelta((1000 + 100) * 84, (float) $enquiry->fresh()->grand_total, 0.01);
    }

    public function test_each_mode_uses_its_own_freight_charge_head(): void
    {
        $this->rate();

        foreach (['sea' => 'OFRT', 'air' => 'AFRT', 'rail' => 'TRANS'] as $mode => $code) {
            $quotation = $this->quotation(['operation_type' => $mode]);
            app(FreightRates::class)->addTo($quotation, $this->card(['operation_type' => $mode]), 1);

            $this->assertSame(ChargeHead::where('code', $code)->value('id'), $quotation->lines()->firstOrFail()->charge_head_id, "{$mode} freight head");
        }
    }

    public function test_a_foreign_currency_card_without_an_exchange_rate_is_refused_and_adds_nothing(): void
    {
        $quotation = $this->quotation();

        $this->post("/quotations/{$quotation->id}/rate-card", ['freight_rate_id' => $this->card()->id, 'quantity' => 1])->assertSessionHas('error');

        $this->assertSame(0, $quotation->lines()->count());
    }

    // ------------------------------------------------------------------------------------------------ the screen

    public function test_the_quotation_page_offers_cards_on_a_draft_and_adding_one_shows_the_margin(): void
    {
        $this->rate();
        $card = $this->card();
        $quotation = $this->quotation();

        $this->get("/quotations/{$quotation->id}")->assertOk()->assertSee('Add from a rate card')->assertSee('Maersk Line');

        $this->post("/quotations/{$quotation->id}/rate-card", ['freight_rate_id' => $card->id, 'quantity' => 2])->assertSessionHas('success');
        $this->assertSame(2, $quotation->lines()->count());
        $this->assertStringContainsString('Margin on this freight', session('success'));
    }

    public function test_the_card_section_is_hidden_on_road_and_on_a_sent_quotation_and_the_endpoint_refuses_them(): void
    {
        $this->rate();
        $card = $this->card();
        $road = $this->quotation(['operation_type' => 'road']);
        $sent = $this->quotation(['status' => 'sent']);

        $this->get("/quotations/{$road->id}")->assertOk()->assertDontSee('Add from a rate card');
        $this->get("/quotations/{$sent->id}")->assertOk()->assertDontSee('Add from a rate card');
        $this->post("/quotations/{$sent->id}/rate-card", ['freight_rate_id' => $card->id, 'quantity' => 1])->assertSessionHas('error');
        $this->assertSame(0, $sent->lines()->count());
    }

    public function test_a_card_that_does_not_fit_cannot_be_forced_in(): void
    {
        $this->rate();
        $air = $this->card(['operation_type' => 'air']);
        $quotation = $this->quotation();   // sea

        $this->post("/quotations/{$quotation->id}/rate-card", ['freight_rate_id' => $air->id, 'quantity' => 1])->assertSessionHas('error');
        $this->assertSame(0, $quotation->lines()->count());
    }

    public function test_the_master_screen_lists_cards_with_their_margin_and_refuses_bad_dates(): void
    {
        $card = $this->card();

        $this->get('/masters/freight-rates')->assertOk()->assertSee('Freight Rate Cards')->assertSee('Maersk Line')->assertSee('Margin / unit');
        $this->assertEqualsWithDelta(250.0, $card->marginPerUnit(), 0.001);
        $this->assertSame(18.5, $card->marginPercent());

        $this->post('/masters/freight-rates', [
            'operation_type' => 'sea', 'vendor_id' => $card->vendor_id, 'basis' => 'per_40ft', 'currency_id' => $this->usd()->id, 'buy_rate' => 1, 'sell_rate' => 2,
            'valid_from' => '2026-10-10', 'valid_to' => '2026-10-01',
        ])->assertSessionHasErrors('valid_to');
    }
}
