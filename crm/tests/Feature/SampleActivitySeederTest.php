<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\NumberSequence;
use App\Models\Quotation;
use Database\Seeders\SampleActivitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Illustrative sample data must load through the real services and come out again without a trace. */
class SampleActivitySeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        File::ensureDirectoryExists(dirname(SampleActivitySeeder::manifestPath()));
        File::delete(SampleActivitySeeder::manifestPath());
    }

    protected function tearDown(): void
    {
        File::delete(SampleActivitySeeder::manifestPath());
        parent::tearDown();
    }

    private function snapshot(): array
    {
        return [
            'quotations' => Quotation::count(), 'agents' => Agent::count(), 'rates' => ExchangeRate::count(),
            'sequences' => NumberSequence::orderBy('id')->pluck('next_number', 'id')->all(),
            'jobs' => Job::orderBy('id')->get(['id', 'status', 'quotation_id'])->toArray(),
        ];
    }

    public function test_a_load_adds_records_and_a_purge_puts_everything_back_including_the_numbering(): void
    {
        $before = $this->snapshot();

        $this->seed(SampleActivitySeeder::class);

        $this->assertFileExists(SampleActivitySeeder::manifestPath());
        $this->assertGreaterThan($before['quotations'], Quotation::count());
        $this->assertNotSame($before['sequences'], NumberSequence::orderBy('id')->pluck('next_number', 'id')->all());

        $this->assertGreaterThan(0, SampleActivitySeeder::purge());

        $this->assertFileDoesNotExist(SampleActivitySeeder::manifestPath());
        $this->assertSame($before, $this->snapshot());
    }

    public function test_loading_twice_is_refused_until_the_first_load_is_purged(): void
    {
        $this->seed(SampleActivitySeeder::class);
        $count = Quotation::count();

        $this->seed(SampleActivitySeeder::class);

        $this->assertSame($count, Quotation::count());
    }

    /** Row counts of every table the sea, air and rail data touches, so a purge can be shown to leave nothing behind. */
    private function modeTables(): array
    {
        $tables = ['jobs', 'job_vehicles', 'job_milestones', 'master_shipments', 'cargo_insurances', 'export_realisations', 'export_realisation_receipts', 'licences', 'freight_rates', 'port_free_time_rules',
            'duty_rates', 'agent_ledger_entries', 'agents', 'vendors', 'booking_requests', 'expense_entries', 'quotations', 'quotation_lines', 'job_status_history'];

        return collect($tables)->mapWithKeys(fn ($t) => [$t => \Illuminate\Support\Facades\DB::table($t)->count()])->all();
    }

    public function test_the_sea_air_and_rail_sample_covers_every_new_area_and_a_purge_leaves_nothing_behind(): void
    {
        $before = $this->modeTables();
        $entity = \App\Models\BillingEntity::where('short_code', 'SLPL')->first();
        $lutBefore = $entity->only(['lut_no', 'lut_valid_from', 'lut_valid_to']);

        $this->seed(SampleActivitySeeder::class);

        foreach (['sea', 'air', 'rail'] as $mode) {
            foreach (['import', 'export'] as $type) {
                $this->assertGreaterThan(0, Job::where('operation_type', $mode)->where('shipment_type', $type)->where('remarks', 'like', 'SAMPLE%')->count(), "a sample {$mode} {$type}");
            }
        }

        $this->assertSame(2, \App\Models\MasterShipment::count() - $before['master_shipments'], 'a sea master and an air master');
        $this->assertGreaterThan(0, \App\Models\Job::whereNotNull('parent_job_id')->count(), 'a leg');
        $this->assertGreaterThan(0, \App\Models\Job::where('bl_status', 'released')->count());
        $this->assertGreaterThan(0, \App\Models\Job::where('is_dangerous', true)->count());
        $this->assertGreaterThan(0, \App\Models\JobVehicle::whereNotNull('equipment_out_on')->count(), 'container detention');
        $this->assertGreaterThan(0, \App\Models\ExportRealisation::count());
        $this->assertGreaterThan(0, \App\Models\ExportRealisationReceipt::count());
        $this->assertGreaterThan(0, \App\Models\CargoInsurance::count());
        $this->assertGreaterThan(0, \App\Models\Licence::count());
        $this->assertGreaterThan(0, \App\Models\FreightRate::count());
        $this->assertGreaterThan(0, \App\Models\PortFreeTimeRule::count());
        $this->assertGreaterThan(0, \App\Models\AgentLedgerEntry::count());
        $this->assertGreaterThan(0, \App\Models\BookingRequest::count());
        if (Invoice::count() > 0) {
            $this->assertNotNull(Invoice::whereNotNull('irn')->first(), 'an invoice carries its e-invoice reference');
        }
        $this->assertSame('AD190926SAMPLE01', $entity->fresh()->lut_no);
        $this->assertGreaterThan($before['quotation_lines'], \Illuminate\Support\Facades\DB::table('quotation_lines')->count());

        $this->assertGreaterThan(0, SampleActivitySeeder::purge());

        $this->assertSame($before, $this->modeTables(), 'every table is back to what it was');
        $this->assertSame($lutBefore, $entity->fresh()->only(['lut_no', 'lut_valid_from', 'lut_valid_to']), 'the LUT fields are put back');
    }
}
