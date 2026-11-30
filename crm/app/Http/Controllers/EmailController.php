<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Job;
use App\Services\Mail\MailComposer;
use App\Services\Mail\TemplatedMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

/** Sending an email by hand from a job, invoice, receipt, quotation or ledger screen, with a preview first. */
class EmailController extends Controller
{
    public function __construct(private readonly MailComposer $composer)
    {
    }

    /** What the email would say and who it would go to, without sending anything. */
    public function draft(Request $request): JsonResponse
    {
        [$model, $key] = $this->target($request);

        try {
            $draft = $this->composer->draft($key, $model, (string) $request->input('note', ''));
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'to' => $draft['to'], 'name' => $draft['name'], 'subject' => $draft['subject'], 'preview' => $draft['preview'],
            'attachment' => $draft['attachment']['name'] ?? null, 'audience' => $draft['audience'],
        ]);
    }

    public function send(Request $request, TemplatedMail $mail): RedirectResponse
    {
        [$model, $key] = $this->target($request);

        $data = $request->validate([
            'to' => ['required', 'email', 'max:191'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $draft = $this->composer->draft($key, $model, $data['note'] ?? '');
            $log = $mail->send($key, $data['to'], $draft['name'], $draft['values'], $model, $request->user()->id, $draft['attachment']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($model instanceof Invoice) {
            $model->forceFill(['emailed_at' => now()])->save();
        }

        return back()->with('success', 'Email to ' . $data['to'] . ($log->status === 'queued' ? ' queued for delivery.' : ' sent.'));
    }

    /** @return array{0: \Illuminate\Database\Eloquent\Model, 1: string} the record and the email key, after checking the sender may use them */
    private function target(Request $request): array
    {
        $data = $request->validate([
            'context' => ['required', 'string'],
            'id' => ['required', 'integer'],
            'key' => ['required', 'string'],
        ]);

        try {
            $this->authorize(MailComposer::permission($data['context']));
            $model = $this->composer->find($data['context'], (int) $data['id']);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        if ($job = $this->composer->jobOf($model)) {
            abort_unless(Job::query()->visibleTo($request->user())->whereKey($job->id)->exists(), 403);
        }

        abort_unless(array_key_exists($data['key'], $this->composer->options($data['context'], $model)), 422, 'That email does not apply to this record.');

        return [$model, $data['key']];
    }
}
