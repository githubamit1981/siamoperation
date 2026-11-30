<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Job;
use App\Models\Licence;
use App\Services\Jobs\Licences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/** Advance Authorisation / EPCG licences, the jobs used against them and the balance left. */
class LicenceController extends Controller
{
    public function __construct(private readonly Licences $licences)
    {
    }

    public function index(): View
    {
        $this->authorize('licences.view');

        $rows = Licence::query()->with('customer')->orderBy('valid_to')->get()->map(fn (Licence $l) => ['licence' => $l, 'status' => $this->licences->status($l), 'use' => $this->licences->utilisation($l)]);

        return view('licences.index', ['rows' => $rows, 'alerts' => $this->licences->alerts()]);
    }

    public function create(): View
    {
        $this->authorize('licences.create');

        return view('licences.form', ['licence' => new Licence(['type' => 'advance_auth']), 'customers' => $this->customers()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('licences.create');

        $licence = Licence::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('licences.show', $licence)->with('success', "Licence {$licence->licence_no} saved. Link jobs to it from each job's page.");
    }

    public function show(Request $request, Licence $licence): View
    {
        $this->authorize('licences.view');

        return view('licences.show', [
            'licence' => $licence->load('customer'), 'status' => $this->licences->status($licence), 'use' => $this->licences->utilisation($licence),
            'jobs' => $licence->jobs()->visibleTo($request->user())->orderBy('id')->get(),
        ]);
    }

    public function edit(Licence $licence): View
    {
        $this->authorize('licences.edit');

        return view('licences.form', ['licence' => $licence, 'customers' => $this->customers()]);
    }

    public function update(Request $request, Licence $licence): RedirectResponse
    {
        $this->authorize('licences.edit');

        $licence->update($this->validated($request, $licence));

        return redirect()->route('licences.show', $licence)->with('success', 'Licence saved.');
    }

    public function destroy(Licence $licence): RedirectResponse
    {
        $this->authorize('licences.delete');

        if ($licence->jobs()->exists()) {
            return back()->with('error', 'Unlink the jobs from this licence before deleting it.');
        }

        $licence->delete();

        return redirect()->route('licences.index')->with('success', 'Licence deleted.');
    }

    /** Links a job to a licence, or clears the link when no licence is chosen. */
    public function link(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('licences.edit');
        abort_if($request->user()->isOperationScoped() && ! in_array($job->operation_type, $request->user()->allowedOperationTypes(), true), 404);

        $data = $request->validate(['licence_id' => ['nullable', 'exists:licences,id']]);

        if (blank($data['licence_id'] ?? null)) {
            $job->update(['licence_id' => null]);

            return back()->with('success', 'Licence unlinked from the job.');
        }

        try {
            $this->licences->attach(Licence::with('customer')->findOrFail($data['licence_id']), $job->loadMissing('customer'));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Job linked to the licence.');
    }

    private function customers()
    {
        return Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    private function validated(Request $request, ?Licence $licence = null): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Licence::TYPES))],
            'licence_no' => ['required', 'string', 'max:60', Rule::unique('licences', 'licence_no')->ignore($licence?->id)],
            'customer_id' => ['required', 'exists:customers,id'],
            'issued_on' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:issued_on'],
            'import_limit_inr' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'export_obligation_inr' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['is_closed'] = $request->boolean('is_closed');
        $data['remarks'] = isset($data['remarks']) ? strip_tags($data['remarks']) : null;

        return $data;
    }
}
