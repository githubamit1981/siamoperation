<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\DocumentChecklistTemplate;
use App\Models\Incoterm;
use App\Models\Job;
use App\Models\MilestoneTemplate;
use App\Models\Port;
use App\Models\TradeLane;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Trade lanes are how a new country is opened without a code change: a lane
 * ties an origin and destination to a milestone chain, a document checklist
 * and its compliance rules.
 */
class TradeLaneController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('trade_lanes.view');

        $lanes = TradeLane::query()
            ->with(['originCountry', 'destinationCountry', 'originPort', 'destinationPort', 'milestoneTemplate', 'documentChecklistTemplate'])
            ->withCount('jobs')
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%' . $request->input('q') . '%'))
            ->when($request->filled('mode'), fn ($q) => $q->where('operation_type', $request->input('mode')))
            ->orderBy('name')
            ->paginate(\App\Support\Pager::size(25))
            ->withQueryString();

        return view('trade-lanes.index', compact('lanes'));
    }

    public function create(): View
    {
        $this->authorize('trade_lanes.create');

        return view('trade-lanes.form', $this->formData() + ['lane' => new TradeLane(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('trade_lanes.create');

        // The "+" beside the job form's lane picker: a name already on the list is offered back, not entered twice.
        if ($request->expectsJson() && $request->filled('name')
            && $existing = TradeLane::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($request->input('name')))])->first()) {
            return $existing->is_active
                ? response()->json(['message' => "\"{$existing->name}\" is already a trade lane, so it has been selected.", 'option' => $this->option($existing), 'created' => false])
                : response()->json(['message' => "\"{$existing->name}\" is already a trade lane but is switched off. Switch it on under Trade lanes to use it."], 409);
        }

        $lane = TradeLane::create($this->validated($request));

        if ($request->expectsJson()) {
            return response()->json([
                'message' => trim("Trade lane \"{$lane->name}\" added and selected. " . $this->checklistWarning($lane)),
                'option' => $this->option($lane),
                'created' => true,
            ], 201);
        }

        return redirect()->route('trade-lanes.index')
            ->with('success', "Trade lane \"{$lane->name}\" created. Jobs booked on it now inherit its milestone chain.")
            ->with('warning', $this->checklistWarning($lane));
    }

    public function edit(TradeLane $tradeLane): View
    {
        $this->authorize('trade_lanes.edit');

        return view('trade-lanes.form', $this->formData() + ['lane' => $tradeLane]);
    }

    public function update(Request $request, TradeLane $tradeLane): RedirectResponse
    {
        $this->authorize('trade_lanes.edit');

        $tradeLane->update($this->validated($request, $tradeLane));

        return redirect()->route('trade-lanes.index')->with('success', 'Trade lane updated.')->with('warning', $this->checklistWarning($tradeLane));
    }

    /** A lane with no checklist of its own has no document control unless a generic list matches; say so when it is saved. */
    private function checklistWarning(TradeLane $lane): ?string
    {
        if ($lane->document_checklist_template_id) {
            return null;
        }

        $fallback = \App\Models\DocumentChecklistTemplate::where('is_active', true)->whereIn('shipment_type', [$lane->shipment_type, 'both'])
            ->where(fn ($q) => $q->where('operation_type', $lane->operation_type)->orWhereNull('operation_type'))->value('name');

        return $fallback
            ? "This lane has no document checklist of its own, so jobs on it fall back to \"{$fallback}\". Pick one on the lane if the paperwork differs."
            : 'This lane has no document checklist, and none matches its mode. Jobs on it will have no document control until you choose or create one (Master data > Document checklists).';
    }

    public function destroy(TradeLane $tradeLane): RedirectResponse
    {
        $this->authorize('trade_lanes.delete');

        if ($tradeLane->jobs()->exists()) {
            return back()->with('error', 'This lane is in use on existing jobs. Deactivate it instead of deleting it.');
        }

        $tradeLane->delete();

        return redirect()->route('trade-lanes.index')->with('success', 'Trade lane deleted.');
    }

    private function validated(Request $request, ?TradeLane $lane = null): array
    {
        $unique = 'unique:trade_lanes,code' . ($lane ? ",{$lane->id}" : '');

        return $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'code' => ['nullable', 'string', 'max:40', $unique],
            'origin_country_id' => ['nullable', 'exists:countries,id'],
            'origin_port_id' => ['nullable', 'exists:ports,id'],
            'destination_country_id' => ['nullable', 'exists:countries,id'],
            'destination_port_id' => ['nullable', 'exists:ports,id'],
            'operation_type' => ['required', 'in:road,rail,sea,air'],
            'shipment_type' => ['required', 'in:export,import,both,domestic'],
            'milestone_template_id' => ['nullable', 'exists:milestone_templates,id'],
            'document_checklist_template_id' => ['nullable', 'exists:document_checklist_templates,id'],
            'default_incoterm_id' => ['nullable', 'exists:incoterms,id'],
            'transit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'is_active' => ['nullable', 'boolean'],
        ]) + ['is_active' => $request->boolean('is_active')];
    }

    /** @return array{id: int, label: string, name: string, mode: string} */
    private function option(TradeLane $lane): array
    {
        return ['id' => $lane->id, 'label' => $lane->name, 'name' => $lane->name, 'mode' => $lane->operation_type];
    }

    private function formData(): array
    {
        return [
            'countries' => Country::orderByDesc('is_active')->orderBy('name')->get(),
            'ports' => Port::where('is_active', true)->orderBy('name')->get(),
            'templates' => MilestoneTemplate::where('is_active', true)->withCount('items')->orderBy('name')->get(),
            'checklists' => DocumentChecklistTemplate::where('is_active', true)->orderBy('name')->get(),
            'incoterms' => Incoterm::where('is_active', true)->orderBy('code')->get(),
            'modes' => Job::OPERATION_TYPES,
        ];
    }
}
