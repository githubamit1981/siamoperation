<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/**
 * The job page is quick to work: above the tabs only the job as a whole; the shipment's panels in their own tab; the status
 * in the header; one Vehicles & LRs tab for a road job; tabs in the order of the work; no shortcut that skips the cost plan.
 */
class JobPageLayoutTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    private function section(string $html, string $from, string $to): string
    {
        $a = strpos($html, $from);
        $this->assertNotFalse($a, "{$from} is on the page");
        $b = strpos($html, $to, $a);

        return substr($html, $a, ($b === false ? strlen($html) : $b) - $a);
    }

    public function test_the_shipment_panels_are_in_their_own_tab_not_above_the_tabs(): void
    {
        $job = $this->makeJob('sea', 'export');
        $html = $this->get("/jobs/{$job->id}")->assertOk()->getContent();

        $tabBar = strpos($html, 'data-job-tabs=');
        $shipment = $this->section($html, 'id="tab-shipment"', 'id="tab-money"');
        foreach (['Export stages', 'Bill of lading / airway bill', 'Container detention', 'Cargo insurance', 'Export realisation'] as $panel) {
            $this->assertStringContainsString($panel, $shipment, "{$panel} is in the Shipment tab");
            $this->assertGreaterThan($tabBar, strpos($html, $panel), "{$panel} is not above the tabs");
        }
        $this->assertStringContainsString('data-bs-target="#tab-shipment"', $html);
    }

    public function test_a_road_domestic_job_has_no_shipment_tab_and_one_vehicles_and_lrs_tab(): void
    {
        $job = $this->makeJob('road', 'domestic');
        $html = $this->get("/jobs/{$job->id}")->assertOk()->getContent();

        $this->assertStringNotContainsString('data-bs-target="#tab-shipment"', $html);
        $this->assertStringNotContainsString('data-bs-target="#tab-lrs"', $html, 'no separate LRs tab');
        $this->assertStringContainsString(\App\Support\UnitLabels::title('road', true) . ' & LRs', html_entity_decode($html));
        // The LR list is inside the trucks pane, so "Back to the job" from LR Management (#tab-lrs) still lands on it.
        $this->assertStringContainsString('id="tab-lrs"', $this->section($html, 'id="tab-vehicles"', 'id="tab-money"'));
    }

    public function test_the_status_is_changed_from_the_header_and_the_notes_tab_keeps_only_notes_and_history(): void
    {
        $job = $this->makeJob('sea', 'export');
        $html = $this->get("/jobs/{$job->id}")->assertOk()->getContent();

        $head = $this->section($html, 'class="page-head"', 'data-job-tabs=');
        $this->assertStringContainsString('Change status', $head);
        $this->assertStringContainsString('id="status-modal"', $head);
        $this->assertStringContainsString('Closure checklist', $head);

        $notes = $this->section($html, 'id="tab-notes"', 'id="tab-documents"');
        $this->assertStringContainsString('Status history', $notes);
        $this->assertStringNotContainsString('Closure checklist', $notes);
        $this->assertStringNotContainsString('Update status', $notes);
    }

    public function test_the_tabs_follow_the_work_and_the_actions_menu_has_no_repeated_shortcuts(): void
    {
        $job = $this->makeJob('sea', 'export');
        $html = $this->get("/jobs/{$job->id}")->assertOk()->getContent();

        $bar = $this->section($html, 'data-job-tabs=', '</ul>');
        $order = array_map(fn ($t) => strpos($bar, "data-bs-target=\"#{$t}\""), ['tab-vehicles', 'tab-shipment', 'tab-documents', 'tab-costs', 'tab-money', 'tab-details', 'tab-notes']);
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order, 'Units, Shipment, Documents, Costs, Sell & Invoices, Job details, Notes & history');

        $menu = $this->section($html, 'Actions', 'class="job-stepper');
        foreach (['Book an expense', 'Raise invoice', 'Rebuild cost sheet', 'Build cost sheet'] as $gone) {
            $this->assertStringNotContainsString($gone, $menu, "{$gone} is not repeated in the Actions menu");
        }
        $this->assertStringContainsString('Clone as a new job', $menu);

        // Shipper invoices are with the documents.
        $this->assertStringContainsString('Shipper invoices', $this->section($html, 'id="tab-documents"', '@endsection'));
    }
}
