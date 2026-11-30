<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Go-live safety: the demo password must not survive outside local installs,
 * demo data must not seed into production, and responses carry browser protections.
 */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_responses_carry_security_headers(): void
    {
        $response = $this->get('/login')->assertOk();

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('/login')->assertHeaderMissing('Strict-Transport-Security');

        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
    }

    public function test_production_seeding_gives_random_passwords_and_forces_a_change(): void
    {
        $this->app['env'] = 'production';

        // Laravel asks for confirmation when seeding in production; --force answers it.
        $this->artisan('db:seed', ['--class' => AccessControlSeeder::class, '--force' => true])->assertSuccessful();

        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertFalse(Hash::check(config('siam.demo_password'), $admin->password), 'the published demo password must not work in production');
        $this->assertTrue($admin->must_change_password);
    }

    public function test_local_seeding_keeps_the_demo_password_for_trying_the_system(): void
    {
        $this->seed(AccessControlSeeder::class);

        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertTrue(Hash::check(config('siam.demo_password'), $admin->password));
        $this->assertFalse($admin->must_change_password);
    }

    public function test_demo_data_is_not_seeded_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertSame(0, Customer::count(), 'no sample customers in production');
        $this->assertSame(0, \App\Models\Job::count(), 'no sample jobs in production');
        $this->assertGreaterThan(0, \App\Models\Country::count(), 'reference data still seeds');
    }

    public function test_the_secure_accounts_command_replaces_the_published_password(): void
    {
        $this->seed(AccessControlSeeder::class);

        $this->artisan('siam:secure-accounts', ['--no-interaction' => true])->assertSuccessful();

        foreach (\App\Console\Commands\SecureAccounts::SEEDED as $email) {
            $user = User::where('email', $email)->firstOrFail();
            $this->assertFalse(Hash::check(config('siam.demo_password'), $user->password), "$email still has the demo password");
            $this->assertTrue($user->must_change_password);
        }
    }

    public function test_force_change_only_keeps_the_password_but_requires_a_change(): void
    {
        $this->seed(AccessControlSeeder::class);

        $this->artisan('siam:secure-accounts', ['--only-force-change' => true, '--no-interaction' => true])->assertSuccessful();

        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertTrue(Hash::check(config('siam.demo_password'), $admin->password));
        $this->assertTrue($admin->must_change_password);
    }

    public function test_the_password_change_screen_is_rate_limited(): void
    {
        $this->seed(AccessControlSeeder::class);
        $user = User::where('email', 'admin@example.com')->firstOrFail();

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->put('/password/change', ['current_password' => 'wrong-' . $i]);
        }

        $this->actingAs($user)->put('/password/change', ['current_password' => 'wrong-7'])->assertStatus(429);
    }
}
