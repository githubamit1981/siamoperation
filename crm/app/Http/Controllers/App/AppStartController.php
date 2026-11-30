<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The app's first screen: pick staff or customer sign-in. Open to anyone; a signed-in user goes straight on to their home. */
class AppStartController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        if ($user = $request->user()) {
            return redirect()->route($user->isPortalUser() ? 'portal.home' : 'dashboard');
        }

        return view('app.start', [
            'demoUrl' => Setting::get('app.demo_link_enabled', false) ? config('app.staging_url') : null,
        ]);
    }
}
