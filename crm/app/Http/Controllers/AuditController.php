<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('audit.view');

        $activity = ActivityLog::query()
            ->with('user')
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->input('user_id')))
            ->when($request->filled('event'), fn ($q) => $q->where('event', $request->input('event')))
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $request->date('from')?->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', $request->date('to')?->endOfDay()))
            ->latest()
            ->latest('id')   // rows written in the same second keep their true order
            // Previous / next only: the audit log grows by millions of rows and is never counted in full.
            ->simplePaginate(\App\Support\Pager::size(30))
            ->withQueryString();

        return view('audit.index', [
            'activity' => $activity,
            'users' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function logins(Request $request): View
    {
        $this->authorize('audit.view');

        $logins = LoginLog::query()
            ->with('user')
            ->when($request->filled('q'), fn ($q) => $q->where('email', 'like', '%' . $request->input('q') . '%'))
            ->when($request->input('result') === 'failed', fn ($q) => $q->where('successful', false))
            ->when($request->input('result') === 'success', fn ($q) => $q->where('successful', true))
            ->latest()
            ->latest('id')   // rows written in the same second keep their true order
            // Previous / next only: the audit log grows by millions of rows and is never counted in full.
            ->simplePaginate(\App\Support\Pager::size(30))
            ->withQueryString();

        return view('audit.logins', compact('logins'));
    }
}
