<?php

namespace App\Http\Controllers;

use App\Models\DatabaseBackupRun;
use App\Services\Backup\BackupService;
use App\Support\Pager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Backup history, "back up now", download, the restore check and deleting a backup. */
class BackupController extends Controller
{
    public function __construct(private BackupService $backups)
    {
    }

    public function index(): View
    {
        $this->authorize('backups.view');

        $last = DatabaseBackupRun::where('status', 'success')->latest('finished_at')->first();
        $overdueHours = (int) config('siam.backup.overdue_after_hours');

        return view('backups.index', [
            'runs' => DatabaseBackupRun::with('user')->latest('id')->paginate(Pager::size(15))->withQueryString(),
            'last' => $last,
            'overdue' => ! $last || $last->finished_at->lt(now()->subHours($overdueHours)),
            'overdueHours' => $overdueHours,
            'retentionDays' => (int) config('siam.backup.retention_days'),
            'directory' => config('siam.backup.directory'),
            'newestGoodId' => $last?->hasFile() ? $last->id : null,
            'lastVerified' => DatabaseBackupRun::whereNotNull('verified_at')->latest('verified_at')->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('backups.create');

        $run = $this->backups->run('manual', $request->user()->id);
        $this->backups->prune();

        return $run->isSuccess()
            ? back()->with('success', "Backup saved: {$run->file_name}.")
            : back()->with('error', 'The backup failed: ' . $run->error);
    }

    public function download(DatabaseBackupRun $run): BinaryFileResponse
    {
        $this->authorize('backups.export');

        abort_unless($run->hasFile() && is_file($this->backups->pathFor($run)), 404, 'That archive is no longer on disk.');

        return response()->download($this->backups->pathFor($run), $run->file_name);
    }

    /** Deletes a backup: the archive is removed from disk and the entry from the list. A backup still running is left alone. */
    public function destroy(Request $request, DatabaseBackupRun $run): RedirectResponse
    {
        $this->authorize('backups.delete');

        if ($run->status === 'running' && $run->started_at?->gt(now()->subHour())) {
            return back()->with('error', 'That backup is still running. Delete it once it has finished.');
        }

        $removedFile = false;

        // Only a plain file name inside the backup folder is ever deleted; a doctored name cannot reach anything else.
        if ($run->file_name && basename($run->file_name) === $run->file_name) {
            $path = $this->backups->pathFor($run);

            if (is_file($path)) {
                $removedFile = @unlink($path);

                if (! $removedFile) {
                    return back()->with('error', 'The archive could not be deleted from the backup folder. Check the folder permissions.');
                }
            }
        }

        \App\Models\ActivityLog::create([
            'user_id' => $request->user()->id, 'event' => 'deleted', 'auditable_type' => DatabaseBackupRun::class, 'auditable_id' => $run->id,
            'description' => 'Backup ' . ($run->file_name ?: '#' . $run->id) . ($removedFile ? ' deleted with its archive' : ' removed from the list'),
            'old_values' => ['status' => $run->status, 'file_size' => $run->file_size], 'new_values' => [],
            'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 500) ?: null,
        ]);

        $run->delete();

        return back()->with('success', $removedFile ? 'Backup deleted: the archive was removed from the server.' : 'Entry removed from the list.');
    }

    public function verify(DatabaseBackupRun $run): RedirectResponse
    {
        $this->authorize('backups.create');

        $result = $this->backups->verify($run);

        return back()->with($result['ok'] ? 'success' : 'error', $result['note']);
    }
}
