<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Job;
use App\Models\SavedFilter;
use App\Models\User;
use App\Support\AuditFormat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Report filters and saved filters, sortable master lists, and the readable audit trail. */
class ReportsAndListsPolishTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    // ---- job register filters ---------------------------------------------------------------

    public function test_the_job_register_filters_by_customer_lane_and_period(): void
    {
        $admin = $this->admin();
        $job = Job::whereNotNull('trade_lane_id')->firstOrFail();
        $other = Job::where('customer_id', '!=', $job->customer_id)->first();

        $ids = fn (string $query) => collect($this->actingAs($admin)->get("/reports/jobs-register?register=open&{$query}")->assertOk()->viewData('jobs')->items())->pluck('id');

        $this->assertTrue($ids("customer_id={$job->customer_id}")->contains($job->id));
        if ($other) {
            $this->assertFalse($ids("customer_id={$job->customer_id}")->contains($other->id));
        }

        $this->assertTrue($ids("trade_lane_id={$job->trade_lane_id}")->contains($job->id));
        $this->assertSame([], $ids('trade_lane_id=999999')->all());

        $day = $job->job_date->toDateString();
        $this->assertTrue($ids("from={$day}&to={$day}")->contains($job->id));
        $this->assertFalse($ids('from=' . $job->job_date->copy()->addDay()->toDateString())->contains($job->id));
    }

    // ---- saved filters on reports -------------------------------------------------------------

    public function test_a_report_offers_saved_filters_and_reapplies_them(): void
    {
        $admin = $this->admin();
        $customer = Customer::firstOrFail();

        $this->actingAs($admin)->post('/saved-filters', [
            'area' => 'reports.jobs-register', 'name' => 'My big customer', 'filters' => ['customer_id' => $customer->id, 'register' => 'open'],
        ])->assertRedirect();

        $saved = SavedFilter::where('area', 'reports.jobs-register')->firstOrFail();
        $this->assertSame((string) $customer->id, (string) $saved->query['customer_id']);

        $this->actingAs($admin)->get('/reports/jobs-register')->assertOk()->assertSee('My big customer');
    }

    public function test_the_new_reports_take_saved_filters_too(): void
    {
        $admin = $this->admin();

        foreach (['detention-recovery', 'cost-variance', 'performance', 'gstr3b'] as $report) {
            $this->actingAs($admin)->post('/saved-filters', ['area' => "reports.{$report}", 'name' => "Mine {$report}", 'filters' => ['from' => '2026-04-01']])->assertRedirect();
            $this->actingAs($admin)->get("/reports/{$report}")->assertOk()->assertSee("Mine {$report}");
        }
    }

    public function test_one_persons_saved_filters_are_not_shown_to_another(): void
    {
        $admin = $this->admin();
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();
        SavedFilter::create(['user_id' => $admin->id, 'area' => 'reports.performance', 'name' => 'Admin only view', 'query' => ['group' => 'lane']]);

        $this->actingAs($operation)->get('/reports/performance')->assertOk()->assertDontSee('Admin only view');
    }

    public function test_the_reports_page_no_longer_lists_finished_features_as_planned(): void
    {
        $this->actingAs($this->admin())->get('/reports')->assertOk()
            ->assertDontSee('Saved filter sets per user')
            ->assertDontSee('Vehicle utilisation by transporter and lane');
    }

    // ---- sortable master lists -------------------------------------------------------------------

    public function test_a_master_list_sorts_by_a_clicked_heading_in_both_directions(): void
    {
        $admin = $this->admin();

        $asc = $this->actingAs($admin)->get('/masters/designations?sort=name&dir=asc')->assertOk()->viewData('records')->pluck('name')->all();
        $desc = $this->actingAs($admin)->get('/masters/designations?sort=name&dir=desc')->assertOk()->viewData('records')->pluck('name')->all();

        $this->assertSame(array_reverse($asc), $desc);
        $this->assertSame($asc, collect($asc)->sort()->values()->all());
    }

    public function test_sortable_headings_are_links_and_the_active_one_says_which_way(): void
    {
        $response = $this->actingAs($this->admin())->get('/masters/designations?sort=name&dir=asc')->assertOk();

        $response->assertSee('th-sort', false)->assertSee('aria-sort="ascending"', false);
        // Clicking the active heading flips the direction.
        $response->assertSee('sort=name&amp;dir=desc', false);
    }

    public function test_an_unknown_sort_column_is_ignored(): void
    {
        $this->actingAs($this->admin())->get('/masters/designations?sort=password;drop&dir=asc')->assertOk();
    }

    // ---- readable audit trail --------------------------------------------------------------------

    public function test_field_names_and_values_are_made_readable(): void
    {
        $this->assertSame('Job', AuditFormat::label('job_id'));
        $this->assertSame('Sanction status', AuditFormat::label('sanction_status'));
        $this->assertSame('Approved date', AuditFormat::label('approved_at'));
        $this->assertSame('Yes', AuditFormat::value(true));
        $this->assertSame('—', AuditFormat::value(null));
        $this->assertSame(63, mb_strlen(AuditFormat::value(str_repeat('x', 200))));   // 60 characters and an ellipsis
    }

    public function test_an_update_shows_before_and_after_and_hides_noise(): void
    {
        $entry = new ActivityLog([
            'event' => 'updated',
            'old_values' => ['credit_days' => 30, 'updated_at' => 'x'],
            'new_values' => ['credit_days' => 45, 'updated_at' => 'y'],
        ]);

        $changes = AuditFormat::changes($entry);

        $this->assertCount(1, $changes);
        $this->assertSame(['label' => 'Credit days', 'old' => '30', 'new' => '45'], $changes[0]);
    }

    public function test_a_created_row_skips_empty_fields(): void
    {
        $entry = new ActivityLog(['event' => 'created', 'new_values' => ['name' => 'Acme', 'phone' => null, 'city' => '']]);

        $this->assertSame([['label' => 'Name', 'old' => null, 'new' => 'Acme']], AuditFormat::changes($entry));
    }

    public function test_the_audit_screen_shows_the_readable_form(): void
    {
        $admin = $this->admin();
        $customer = Customer::firstOrFail();
        $this->actingAs($admin);
        $customer->update(['credit_days' => 77]);

        $this->actingAs($admin)->get('/audit')->assertOk()->assertSee('Credit days:', false)->assertDontSee('credit_days:');
    }
}
