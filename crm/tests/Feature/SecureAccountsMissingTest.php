<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** An account that was renamed must never be silently skipped when the shared passwords are replaced. */
class SecureAccountsMissingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_renamed_seeded_account_is_reported_not_skipped(): void
    {
        $this->seed();
        User::where('email', 'admin@example.com')->update(['email' => 'boss@example.test']);

        $this->artisan('siam:secure-accounts', ['--no-interaction' => true])
            ->expectsOutputToContain('admin@example.com')
            ->assertSuccessful();
    }

    public function test_naming_the_new_address_secures_the_renamed_account(): void
    {
        $this->seed();
        User::where('email', 'admin@example.com')->update(['email' => 'boss@example.test']);

        $this->artisan('siam:secure-accounts', ['--no-interaction' => true, '--email' => ['boss@example.test']])->assertSuccessful();

        $boss = User::where('email', 'boss@example.test')->firstOrFail();
        $this->assertTrue($boss->must_change_password);
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check(config('siam.demo_password'), $boss->password));
    }
}
