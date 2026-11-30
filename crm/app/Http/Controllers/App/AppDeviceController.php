<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Middleware\DetectAppClient;
use App\Models\AppDevice;
use App\Support\PasswordFingerprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AppDeviceController extends Controller
{
    /** Registers this phone for the signed-in user (or refreshes one of their own) and hands back a new resume token. */
    public function store(Request $request): JsonResponse
    {
        abort_unless(DetectAppClient::platform($request), 403, 'This is only available in the company app.');

        $data = $request->validate([
            'platform' => ['required', 'in:android,ios'],
            'device_name' => ['required', 'string', 'max:120'],
            'app_version' => ['required', 'string', 'max:20'],
            'push_token' => ['nullable', 'string', 'max:255'],
            'device_id' => ['nullable', 'integer'],
        ]);

        $user = $request->user();

        // A revoked device is not found: signing a phone out must stick, so it registers afresh instead.
        $device = isset($data['device_id'])
            ? AppDevice::where('user_id', $user->id)->whereNull('revoked_at')->findOrFail($data['device_id'])
            : new AppDevice(['user_id' => $user->id]);

        $device->fill([
            'platform' => $data['platform'],
            'device_name' => $data['device_name'],
            'app_version' => $data['app_version'],
            'push_token' => $data['push_token'] ?? null,
            // The caller is in a live, already-checked session, so this is the password the device now runs on.
            'password_fingerprint' => PasswordFingerprint::of($user),
            'last_seen_at' => now(),
        ]);
        $token = $device->issueResumeToken();
        $device->save();

        // One phone, one row: a push token lives on the newest registration only (also when another account signs in on it).
        if (! empty($data['push_token'])) {
            AppDevice::where('push_token', $data['push_token'])->whereKeyNot($device->id)->update(['push_token' => null]);
        }

        $request->session()->put('app_device_id', $device->id);

        // Registered: the page stops asking the app to register.
        $request->session()->forget('app_register_pending');

        return response()->json(['device_id' => $device->id, 'resume_token' => $token]);
    }

    /** Signs one of the user's own phones out. */
    public function destroy(Request $request, AppDevice $device): RedirectResponse
    {
        abort_unless($device->user_id === $request->user()->id, 404);

        $device->revoke();

        return back()->with('success', "{$device->device_name} has been signed out.");
    }
}
