<?php

namespace App\Http\Controllers;

use App\Models\SavedFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Saves and removes a user's named filter sets for lists and reports. */
class SavedFilterController extends Controller
{
    /** Areas that may keep saved filters; anything else is refused. */
    public const AREAS = [
        'jobs' => 'jobs.index',
        'reports.transport-record' => 'reports.transport-record',
        'reports.detention-register' => 'reports.detention-register',
        'reports.dsr' => 'reports.dsr',
        'reports.jobs-register' => 'reports.jobs-register',
        'reports.gst-register' => 'reports.gst-register',
        'reports.billing-register' => 'reports.billing-register',
        'reports.detention-recovery' => 'reports.detention-recovery',
        'reports.cost-variance' => 'reports.cost-variance',
        'reports.performance' => 'reports.performance',
        'reports.gstr3b' => 'reports.gstr3b',
    ];

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'area' => ['required', Rule::in(array_keys(self::AREAS))],
            'name' => ['required', 'string', 'max:80'],
        ]);

        // Only real filters are kept: page and page size are not part of what the user wants to reuse.
        $query = collect($request->input('filters', []))
            ->except(['page', 'per_page', '_token'])
            ->filter(fn ($v) => is_scalar($v) && $v !== '' && $v !== null)
            ->all();

        if ($query === []) {
            return back()->with('error', 'Set at least one filter before saving.');
        }

        SavedFilter::updateOrCreate(
            ['user_id' => $request->user()->id, 'area' => $data['area'], 'name' => $data['name']],
            ['query' => $query]
        );

        return redirect()->route(self::AREAS[$data['area']], $query)->with('success', "Filter \"{$data['name']}\" saved.");
    }

    public function destroy(Request $request, SavedFilter $filter): RedirectResponse
    {
        abort_unless($filter->user_id === $request->user()->id, 403);

        $filter->delete();

        return back()->with('success', 'Saved filter removed.');
    }
}
