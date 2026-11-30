<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\FinancialYear;
use App\Models\NumberSequence;
use App\Services\Jobs\JobNumbering;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Job numbers name the mode and the direction: SLRE2627/0001, SLSI2627/0001, SLRAILE2627/0001 ... */
class JobNumberingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_each_mode_and_direction_has_its_own_series_in_the_agreed_format(): void
    {
        // A fresh entity and year, so no demo job has used these series yet.
        $entity = BillingEntity::create(['name' => 'Numbering Test', 'short_code' => 'NT', 'tax_regime' => 'IndiaGST', 'is_active' => true]);
        $fy = FinancialYear::create(['label' => '2026-2027 (test)', 'short_label' => '26-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31']);

        $expected = [
            ['road', 'import', 'SLRI2627/0001'], ['road', 'export', 'SLRE2627/0001'],
            ['sea', 'import', 'SLSI2627/0001'], ['sea', 'export', 'SLSE2627/0001'],
            ['rail', 'import', 'SLRAILI2627/0001'], ['rail', 'export', 'SLRAILE2627/0001'],
            ['air', 'import', 'SLAI2627/0001'], ['air', 'export', 'SLAE2627/0001'],
        ];

        foreach ($expected as [$mode, $direction, $number]) {
            $this->assertSame($number, JobNumbering::next($entity, $fy, $direction, $mode), "{$mode} {$direction}");
        }

        // The second road export continues its own series only.
        $this->assertSame('SLRE2627/0002', JobNumbering::next($entity, $fy, 'export', 'road'));
        $this->assertSame('SLSE2627/0002', JobNumbering::next($entity, $fy, 'export', 'sea'));
    }

    public function test_the_numbering_rules_page_lists_the_mode_and_direction_series(): void
    {
        $segments = NumberSequence::where('document_type', 'job')->pluck('segment')->unique()->sort()->values()->all();

        foreach (['AE', 'AI', 'RAILE', 'RAILI', 'RE', 'RI', 'SE', 'SI'] as $segment) {
            $this->assertContains($segment, $segments);
        }
        $this->assertEmpty(array_intersect(['EXP', 'IMP', 'DOM'], $segments), 'the old per-direction series are retired');
    }

    public function test_no_numbering_rule_puts_a_slash_before_the_year(): void
    {
        $this->assertSame(0, NumberSequence::where('format', 'like', '%/{FY%')->count());

        $quotation = NumberSequence::where('document_type', 'quotation')->with('financialYear')->firstOrFail();
        $invoice = NumberSequence::where('document_type', 'tax_invoice')->with('financialYear')->firstOrFail();
        $year = preg_replace('/\D/', '', $quotation->financialYear->short_label);

        $this->assertSame("QT{$year}/0007", $quotation->render(7));
        $this->assertSame("SLTR{$year}/007", $invoice->render(7));
    }
}
