<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Auth\Totp;
use App\Support\Format;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Two-step sign-in, one-session-per-person, and per-user time zones. */
class AccountSecurityTest extends TestCase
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

    /** Sets up and confirms two-step sign-in for a user, returning [secret, recovery codes]. */
    private function enrol(User $user): array
    {
        $totp = app(Totp::class);
        $this->actingAs($user)->post('/profile/two-factor')->assertRedirect();
        $secret = $user->fresh()->two_factor_secret;

        $this->actingAs($user)->post('/profile/two-factor/confirm', ['code' => $totp->code($secret)])->assertRedirect();
        $this->assertTrue($user->fresh()->hasTwoFactor());

        return [$secret, $user->fresh()->two_factor_recovery_codes];
    }

    // ---- the TOTP arithmetic itself ----------------------------------------------------

    public function test_the_totp_code_matches_the_rfc_6238_reference_value(): void
    {
        // RFC 6238 appendix B: secret "12345678901234567890", time 59 -> 94287082, whose last six digits are 287082.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('287082', app(Totp::class)->code($secret, 59));
        $this->assertSame('081804', app(Totp::class)->code($secret, 1111111109));
    }

    public function test_a_code_is_accepted_for_the_neighbouring_step_but_not_further_or_malformed(): void
    {
        $totp = app(Totp::class);
        $secret = $totp->generateSecret();
        $now = 1_800_000_000;

        $this->assertTrue($totp->verify($secret, $totp->code($secret, $now), $now));
        $this->assertTrue($totp->verify($secret, $totp->code($secret, $now - 30), $now));
        $this->assertFalse($totp->verify($secret, $totp->code($secret, $now - 90), $now));
        $this->assertFalse($totp->verify($secret, '12345', $now));
        $this->assertFalse($totp->verify($secret, 'abcdef', $now));
    }

    // ---- enrolment ----------------------------------------------------------------------

    public function test_setup_needs_a_correct_first_code_before_it_counts(): void
    {
        $user = $this->admin();

        $this->actingAs($user)->post('/profile/two-factor');
        $this->assertNotNull($user->fresh()->two_factor_secret);
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Confirm and turn on')->assertSee('<svg', false);
        $this->actingAs($user)->post('/profile/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactor());
    }

    public function test_confirming_shows_recovery_codes_once_and_stores_the_secret_encrypted(): void
    {
        $user = $this->admin();
        $totp = app(Totp::class);

        $this->actingAs($user)->post('/profile/two-factor');
        $secret = $user->fresh()->two_factor_secret;

        $response = $this->actingAs($user)->post('/profile/two-factor/confirm', ['code' => $totp->code($secret)]);
        $response->assertSessionHas('recovery_codes');
        $this->assertCount(8, session('recovery_codes'));

        $raw = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->assertNotSame($secret, $raw, 'the secret must not sit in the database in the clear');
    }

    // ---- signing in ----------------------------------------------------------------------

    public function test_a_password_alone_does_not_sign_in_an_account_with_two_step_on(): void
    {
        $user = $this->admin();
        $this->enrol($user);
        auth()->logout();

        $this->post('/login', ['email' => $user->email, 'password' => config('siam.demo_password')])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_the_right_code_completes_sign_in(): void
    {
        $user = $this->admin();
        [$secret] = $this->enrol($user);
        auth()->logout();

        $this->post('/login', ['email' => $user->email, 'password' => config('siam.demo_password')]);
        $this->get('/two-factor')->assertOk()->assertSee('Enter your code');
        $this->post('/two-factor', ['code' => app(Totp::class)->code($secret)])->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_a_wrong_code_is_refused_and_five_wrong_codes_end_the_attempt(): void
    {
        $user = $this->admin();
        $this->enrol($user);
        auth()->logout();

        $this->post('/login', ['email' => $user->email, 'password' => config('siam.demo_password')]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
        }

        $this->post('/two-factor', ['code' => '000000'])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = $this->admin();
        [, $codes] = $this->enrol($user);
        auth()->logout();

        $this->post('/login', ['email' => $user->email, 'password' => config('siam.demo_password')]);
        $this->post('/two-factor', ['code' => strtoupper($codes[0])])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);

        auth()->logout();
        $this->post('/login', ['email' => $user->email, 'password' => config('siam.demo_password')]);
        $this->post('/two-factor', ['code' => $codes[0]])->assertSessionHasErrors('code');
    }

    public function test_the_challenge_page_needs_a_started_sign_in(): void
    {
        $this->get('/two-factor')->assertRedirect(route('login'));
        $this->post('/two-factor', ['code' => '123456'])->assertRedirect(route('login'));
    }

    // ---- managing it ----------------------------------------------------------------------

    public function test_turning_it_off_needs_the_password(): void
    {
        $user = $this->admin();
        $this->enrol($user);

        $this->actingAs($user)->delete('/profile/two-factor', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->hasTwoFactor());

        $this->actingAs($user)->delete('/profile/two-factor', ['password' => config('siam.demo_password')])->assertSessionHas('success');
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_new_recovery_codes_replace_the_old_ones(): void
    {
        $user = $this->admin();
        [, $old] = $this->enrol($user);

        $this->actingAs($user)->post('/profile/two-factor/recovery-codes', ['password' => config('siam.demo_password')])->assertSessionHas('recovery_codes');

        $this->assertNotEqualsCanonicalizing($old, $user->fresh()->two_factor_recovery_codes);
    }

    public function test_when_required_admin_and_finance_are_held_on_the_profile_until_they_enrol(): void
    {
        Setting::put('security.require_2fa', true);
        $admin = $this->admin();
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();

        $this->actingAs($admin)->get('/dashboard')->assertRedirect(route('profile.edit') . '#two-factor');
        $this->actingAs($admin)->get('/profile')->assertOk();
        $this->actingAs($operation)->get('/dashboard')->assertOk();

        $this->enrol($admin);
        $this->actingAs($admin)->get('/dashboard')->assertOk();
        $this->actingAs($admin)->delete('/profile/two-factor', ['password' => config('siam.demo_password')])->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->hasTwoFactor());
    }

    // ---- one session per person -----------------------------------------------------------

    public function test_signing_in_closes_other_sessions_when_single_session_is_on(): void
    {
        config(['session.driver' => 'database']);
        Setting::put('security.single_session', true);
        $user = $this->admin();

        foreach (['other-a', 'other-b'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
        }
        DB::table('sessions')->insert(['id' => 'someone-else', 'user_id' => 999, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        $this->post('/login', ['email' => $user->email, 'password' => config('siam.demo_password')])->assertRedirect();

        $this->assertSame(0, DB::table('sessions')->whereIn('id', ['other-a', 'other-b'])->count());
        $this->assertSame(1, DB::table('sessions')->where('id', 'someone-else')->count());
    }

    public function test_other_sessions_are_left_alone_when_the_setting_is_off(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->admin();
        DB::table('sessions')->insert(['id' => 'other-a', 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        $this->post('/login', ['email' => $user->email, 'password' => config('siam.demo_password')])->assertRedirect();

        $this->assertSame(1, DB::table('sessions')->where('id', 'other-a')->count());
    }

    // ---- time zones --------------------------------------------------------------------------

    public function test_a_stored_utc_time_is_shown_in_the_signed_in_users_timezone(): void
    {
        $user = $this->admin();
        $utc = \Illuminate\Support\Carbon::parse('2026-09-20 06:30:00', 'UTC');

        $user->update(['timezone' => 'Asia/Kolkata']);
        $this->actingAs($user);
        $this->assertSame('20 Sep 2026, 12:00', Format::dt($utc));

        $user->update(['timezone' => 'Asia/Dhaka']);
        $this->assertSame('20 Sep 2026, 12:30', Format::dt($utc->copy()));

        $user->update(['timezone' => 'UTC']);
        $this->assertSame('06:30', Format::dt($utc->copy(), 'H:i'));

        $this->assertNull(Format::dt(null));
    }

    public function test_the_helper_does_not_change_the_value_it_is_given(): void
    {
        $this->actingAs($this->admin());
        $moment = \Illuminate\Support\Carbon::parse('2026-09-20 06:30:00', 'UTC');

        Format::dt($moment);

        $this->assertSame('UTC', $moment->getTimezone()->getName());
    }

    public function test_an_admin_can_reset_someones_two_step_sign_in_and_it_is_audited(): void
    {
        $admin = $this->admin();
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();
        $this->enrol($operation);

        $this->actingAs($admin)->get("/users/{$operation->id}/edit")->assertOk()->assertSee('Reset two-step sign-in');
        $this->actingAs($admin)->patch("/users/{$operation->id}/two-factor-reset")->assertSessionHas('success');

        $this->assertFalse($operation->fresh()->hasTwoFactor());
        $this->assertDatabaseHas('activity_logs', ['event' => 'two_factor_reset', 'auditable_id' => $operation->id, 'user_id' => $admin->id]);

        // Someone without the right to edit users cannot do it. (Reload: the in-memory copy still remembers the old secret.)
        $operation = $operation->fresh();
        $this->enrol($operation);
        $this->actingAs($operation)->patch("/users/{$admin->id}/two-factor-reset")->assertForbidden();
    }

    public function test_an_unknown_timezone_cannot_be_saved_on_the_profile(): void
    {
        $this->actingAs($this->admin())->put('/profile', ['name' => 'Admin', 'timezone' => 'Mars/Olympus'])->assertSessionHasErrors('timezone');
    }
}
