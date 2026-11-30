<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\PortalNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The portal's notification bell: a login's own notices, newest first; opening one marks it read. */
class PortalNotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('portal.customer.notifications', [
            'notifications' => PortalNotification::where('user_id', $request->user()->id)->latest('id')->paginate(30),
        ]);
    }

    /** Marks the notice read and opens what it is about. Only the login's own notices; only links inside this site. */
    public function open(Request $request, int $notification): RedirectResponse
    {
        $found = PortalNotification::where('user_id', $request->user()->id)->findOrFail($notification);
        $found->read_at ??= now();
        $found->save();

        $url = (string) $found->url;
        $inside = $url !== '' && str_starts_with($url, rtrim(url('/'), '/'));

        return $inside ? redirect()->to($url) : redirect()->route('portal.notifications');
    }

    public function readAll(Request $request): RedirectResponse
    {
        PortalNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('success', 'All notifications are marked as read.');
    }
}
