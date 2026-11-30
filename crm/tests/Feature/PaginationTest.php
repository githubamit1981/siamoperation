<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every list shares one pager. It must use the theme's Bootstrap markup (Laravel's
 * default is Tailwind, which renders unstyled here), show what is on screen, and
 * keep filters when the user moves between pages or changes the page size.
 */
class PaginationTest extends TestCase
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

    public function test_the_pager_uses_the_theme_markup_not_laravels_tailwind_default(): void
    {
        $response = $this->actingAs($this->admin())->get('/masters/countries?per_page=10')->assertOk();

        $response->assertSee('class="siam-pager"', false);
        $response->assertSee('class="pagination pagination-sm mb-0"', false);
        // The Tailwind default draws inline SVG chevrons that are enormous without Tailwind's CSS.
        $response->assertDontSee('relative inline-flex', false);
        $response->assertDontSee('<svg', false);
    }

    public function test_the_pager_says_what_is_on_screen(): void
    {
        $this->actingAs($this->admin())->get('/masters/countries?per_page=10')
            ->assertOk()
            ->assertSee('1&ndash;10', false)
            ->assertSee('of <strong>249</strong>', false);
    }

    public function test_a_chosen_page_size_is_applied(): void
    {
        $this->actingAs($this->admin())->get('/masters/countries?per_page=10')
            ->assertOk()->assertSee('1&ndash;10', false);

        $this->actingAs($this->admin())->get('/masters/countries?per_page=50')
            ->assertOk()->assertSee('1&ndash;50', false);
    }

    public function test_an_absurd_page_size_falls_back_to_the_default(): void
    {
        $this->actingAs($this->admin())->get('/masters/countries?per_page=100000')
            ->assertOk()->assertSee('1&ndash;25', false);

        $this->actingAs($this->admin())->get('/masters/countries?per_page=abc')
            ->assertOk()->assertSee('1&ndash;25', false);
    }

    public function test_filters_survive_moving_between_pages(): void
    {
        $response = $this->actingAs($this->admin())
            ->get('/masters/countries?q=a&per_page=10')->assertOk();

        // The next-page link keeps both the search and the page size.
        // In the HTML the separators are written &amp;, so decode before matching.
        $html = html_entity_decode($response->getContent());
        $this->assertMatchesRegularExpression('/href="[^"]*[?&]page=2[^"]*"/', $html);
        $this->assertMatchesRegularExpression('/href="[^"]*q=a[^"]*per_page=10[^"]*page=2[^"]*"|href="[^"]*per_page=10[^"]*q=a[^"]*page=2[^"]*"/', $html);
    }

    public function test_changing_the_page_size_keeps_the_search(): void
    {
        $this->actingAs($this->admin())->get('/masters/countries?q=a&per_page=10')
            ->assertOk()
            ->assertSee('<input type="hidden" name="q" value="a">', false);
    }

    public function test_a_single_page_list_still_shows_its_count(): void
    {
        $this->actingAs($this->admin())->get('/jobs')
            ->assertOk()
            ->assertSee('siam-pager', false)
            ->assertSee('Showing', false);
    }

    public function test_the_page_links_carry_no_page_size_selector_when_there_is_nothing_to_choose(): void
    {
        // Ten rows or fewer never need a size picker.
        $this->actingAs($this->admin())->get('/masters/countries?q=zzzz-no-match')
            ->assertOk()
            ->assertDontSee('siam-pager__size', false);
    }
}
