<?php

namespace App\Services\Quotations;

use App\Models\ChargeHead;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\FreightRate;
use App\Models\Quotation;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Finds the freight rate cards that fit a quotation and turns a chosen one into quotation lines. A customer quotation takes
 * the sell side of the card, a rate enquiry to a vendor the buy side. The freight and the surcharges go on separate lines so
 * the customer sees what is what, and a minimum charge is honoured.
 */
class FreightRates
{
    /**
     * Valid cards for the quotation's mode and lane, cheapest for the customer first.
     *
     * @return Collection<int, FreightRate>
     */
    public function candidates(Quotation $quotation): Collection
    {
        if (! in_array($quotation->operation_type, array_keys(FreightRate::MODES), true)) {
            return collect();
        }

        $lane = $quotation->tradeLane;
        $on = ($quotation->quotation_date ?? now())->toDateString();

        return FreightRate::query()->validOn($on)->where('operation_type', $quotation->operation_type)->with(['vendor', 'currency', 'originPort', 'destinationPort'])
            ->when($lane, fn ($q) => $q
                ->where(fn ($w) => $w->whereNull('trade_lane_id')->orWhere('trade_lane_id', $lane->id))
                ->where(fn ($w) => $w->whereNull('origin_port_id')->orWhere('origin_port_id', $lane->origin_port_id))
                ->where(fn ($w) => $w->whereNull('destination_port_id')->orWhere('destination_port_id', $lane->destination_port_id)))
            ->get()
            ->sortBy(fn (FreightRate $r) => $r->sellPerUnit())
            ->values();
    }

    /** How many rupees one unit of the card's currency is worth on a date (1 for rupees). Refuses when no rate is on record. */
    public function rupeesPer(Currency $currency, ?string $on = null): float
    {
        if ($currency->code === 'INR') {
            return 1.0;
        }

        $inr = Currency::where('code', 'INR')->value('id');
        $rate = ExchangeRate::query()->where('from_currency_id', $currency->id)->where('to_currency_id', $inr)
            ->whereDate('effective_date', '<=', $on ?? now()->toDateString())->orderByDesc('effective_date')->orderByDesc('id')->value('rate');

        if (! $rate) {
            throw new RuntimeException("There is no {$currency->code} to INR exchange rate on record. Add one under Master data > Exchange rates first.");
        }

        return (float) $rate;
    }

    /**
     * Adds the freight (and surcharge) lines for a rate card to a quotation.
     *
     * @return array{lines: int, total: float, margin_inr: float}
     */
    public function addTo(Quotation $quotation, FreightRate $card, float $quantity): array
    {
        if ($quantity <= 0) {
            throw new RuntimeException('Enter how many units the rate applies to.');
        }

        $buying = $quotation->direction === 'purchase';
        $rate = (float) ($buying ? $card->buy_rate : $card->sell_rate);
        $surcharge = (float) ($buying ? $card->surcharge_buy : $card->surcharge_sell);

        // The card's amounts are converted into the quotation's own currency, so its totals stay in one currency.
        $toInr = $this->rupeesPer($card->currency, $quotation->quotation_date?->toDateString());
        $quoteRate = (float) ($quotation->exchange_rate ?: 1);
        $convert = fn (float $amount) => round($amount * $toInr / $quoteRate, 4);

        $freight = $rate * $quantity;
        $note = $quotation->currency && $quotation->currency->id !== $card->currency_id
            ? " (rate card {$card->currency->code} " . number_format($rate, 2) . ')' : '';

        if (! $buying && (float) $card->min_charge > 0 && $freight < (float) $card->min_charge) {
            $freight = (float) $card->min_charge;
        }

        $head = ChargeHead::where('code', match ($card->operation_type) {
            'sea' => 'OFRT', 'air' => 'AFRT', default => 'TRANS'
        })->value('id');
        $order = (int) $quotation->lines()->max('sort_order') + 1;
        $count = 0;

        $lines = [[$head, ucfirst($card->operation_type) . ' freight, ' . $card->vendor?->name . ', ' . rtrim(rtrim(number_format($quantity, 3), '0'), '.') . ' x ' . strtolower($card->basis_label) . $note, $rate, $convert($freight)]];

        if ($surcharge > 0) {
            $lines[] = [null, 'Surcharges' . ($card->surcharge_note ? " ({$card->surcharge_note})" : '') . ', ' . rtrim(rtrim(number_format($quantity, 3), '0'), '.') . ' x ' . number_format($surcharge, 2), $surcharge, $convert($surcharge * $quantity)];
        }

        foreach ($lines as [$chargeHead, $description, $unitRate, $amount]) {
            $quotation->lines()->create([
                'charge_head_id' => $chargeHead, 'description' => $description, 'basis' => 'lumpsum', 'quantity' => 1, 'rate' => $amount, 'currency_id' => $quotation->currency_id,
                'exchange_rate' => $quoteRate, 'amount' => $amount, 'amount_inr' => round($amount * $quoteRate, 4), 'sort_order' => $order++,
            ]);
            $count++;
        }

        app(QuotationService::class)->recalculate($quotation->fresh());

        return [
            'lines' => $count,
            'total' => round(array_sum(array_column($lines, 3)), 4),
            'margin_inr' => round($card->marginPerUnit() * $quantity * $toInr, 2),
        ];
    }
}
