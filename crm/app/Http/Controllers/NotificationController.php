<?php

namespace App\Http\Controllers;

use App\Models\NotificationLog;
use App\Services\Mail\TemplatedMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The delivery log: every email the system has sent or tried to, with a retry for the ones that failed. */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('settings.view');

        $logs = NotificationLog::query()
            ->with('sender')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('to_email', 'like', '%' . $request->input('q') . '%')
                ->orWhere('subject', 'like', '%' . $request->input('q') . '%')))
            ->latest('id')
            ->paginate(\App\Support\Pager::size(25))
            ->withQueryString();

        $health = app(\App\Services\Mail\MailHealth::class);
        $checks = $health->checks();

        return view('notifications.index', [
            'checks' => $checks,
            'overall' => $health->worst($checks),
            'coverage' => $health->coverage(),
            'logs' => $logs,
            'counts' => NotificationLog::selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status'),
            'mailer' => config('mail.default'),
        ]);
    }

    public function retry(NotificationLog $log, TemplatedMail $mail): RedirectResponse
    {
        $this->authorize('settings.edit');

        if ($log->status !== 'failed') {
            return back()->with('error', 'Only a failed email can be retried.');
        }

        $mail->retry($log);

        return back()->with('success', 'Queued again.');
    }
}
