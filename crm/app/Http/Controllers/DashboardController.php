<?php

namespace App\Http\Controllers;

use App\Support\ActionQueue;
use App\Support\ApprovalQueue;
use App\Support\DashboardData;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = auth()->user();
        $data = new DashboardData($user);

        // The "Refresh" link on the page: count everything again now instead of showing the last counts.
        if ($request->boolean('refresh')) {
            ActionQueue::forget($user);
            ApprovalQueue::forget($user);
            $summary = DashboardData::refreshSummary($user);
        } else {
            $summary = DashboardData::summary($user);
        }

        return view('dashboard', $summary + [
            'attention' => ActionQueue::for($user),
            // Shown to the roles given "View Dashboard Approvals" on the Roles screen (Admin always).
            'approvals' => $user->hasPermission('dashboard_approvals.view') ? ApprovalQueue::for($user) : [],
            'canSee' => fn (string $permission) => $user->hasPermission($permission),
            // "Payments to make": the 10 most urgent jobs with something to pay, read now (it changes with every payment).
            'paymentsByJob' => $user->hasPermission('vendor_payments.view') ? app(\App\Services\Payables\JobPayables::class)->groups($user)->take(10) : null,
            // Small and changing all the time: always read now.
            'recentJobs' => $data->recentJobs(),
            'activity' => $data->activity(),
            'system' => $data->system(),
        ]);
    }
}
