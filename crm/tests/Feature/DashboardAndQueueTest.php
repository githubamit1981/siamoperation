<?php

namespace Tests\Feature;

use App\Models\DetentionEntry;
use App\Models\Document;
use App\Models\ExpenseEntry;
use App\Models\Invoice;
use App\Models\JobVehicle;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\ActionQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The bell and dashboard action queue, role-aware tiles, and the performance report. */
class DashboardAndQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $email): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function keys(User $user): array
    {
        ActionQueue::forget($user);

        return array_column(ActionQueue::for($user), 'key');
    }

    public function test_the_queue_counts_expired_fleet_paperwork(): void
    {
        $admin = $this->user('admin@example.com');
        Vehicle::where('is_active', true)->firstOrFail()->forceFill(['insurance_expiry' => now()->subDays(2)])->save();

        $this->assertContains('fleet-paperwork', $this->keys($admin));
    }

    public function test_the_queue_lists_overdue_invoices_but_not_credit_notes_or_paid_ones(): void
    {
        $admin = $this->user('admin@example.com');
        $job = \App\Models\Job::firstOrFail();

        $invoice = Invoice::create([
            'invoice_no' => 'T/1', 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id,
            'type' => 'credit_note', 'invoice_date' => now()->subDays(60), 'due_date' => now()->subDays(30),
            'grand_total' => 100, 'grand_total_inr' => 100, 'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1,
        ]);

        $this->assertNotContains('overdue-invoices', $this->keys($admin), 'a credit note is not something the customer is late paying');

        $invoice->update(['type' => 'tax']);
        $this->assertContains('overdue-invoices', $this->keys($admin));

        $invoice->update(['paid_amount' => 100, 'status' => 'paid']);
        $this->assertNotContains('overdue-invoices', $this->keys($admin));
    }

    public function test_the_queue_counts_expenses_waiting_for_approval_only_for_those_who_can_approve(): void
    {
        $admin = $this->user('admin@example.com');
        $operation = $this->user('road.admin@example.com');
        ExpenseEntry::where('status', 'submitted')->delete();
        $job = \App\Models\Job::firstOrFail();
        ExpenseEntry::create(['job_id' => $job->id, 'narration_text' => 'Toll', 'quantity' => 1, 'rate' => 10, 'basic_amount' => 10, 'total_amount' => 10, 'total_amount_inr' => 10, 'exchange_rate' => 1, 'status' => 'submitted']);

        $this->assertContains('expenses', $this->keys($admin));
        $this->assertNotContains('expenses', $this->keys($operation));
    }

    public function test_the_bell_shows_the_count_and_the_dashboard_lists_the_items(): void
    {
        $admin = $this->user('admin@example.com');
        Document::query()->delete();
        Vehicle::where('is_active', true)->firstOrFail()->forceFill(['insurance_expiry' => now()->subDays(2)])->save();
        ActionQueue::forget($admin);

        $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertSee('Needs attention')->assertSee('bell-badge', false)->assertSee('expired or due within 15 days');
    }

    public function test_an_empty_queue_says_so(): void
    {
        $admin = $this->user('admin@example.com');
        \Illuminate\Support\Facades\Cache::flush();

        // Clear everything that could raise an item in the seeded data.
        Vehicle::query()->update(['rc_expiry' => null, 'insurance_expiry' => null, 'fitness_expiry' => null, 'permit_expiry' => null, 'puc_expiry' => null]);
        \App\Models\Driver::query()->update(['licence_expiry' => null]);
        Document::query()->delete();
        ExpenseEntry::where('status', 'submitted')->delete();
        \App\Models\VendorBill::where('status', 'submitted')->delete();
        Invoice::query()->delete();
        \App\Models\ComplianceException::query()->delete();
        \App\Models\Job::query()->update(['status' => 'confirmed']);
        JobVehicle::query()->update(['status' => 'delivered']);

        $this->assertSame([], ActionQueue::for($admin));
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Nothing needs attention right now.');
    }

    public function test_finance_tiles_are_hidden_from_a_role_without_finance_rights(): void
    {
        $admin = $this->user('admin@example.com');
        $operation = $this->user('road.admin@example.com');

        $this->actingAs($admin)->get('/dashboard')->assertSee('Receivables outstanding')->assertSee('Payables due')->assertSee('Receivables by age');

        $this->actingAs($operation)->get('/dashboard')->assertOk()
            ->assertDontSee('Receivables outstanding')->assertDontSee('Receivables by age');

        // The money figures are Admin's alone, and the cash section Admin's and Finance's, whatever else a role may open.
        $this->actingAs($operation)->get('/dashboard')->assertDontSee('Payables due')->assertDontSee('Payables to vendors');

        $finance = $this->user('finance@example.com');
        $this->actingAs($finance)->get('/dashboard')->assertOk()
            ->assertDontSee('Receivables outstanding')->assertSee('Receivables by age');
    }

    public function test_the_monthly_chart_covers_six_months_and_counts_this_months_jobs(): void
    {
        $admin = $this->user('admin@example.com');
        $response = $this->actingAs($admin)->get('/dashboard')->assertOk();
        $monthly = collect($response->viewData('monthly'));

        $this->assertCount(6, $monthly);
        $this->assertSame(now()->format('M y'), $monthly->last()['label']);
        $this->assertSame(
            \App\Models\Job::whereBetween('job_date', [now()->startOfMonth(), now()->endOfMonth()])->count(),
            $monthly->last()['value']
        );
    }

    public function test_the_money_charts_use_cost_sheets_and_stay_hidden_from_roles_without_them(): void
    {
        $admin = $this->user('admin@example.com');
        $sheet = \App\Models\CostSheet::firstOrFail();
        $sheet->job->update(['job_date' => now()->toDateString(), 'status' => 'delivered']);
        $sheet->update(['revenue_total_inr' => 250000, 'cost_total_inr' => 200000, 'grand_total_inr' => 50000]);

        $response = $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Top customers')->assertSee('Jobs by lane');
        $money = $response->viewData('money');

        $this->assertCount(6, $money['revenue']);
        $this->assertEqualsWithDelta(\App\Models\CostSheet::whereHas('job', fn ($j) => $j->whereBetween('job_date', [now()->startOfMonth(), now()->endOfMonth()]))->sum('revenue_total_inr'), $money['revenue'][5]['value'], 0.01);
        $this->assertSame($sheet->job->customer->name, $money['customers']->first()->label);

        $operation = $this->user('road.admin@example.com');
        if (! $operation->hasPermission('cost_sheets.view')) {
            $this->actingAs($operation)->get('/dashboard')->assertOk()->assertDontSee('Top customers');
        }
    }

    public function test_the_ageing_chart_nets_credit_notes(): void
    {
        $admin = $this->user('admin@example.com');
        $job = \App\Models\Job::firstOrFail();
        $base = ['billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id, 'invoice_date' => now()->subDays(10), 'due_date' => now()->subDays(5),
            'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1];
        Invoice::query()->delete();
        Invoice::create($base + ['invoice_no' => 'T/A', 'type' => 'tax', 'grand_total' => 1000, 'grand_total_inr' => 1000]);
        Invoice::create($base + ['invoice_no' => 'T/B', 'type' => 'credit_note', 'grand_total' => 300, 'grand_total_inr' => 300]);

        $ageing = $this->actingAs($admin)->get('/dashboard')->viewData('cash')['ageing'];

        $this->assertEqualsWithDelta(700.0, array_sum($ageing), 0.01);
        $this->assertEqualsWithDelta(700.0, $ageing['0-30'], 0.01);
    }

    public function test_the_performance_report_groups_trips_by_transporter_and_by_lane(): void
    {
        $admin = $this->user('admin@example.com');
        $vehicle = JobVehicle::whereNotNull('transporter_id')->firstOrFail();
        $from = now()->subYear()->toDateString();
        $to = now()->addDay()->toDateString();

        $rows = collect($this->actingAs($admin)->get("/reports/performance?from={$from}&to={$to}")->assertOk()->viewData('rows'));
        $mine = $rows->firstWhere('name', $vehicle->transporter->name);

        $this->assertNotNull($mine);
        $this->assertGreaterThanOrEqual(1, $mine['trips']);
        $this->assertGreaterThanOrEqual($mine['vehicles'], $mine['trips']);

        $this->actingAs($admin)->get("/reports/performance?group=lane&from={$from}&to={$to}")->assertOk()->assertSee('Lane performance');

        $csv = $this->actingAs($admin)->get("/reports/performance?from={$from}&to={$to}&export=csv")->assertOk();
        $this->assertStringContainsString('Trips per vehicle', $csv->streamedContent());
    }

    public function test_the_money_charts_ignore_jobs_that_are_still_on_the_road(): void
    {
        $admin = $this->user('admin@example.com');
        $sheet = \App\Models\CostSheet::firstOrFail();
        $sheet->job->update(['job_date' => now()->toDateString(), 'status' => 'in_transit']);
        $sheet->update(['revenue_total_inr' => 250000, 'cost_total_inr' => 0, 'grand_total_inr' => 250000]);

        $money = $this->actingAs($admin)->get('/dashboard')->viewData('money');

        $this->assertEqualsWithDelta(0.0, $money['revenue'][5]['value'], 0.01, 'a job with no costs booked yet would show a 100% margin');
    }

    public function test_the_pipeline_counts_jobs_by_stage_and_respects_operation_scope(): void
    {
        $admin = $this->user('admin@example.com');
        \App\Models\Job::query()->update(['status' => 'in_transit']);

        $pipeline = collect($this->actingAs($admin)->get('/dashboard')->assertSee('Job pipeline')->viewData('pipeline'))->keyBy('key');

        $this->assertSame(\App\Models\Job::count(), $pipeline['in_transit']['count']);

        $road = $this->user('road.admin@example.com');
        $this->assertSame(\App\Models\Job::visibleTo($road)->count(), collect($this->actingAs($road)->get('/dashboard')->viewData('pipeline'))->sum('count'));
    }

    public function test_the_cash_block_lists_the_biggest_overdue_customer_and_stays_hidden_from_operation(): void
    {
        $admin = $this->user('admin@example.com');
        $job = \App\Models\Job::firstOrFail();
        Invoice::query()->delete();
        Invoice::create(['invoice_no' => 'T/LATE', 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id, 'type' => 'tax',
            'invoice_date' => now()->subDays(50), 'due_date' => now()->subDays(20), 'grand_total' => 5000, 'grand_total_inr' => 5000, 'paid_amount' => 1000, 'status' => 'part_paid', 'exchange_rate' => 1]);

        $cash = $this->actingAs($admin)->get('/dashboard')->assertSee('Who to chase')->viewData('cash');
        $row = $cash['overdue_customers']->first();

        $this->assertSame($job->customer->name, $row->name);
        $this->assertEqualsWithDelta(4000.0, (float) $row->amount, 0.01);
        $this->assertSame(20, $row->days_late);

        $operation = $this->user('road.admin@example.com');
        if (! $operation->hasPermission('invoices.view')) {
            $this->actingAs($operation)->get('/dashboard')->assertDontSee('Who to chase');
        }
    }

    public function test_the_quotation_pipeline_values_open_quotes_and_works_out_the_win_rate(): void
    {
        $admin = $this->user('admin@example.com');
        $customer = \App\Models\Customer::firstOrFail();
        $make = fn (string $status, float $total, ?string $validUntil = null) => \App\Models\Quotation::create([
            'quotation_no' => 'Q-' . $status . '-' . $total, 'quotation_date' => now()->subDays(5), 'valid_until' => $validUntil, 'direction' => 'sale', 'customer_id' => $customer->id,
            'operation_type' => 'road', 'shipment_type' => 'export', 'status' => $status, 'grand_total' => $total,
        ]);
        \App\Models\Quotation::query()->delete();
        $make('sent', 1000, now()->addDays(3)->toDateString());
        $make('approved', 2000);
        $make('converted', 500);
        $make('rejected', 700);

        $q = $this->actingAs($admin)->get('/dashboard')->assertSee('Quotation pipeline')->viewData('quotations');

        $this->assertEqualsWithDelta(3000.0, $q['open_value'], 0.01);
        $this->assertSame(1, $q['expiring']);
        $this->assertSame(67, $q['win_rate'], 'two won against one lost');
    }

    public function test_only_an_administrator_sees_the_housekeeping_notes_and_sample_data_is_flagged(): void
    {
        $admin = $this->user('admin@example.com');
        $finance = $this->user('finance@example.com');
        $path = \Database\Seeders\SampleActivitySeeder::manifestPath();
        \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path));
        \Illuminate\Support\Facades\File::put($path, '{}');

        try {
            $this->actingAs($admin)->get('/dashboard')->assertSee('Illustrative sample data is loaded');
            $this->actingAs($finance)->get('/dashboard')->assertDontSee('Illustrative sample data is loaded');
        } finally {
            \Illuminate\Support\Facades\File::delete($path);
        }
    }

    public function test_the_new_screens_load_for_every_seeded_role(): void
    {
        foreach (Role::all() as $role) {
            $user = User::where('role_id', $role->id)->first();

            if (! $user) {
                continue;
            }

            $user->forceFill(['must_change_password' => false])->save();
            $this->actingAs($user)->get('/dashboard')->assertOk();
        }
    }
}
