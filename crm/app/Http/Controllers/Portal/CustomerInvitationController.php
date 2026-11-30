<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerPortalAccountsController;
use App\Models\Role;
use App\Models\User;
use App\Services\Mail\JobMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * An invited customer chooses their password from the emailed link. The link is signed and expires; it also carries a
 * fingerprint of the password it was sent with, so it works once: after a password is chosen it no longer matches.
 */
class CustomerInvitationController extends Controller
{
    public function show(Request $request, int $user): View|RedirectResponse
    {
        $found = $this->invited($request, $user);

        if (! $found) {
            return redirect()->route('customer.login')->with('warning', 'This invitation link has already been used. Sign in with your password, or use "Forgot password".');
        }

        return view('portal.auth.invitation', ['user' => $found->load('customer')]);
    }

    public function store(Request $request, int $user): RedirectResponse
    {
        $found = $this->invited($request, $user);

        if (! $found) {
            return redirect()->route('customer.login')->with('warning', 'This invitation link has already been used. Sign in with your password, or use "Forgot password".');
        }

        $request->validate([
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()->symbols()],
            'terms' => ['accepted'],
        ], ['terms.accepted' => 'Please accept the terms of use to continue.']);

        // Choosing the first password is not a "your password was changed" moment, so that email is held back.
        JobMailer::silently(fn () => $found->forceFill([
            'password' => $request->input('password'), 'password_changed_at' => now(), 'must_change_password' => false,
        ])->save());

        return redirect()->route('customer.login')->withInput(['email' => $found->email])
            ->with('success', 'Your password is set. Sign in to see your shipments.');
    }

    /** The invited login, if the link is still unused; a wrong or tampered link is a 404. */
    private function invited(Request $request, int $id): ?User
    {
        $user = User::where('is_active', true)->whereNotNull('customer_id')->whereHas('role', fn ($q) => $q->where('slug', Role::CUSTOMER))->findOrFail($id);

        $expected = parse_url(CustomerPortalAccountsController::invitationLink($user), PHP_URL_QUERY);
        parse_str((string) $expected, $parts);

        return hash_equals((string) ($parts['h'] ?? ''), (string) $request->query('h')) && $user->password_changed_at === null ? $user : null;
    }
}
