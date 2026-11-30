<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/** The job page's Back button returns to where the job was opened from, and survives saving things on the job. */
class JobBackButtonTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    private function backHref($response): string
    {
        preg_match('#<a href="([^"]+)" class="btn btn-sm btn-outline-secondary mb-2"#', $response->getContent(), $m);

        return html_entity_decode($m[1] ?? '');
    }

    public function test_it_goes_back_to_the_filtered_jobs_list_it_was_opened_from(): void
    {
        $job = $this->makeJob('sea', 'export');
        $list = url('/jobs?mode=sea&status=open');

        $page = $this->from($list)->get("/jobs/{$job->id}")->assertOk()->assertSee('Back to Jobs');
        $this->assertSame($list, $this->backHref($page));

        // Saving on the job comes back to the job page itself: Back still goes to the list.
        $again = $this->from(url("/jobs/{$job->id}"))->get("/jobs/{$job->id}");
        $this->assertSame($list, $this->backHref($again));

        // Nor does a form opened from the job (a new LR) become the place to go back to.
        $afterForm = $this->from(url("/lr/create?job_id={$job->id}"))->get("/jobs/{$job->id}");
        $this->assertSame($list, $this->backHref($afterForm));
    }

    public function test_it_names_the_dashboard_and_falls_back_to_the_jobs_list(): void
    {
        $job = $this->makeJob('air', 'export');

        $this->from(url('/dashboard'))->get("/jobs/{$job->id}")->assertSee('Back to Dashboard');

        $other = $this->makeJob('rail', 'export');
        // from() keeps its header for later requests: cleared, so this visit has no page before it.
        $this->flushHeaders();
        $this->flushSession();
        $this->signInAsAdmin();
        $page = $this->get("/jobs/{$other->id}");
        $this->assertSame(route('jobs.index'), $this->backHref($page));
    }
}
