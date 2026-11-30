<?php

namespace App\Http\Controllers;

use App\Models\AccountDeletionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountDeletionController extends Controller
{
    /** A customer or transporter asks for their login to be closed. One open request at a time. */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isPortalUser(), 403);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        $exists = AccountDeletionRequest::where('user_id', $user->id)->where('status', AccountDeletionRequest::PENDING)->exists();
        if (! $exists) {
            AccountDeletionRequest::create(['user_id' => $user->id, 'reason' => $data['reason'] ?? null]);
        }

        return redirect()->route('profile.edit')->with('success', 'Your request is with our team. We will close your login and confirm.');
    }

    /** Staff close the login: it can no longer sign in and its phones are signed out. Business records stay. */
    public function complete(Request $request, AccountDeletionRequest $deletionRequest): RedirectResponse
    {
        if ($deletionRequest->status === AccountDeletionRequest::PENDING) {
            DB::transaction(function () use ($request, $deletionRequest) {
                $user = $deletionRequest->user;
                // The login may already have been removed; then there is nothing left to close.
                if ($user) {
                    $user->update(['is_active' => false]);
                    $user->appDevices()->whereNull('revoked_at')->get()->each->revoke();
                }
                $deletionRequest->update([
                    'status' => AccountDeletionRequest::DONE,
                    'handled_by' => $request->user()->id,
                    'handled_at' => now(),
                ]);
            });
        }

        return back()->with('success', 'The login has been closed.');
    }
}
