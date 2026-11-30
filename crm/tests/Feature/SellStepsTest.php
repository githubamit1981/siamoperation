<?php

namespace Tests\Feature;

use App\Models\CostSheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Sell & Invoices tab offers the billing steps in order; the invoice screen can also open set to proforma or tax. */
class SellStepsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_billing_buttons_come_in_order_and_open_the_right_screens(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin);
        $job = CostSheet::firstOrFail()->job;

        $sheet = $job->costSheet;
        $html = $this->get("/jobs/{$job->id}")->assertOk()->assertSeeInOrder([
            'Rebuild cost sheet', 'Generate PI & Invoice', 'Financial statement',
        ])->assertSee('id="job-invoices"', false)
            ->assertSee('href="' . route('cost-sheets.show', $sheet) . '"', false)->getContent();

        // Not steps: the invoices are listed on the tab, and the cost sheet opens from its badge.
        $steps = substr($html, strpos($html, 'sell-steps d-flex'), strpos($html, 'Sell vs cost by charge') - strpos($html, 'sell-steps d-flex'));
        $this->assertStringNotContainsString('Raised invoices', $steps);
        $this->assertStringNotContainsString('Open cost sheet', $steps);

        $this->get("/jobs/{$job->id}/invoices/create?type=proforma")->assertOk()->assertSee('<option value="proforma" selected', false);
        $this->get("/jobs/{$job->id}/invoices/create?type=tax")->assertOk()->assertSee('<option value="tax" selected', false);
    }

    public function test_each_trucks_cost_and_sell_sits_in_the_costs_tab(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin);
        $job = CostSheet::firstOrFail()->job;
        $this->assertSame('road', $job->operation_type);
        \App\Models\LrRegister::create(['lr_no' => '26275555551', 'lr_date' => now(), 'status' => 'used', 'job_id' => $job->id, 'billing_entity_id' => $job->billing_entity_id]);

        $html = $this->get("/jobs/{$job->id}")->assertOk()->assertSee('Trucks: cost and sell')->getContent();
        $money = strpos($html, 'id="tab-money"');
        $costs = strpos($html, 'id="tab-costs"');
        $trucks = strpos($html, 'Trucks: cost and sell');
        $this->assertTrue($money < $costs && $costs < $trucks, 'the trucks section is in the Costs tab, not Sell & Invoices');
    }
}
