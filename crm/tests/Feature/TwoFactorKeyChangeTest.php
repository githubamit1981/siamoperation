<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A two-step secret encrypted under another APP_KEY (a copied database, a changed .env) must not break the user screens. */
class TwoFactorKeyChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_user_page_opens_and_the_admin_can_reset_an_unreadable_secret(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $user = User::where('email', 'finance@example.com')->firstOrFail();

        $otherKey = new Encrypter(random_bytes(32), 'aes-256-cbc');
        DB::table('users')->where('id', $user->id)->update(['two_factor_secret' => $otherKey->encrypt('JBSWY3DPEHPK3PXP', false), 'two_factor_confirmed_at' => now()]);

        $this->actingAs($admin)->get("/users/{$user->id}/edit")->assertOk()->assertSee('Reset two-step sign-in');

        $this->actingAs($admin)->patch("/users/{$user->id}/two-factor-reset")->assertSessionHasNoErrors();
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('two_factor_confirmed_at'));
    }
}
