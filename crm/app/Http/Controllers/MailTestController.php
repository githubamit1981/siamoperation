<?php

namespace App\Http\Controllers;

use App\Services\Mail\MailHealth;
use App\Services\Mail\MailTester;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A page for proving that email works on this server: send a test, see the server's answer, watch the queued one arrive. */
class MailTestController extends Controller
{
    public function __construct(private readonly MailTester $tester)
    {
    }

    /** Only the Admin role, whatever permissions anyone else has been given: this sends real email from the company's mail account. */
    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403, 'Only an Admin can send test emails.');
    }

    public function show(Request $request): View
    {
        $this->adminOnly($request);

        $health = app(MailHealth::class);
        $checks = $health->checks();

        return view('notifications.test', [
            'settings' => $this->tester->settings(),
            'recent' => $this->tester->recent(),
            'issues' => array_values(array_filter($checks, fn ($c) => $c['level'] !== 'ok' && in_array($c['area'], ['Mail server', 'Delivery'], true))),
            'defaultTo' => $request->user()->email,
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $this->adminOnly($request);

        $data = $request->validate([
            'to' => ['required', 'email:rfc', 'max:191'],
            'method' => ['required', 'in:direct,queued'],
        ]);

        if ($data['method'] === 'direct') {
            $log = $this->tester->sendDirect($data['to'], $request->user());

            return redirect()->route('notifications.test')->with($log->status === 'sent' ? 'success' : 'error', $log->status === 'sent'
                ? (config('mail.default') === 'log' || config('mail.default') === 'array'
                    ? 'Accepted, but the mailer is "' . config('mail.default') . "\", so nothing was delivered: it was only written to a file. Set the SMTP account in the server's .env."
                    : "The mail server accepted the test email for {$data['to']}. Check that inbox (and the spam folder).")
                : 'The mail server refused it: ' . $log->error);
        }

        $log = $this->tester->sendQueued($data['to'], $request->user());

        return redirect()->route('notifications.test')->with('success', "Queued for {$data['to']}. It is delivered by the scheduler within about a minute: press Refresh below and watch its status change from Waiting to Sent.");
    }
}
