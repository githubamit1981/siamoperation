<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_root_url_sends_visitors_to_the_dashboard(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }

    /**
     * The app is served from a subdirectory in this deployment
     * (/operation_siam/crm/public), so a root-relative Location header points
     * outside it — straight at XAMPP's own /dashboard page. Redirects must
     * therefore be absolute and carry the base path.
     *
     * The test environment runs at the domain root, where both forms look the
     * same, so this asserts the header shape rather than the path.
     */
    public function test_the_root_redirect_is_absolute_so_it_survives_a_subdirectory_install(): void
    {
        $location = $this->get('/')->headers->get('location');

        $this->assertStringStartsWith(
            'http',
            (string) $location,
            'The root redirect must be absolute; a relative one breaks a subdirectory install.'
        );
    }
}
