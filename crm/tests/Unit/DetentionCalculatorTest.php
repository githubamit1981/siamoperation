<?php

namespace Tests\Unit;

use App\Models\DetentionRule;
use App\Services\Detention\DetentionCalculator;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The slab arithmetic and the day count are the two things that decide a
 * billable figure, so they are pinned here against the client's own records.
 */
class DetentionCalculatorTest extends TestCase
{
    protected DetentionCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new DetentionCalculator();
    }

    private function rule(int $freeDays, int $slab1Days, float $rate1, float $rate2): DetentionRule
    {
        return new DetentionRule([
            'free_days' => $freeDays,
            'slab1_days' => $slab1Days,
            'slab1_rate_per_day' => $rate1,
            'slab2_rate_per_day' => $rate2,
        ]);
    }

    /**
     * Rows taken straight from THE COMPANY TRANSPORT RECORD > Detention Data.
     * Both end days count, so the span is (end - start) + 1.
     */
    public static function clientRows(): array
    {
        return [
            'KT 44019 to unload 44035' => ['2020-07-25', '2020-08-10', 17],
            'KT 44018 to unload 44035' => ['2020-07-24', '2020-08-10', 18],
            'KT 44021 to unload 44038' => ['2020-07-27', '2020-08-13', 18],
            'KT 44039 to unload 44086' => ['2020-08-14', '2020-09-30', 48],
        ];
    }

    #[DataProvider('clientRows')]
    public function test_day_count_matches_the_client_records(string $start, string $end, int $expected): void
    {
        $this->assertSame(
            $expected,
            $this->calculator->inclusiveDays(Carbon::parse($start), Carbon::parse($end))
        );
    }

    public function test_same_day_entry_and_exit_counts_as_one_day(): void
    {
        $this->assertSame(
            1,
            $this->calculator->inclusiveDays(Carbon::parse('2026-01-10'), Carbon::parse('2026-01-10'))
        );
    }

    public function test_an_end_date_before_the_start_date_yields_zero_days(): void
    {
        $this->assertSame(
            0,
            $this->calculator->inclusiveDays(Carbon::parse('2026-01-10'), Carbon::parse('2026-01-08'))
        );
    }

    public function test_slabs_split_free_time_then_first_slab_then_balance(): void
    {
        // 17 days, 2 free, 5 at 3000, balance 10 at 3500.
        $result = $this->calculator->applySlabs(17, $this->rule(2, 5, 3000, 3500));

        $this->assertSame(15, $result['chargeable_days']);
        $this->assertSame(5, $result['slab1_days']);
        $this->assertSame(15000.0, $result['slab1_amount']);
        $this->assertSame(10, $result['slab2_days']);
        $this->assertSame(35000.0, $result['slab2_amount']);
        $this->assertSame(50000.0, $result['total']);
    }

    public function test_a_vehicle_clearing_within_free_time_is_not_charged(): void
    {
        $result = $this->calculator->applySlabs(2, $this->rule(2, 5, 3000, 3500));

        $this->assertSame(0, $result['chargeable_days']);
        $this->assertSame(0.0, $result['total']);
    }

    public function test_chargeable_days_never_go_negative(): void
    {
        $result = $this->calculator->applySlabs(1, $this->rule(5, 5, 3000, 3500));

        $this->assertSame(0, $result['chargeable_days']);
        $this->assertSame(0, $result['slab2_days']);
        $this->assertSame(0.0, $result['total']);
    }

    public function test_a_partial_first_slab_does_not_spill_into_the_second(): void
    {
        // 5 days total, 2 free, so only 3 chargeable - all inside slab 1.
        $result = $this->calculator->applySlabs(5, $this->rule(2, 5, 3000, 3500));

        $this->assertSame(3, $result['slab1_days']);
        $this->assertSame(0, $result['slab2_days']);
        $this->assertSame(9000.0, $result['total']);
    }

    public function test_the_day_after_free_time_is_the_first_chargeable_day(): void
    {
        $result = $this->calculator->applySlabs(3, $this->rule(2, 5, 3000, 3500));

        $this->assertSame(1, $result['slab1_days']);
        $this->assertSame(3000.0, $result['total']);
    }

    public function test_zero_total_days_produces_a_zero_charge(): void
    {
        $result = $this->calculator->applySlabs(0, $this->rule(2, 5, 3000, 3500));

        $this->assertSame(0.0, $result['total']);
    }

    public function test_a_missing_rule_charges_nothing_rather_than_guessing(): void
    {
        $result = $this->calculator->applySlabs(30, null);

        $this->assertSame(30, $result['chargeable_days']);
        $this->assertSame(0.0, $result['total']);
    }

    /** The two rate cards differ, and the gap is the margin the client tracks. */
    public function test_payable_and_billable_cards_produce_a_detention_margin(): void
    {
        $billable = $this->calculator->applySlabs(7, $this->rule(2, 5, 3000, 3500));
        $payable = $this->calculator->applySlabs(7, $this->rule(2, 5, 2000, 2000));

        $this->assertSame(15000.0, $billable['total']);
        $this->assertSame(10000.0, $payable['total']);
        $this->assertSame(5000.0, $billable['total'] - $payable['total']);
    }
}
