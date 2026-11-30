<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\JobNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The internal remarks thread on a job (`F-JOB-06`). Notes are staff-only. */
class JobNoteController extends Controller
{
    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('jobs.edit');
        $this->authorizeVisibility($request, $job);

        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:2000'],
        ]);

        $job->notes()->create([
            'body' => trim($data['body']),
            'is_internal' => true,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('jobs.show', $job)->withFragment('tab-notes')->with('success', 'Note added.');
    }

    public function destroy(Request $request, JobNote $note): RedirectResponse
    {
        $job = $note->job;
        $this->authorizeVisibility($request, $job);

        // A note belongs to its author; anyone who can finalise jobs may also clear one.
        abort_unless(
            $note->created_by === $request->user()->id || $request->user()->hasPermission('jobs.finalise'),
            403,
            'Only the author can remove this note.'
        );

        $note->delete();

        return redirect()->route('jobs.show', $job)->withFragment('tab-notes')->with('success', 'Note removed.');
    }

    private function authorizeVisibility(Request $request, Job $job): void
    {
        $user = $request->user();

        abort_if(
            $user->isOperationScoped() && ! in_array($job->operation_type, $user->allowedOperationTypes(), true),
            403,
            'You are not permitted to work on this operation type.'
        );
    }
}
