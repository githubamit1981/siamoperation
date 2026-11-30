<?php

namespace App\Http\Controllers;

use App\Models\ExpenseAttachment;
use App\Models\ExpenseEntry;
use App\Models\Job;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * The cost side of the job's Cost and Sell tab: approving every waiting cost at once, and the bill scans behind each
 * expense. Single approvals, sending back, editing and vendor payments use their own pages' actions.
 */
class JobCostController extends Controller
{
    /** Approves every cost on the job that is waiting approval (Admin and Finance). */
    public function approveAll(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('expenses.approve');
        $this->visible($request, $job);

        $count = ExpenseEntry::where('job_id', $job->id)->where('status', 'submitted')->get()
            ->each(fn (ExpenseEntry $e) => $e->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'rejection_reason' => null]))
            ->count();

        return $this->back($job, $count ? "{$count} " . \Illuminate\Support\Str::plural('cost', $count) . ' approved. Rebuild the cost sheet to bring them in.' : 'No cost was waiting approval.');
    }

    public function attach(Request $request, ExpenseEntry $expense): RedirectResponse
    {
        abort_unless($request->user()->can('expenses.create') || $request->user()->can('expenses.edit'), 403);
        $this->visible($request, $expense->job);
        $request->validate([
            'files' => ['required', 'array', 'max:5'],
            'files.*' => ['file', 'mimes:' . ExpenseAttachment::MIMES, 'max:' . ExpenseAttachment::MAX_KB],
        ], [], ['files.*' => 'bill scan']);

        self::store($expense, $request->file('files', []), $request->user()->id);

        return $this->back($expense->job, 'Bill scan attached.');
    }

    public function open(Request $request, ExpenseAttachment $attachment)
    {
        $this->authorize('expenses.view');
        $this->visible($request, $attachment->expense->job);
        abort_unless(Storage::disk('local')->exists($attachment->file_path), 404, 'The stored file is missing.');

        return Storage::disk('local')->response($attachment->file_path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function detach(Request $request, ExpenseAttachment $attachment): RedirectResponse
    {
        $this->authorize('expenses.edit');
        $job = $attachment->expense->job;
        $this->visible($request, $job);
        Storage::disk('local')->delete($attachment->file_path);
        $attachment->delete();

        return $this->back($job, 'Bill scan removed.');
    }

    /**
     * Saves uploaded scans for an expense: each job keeps its own folder, and the stored name is random so the
     * original filename cannot be used to guess a path (files are served only through open()).
     *
     * @param  array<int, \Illuminate\Http\UploadedFile>  $files
     */
    public static function store(ExpenseEntry $expense, array $files, int $userId): void
    {
        foreach ($files as $file) {
            $expense->attachments()->create([
                'file_path' => $file->store("documents/expenses/{$expense->job_id}", 'local'),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
                'uploaded_by' => $userId,
            ]);
        }
    }

    private function back(Job $job, string $message): RedirectResponse
    {
        return redirect()->route('jobs.show', $job)->withFragment('tab-costs')->with('success', $message);
    }

    private function visible(Request $request, ?Job $job): void
    {
        abort_unless($job && Job::query()->visibleTo($request->user())->whereKey($job->id)->exists(), 404);
    }
}
