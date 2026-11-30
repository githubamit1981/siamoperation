<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Services\Jobs\ExportStages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The forwarding note, gate-in, stuffing, VGM and shipped-on-board dates of a sea, air or rail export. */
class ExportStagesController extends Controller
{
    public function __construct(private readonly ExportStages $stages)
    {
    }

    public function update(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('jobs.edit');
        abort_if($request->user()->isOperationScoped() && ! in_array($job->operation_type, $request->user()->allowedOperationTypes(), true), 404);

        if (! $this->stages->applies($job)) {
            return back()->with('error', 'Export stages apply to sea, air and rail exports only.');
        }

        $data = $request->validate([
            'forwarding_note_on' => ['nullable', 'date'],
            'gate_in_on' => ['nullable', 'date'],
            'stuffing_on' => ['nullable', 'date'],
            'vgm_no' => ['nullable', 'string', 'max:60'],
            'vgm_weight' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'vgm_on' => ['nullable', 'date'],
            'shipped_on_board_on' => ['nullable', 'date', 'after_or_equal:gate_in_on', 'after_or_equal:stuffing_on'],
            'cfs_name' => ['nullable', 'string', 'max:191'],
        ]);

        if ($job->operation_type !== 'sea') {
            $data = array_diff_key($data, array_flip(['forwarding_note_on', 'gate_in_on', 'stuffing_on', 'vgm_no', 'vgm_weight', 'vgm_on', 'cfs_name']));
        }

        if (! empty($data['shipped_on_board_on']) && $job->leo_date && $job->leo_date->gt($data['shipped_on_board_on'])) {
            return back()->withInput()->with('error', 'The cargo cannot ship before the let-export order date (' . $job->leo_date->format('d-m-Y') . ').');
        }

        $job->update($data);

        return back()->with('success', 'Export stages saved.');
    }
}
