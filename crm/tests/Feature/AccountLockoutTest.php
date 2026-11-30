<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Five wrong passwords lock the account for 15 minutes; a good sign-in clears the count; staff can unlock. */
class AccountLockoutTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Right#Pass99';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['password' => Hash::make(self::PASSWORD), 'must_change_password' => false])->save();

        return $user->fresh();
    }

    private function wrongPassword(User $user): void
    {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
    }

    public function test_five_wrong_passwords_lock_the_account(): void
    {
        $user = $this->admin();

        for ($i = 0; $i < 5; $i++) {
            $this->wrongPassword($user);
        }

        $user->refresh();
        $this->assertNotNull($user->locked_until);
        $this->assertTrue($user->locked_until->isFuture());
        $this->assertSame(0, (int) $user->failed_login_attempts);

        // Even the right password is refused while the lock lasts.
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_good_sign_in_clears_the_count(): void
    {
        $user = $this->admin();

        for ($i = 0; $i < 3; $i++) {
            $this->wrongPassword($user);
        }
        $this->assertSame(3, (int) $user->fresh()->failed_login_attempts);

        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($user);
        $this->assertSame(0, (int) $user->fresh()->failed_login_attempts);
    }

    public function test_staff_can_unlock_a_locked_account(): void
    {
        $admin = $this->admin();
        $locked = User::where('id', '!=', $admin->id)->firstOrFail();
        $locked->forceFill(['locked_until' => now()->addMinutes(10), 'failed_login_attempts' => 2])->save();

        $this->actingAs($admin)->patch(route('users.unlock', $locked))->assertRedirect();

        $locked->refresh();
        $this->assertNull($locked->locked_until);
        $this->assertSame(0, (int) $locked->failed_login_attempts);
    }
}
