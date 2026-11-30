<?php

namespace App\Http\Controllers;

use App\Models\Job;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The shipping line and the container-detention free days and rate of a sea job (typed here, or taken from the line's rule). */
class EquipmentTermsController extends Controller
{
    public function update(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('jobs.edit');
        abort_if($request->user()->isOperationScoped() && ! in_array($job->operation_type, $request->user()->allowedOperationTypes(), true), 404);

        if ($job->operation_type !== 'sea') {
            return back()->with('error', 'Container detention applies to sea jobs only.');
        }

        $data = $request->validate([
            'shipping_line_id' => ['nullable', 'exists:vendors,id'],
            'equipment_free_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'equipment_rate_per_day' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $job->update($data);

        return back()->with('success', 'Container detention terms saved.');
    }
}
