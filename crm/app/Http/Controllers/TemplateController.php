<?php

namespace App\Http\Controllers;

use App\Models\DocumentChecklistItem;
use App\Models\DocumentChecklistTemplate;
use App\Models\DocumentType;
use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\MilestoneTemplate;
use App\Models\MilestoneTemplateItem;
use App\Models\TradeLane;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Editors for the two templates a trade lane points at: the milestone chain a
 * vehicle moves through, and the document checklist a job is held to. Both are
 * edited as a header plus an ordered list of rows, so a new lane needs no code.
 */
class TemplateController extends Controller
{
    private const SHIPMENT_TYPES = ['export', 'import', 'both', 'domestic'];

    public function index(): View
    {
        $this->authorize('trade_lanes.view');

        return view('templates.index', [
            'milestones' => MilestoneTemplate::withCount(['items'])->orderBy('operation_type')->orderBy('name')->get(),
            'checklists' => DocumentChecklistTemplate::query()->orderBy('name')->get()
                ->each(fn ($t) => $t->items_count = DocumentChecklistItem::where('document_checklist_template_id', $t->id)->count()),
            'laneUse' => [
                'milestone' => TradeLane::selectRaw('milestone_template_id, count(*) c')->whereNotNull('milestone_template_id')->groupBy('milestone_template_id')->pluck('c', 'milestone_template_id'),
                'checklist' => TradeLane::selectRaw('document_checklist_template_id, count(*) c')->whereNotNull('document_checklist_template_id')->groupBy('document_checklist_template_id')->pluck('c', 'document_checklist_template_id'),
            ],
        ]);
    }

    // ---- Milestone templates -------------------------------------------------

    public function createMilestone(): View
    {
        $this->authorize('trade_lanes.create');

        return view('templates.milestone', [
            'template' => new MilestoneTemplate(['is_active' => true, 'shipment_type' => 'both', 'operation_type' => 'road']),
            'items' => collect(),
            'modes' => Job::OPERATION_TYPES,
        ]);
    }

    public function editMilestone(MilestoneTemplate $template): View
    {
        $this->authorize('trade_lanes.edit');

        return view('templates.milestone', [
            'template' => $template,
            'items' => $template->items,
            'modes' => Job::OPERATION_TYPES,
            'usedItemIds' => JobMilestone::whereIn('milestone_template_item_id', $template->items->pluck('id'))
                ->distinct()->pluck('milestone_template_item_id')->all(),
        ]);
    }

    public function storeMilestone(Request $request): RedirectResponse
    {
        $this->authorize('trade_lanes.create');

        $template = DB::transaction(function () use ($request) {
            $template = MilestoneTemplate::create($this->milestoneHeader($request));
            $this->syncMilestoneItems($template, $request);

            return $template;
        });

        return redirect()->route('templates.milestones.edit', $template)->with('success', "Milestone chain '{$template->name}' created.");
    }

    public function updateMilestone(Request $request, MilestoneTemplate $template): RedirectResponse
    {
        $this->authorize('trade_lanes.edit');

        DB::transaction(function () use ($request, $template) {
            $template->update($this->milestoneHeader($request));
            $this->syncMilestoneItems($template, $request);
        });

        return redirect()->route('templates.milestones.edit', $template)->with('success', 'Milestone chain saved.');
    }

    public function destroyMilestone(MilestoneTemplate $template): RedirectResponse
    {
        $this->authorize('trade_lanes.delete');

        if (TradeLane::where('milestone_template_id', $template->id)->exists()) {
            return back()->with('error', 'This chain is used by a trade lane. Point the lane at another chain first.');
        }

        $template->delete();

        return redirect()->route('templates.index')->with('success', 'Milestone chain deleted.');
    }

    private function milestoneHeader(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:191',
            'operation_type' => 'required|in:' . implode(',', array_keys(Job::OPERATION_TYPES)),
            'shipment_type' => 'required|in:' . implode(',', self::SHIPMENT_TYPES),
            'description' => 'nullable|string|max:1000',
        ]);

        $data['is_default'] = $request->boolean('is_default');
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    /**
     * Rows are kept in the order submitted. Existing rows are updated in place so
     * vehicles already moving keep their link; a row a vehicle has reached cannot be removed.
     */
    private function syncMilestoneItems(MilestoneTemplate $template, Request $request): void
    {
        $rows = collect($request->input('items', []))
            ->filter(fn ($row) => filled($row['name'] ?? null))
            ->values();

        $request->validate([
            'items.*.name' => 'nullable|string|max:191',
            'items.*.code' => 'nullable|string|max:40',
            'items.*.reference_label' => 'nullable|string|max:191',
            'items.*.alert_after_hours' => 'nullable|integer|min:0|max:65000',
            'items.*.planned_offset_days' => 'nullable|integer|min:0|max:3650',
        ]);

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'A milestone chain needs at least one milestone.']);
        }

        if ($rows->where('is_detention_start', '1')->count() > 1 || $rows->where('is_detention_end', '1')->count() > 1) {
            throw ValidationException::withMessages(['items' => 'Only one milestone can start the detention clock and only one can end it.']);
        }

        $existing = $template->items()->get()->keyBy('id');
        $keep = $rows->pluck('id')->filter()->map(fn ($id) => (int) $id);

        $blocked = $existing->except($keep->all())
            ->filter(fn ($item) => JobMilestone::where('milestone_template_item_id', $item->id)->exists());

        if ($blocked->isNotEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Vehicles have already reached: ' . $blocked->pluck('name')->implode(', ') . '. Those milestones cannot be removed.',
            ]);
        }

        // Park every row on a high sequence first so re-ordering never trips the unique (template, sequence) key.
        $template->items()->increment('sequence', 1000);
        $template->items()->whereNotIn('id', $keep->all())->delete();

        foreach ($rows as $index => $row) {
            $attributes = [
                'sequence' => $index + 1,
                'code' => filled($row['code'] ?? null) ? \Illuminate\Support\Str::slug($row['code'], '_') : \Illuminate\Support\Str::slug($row['name'], '_'),
                'name' => $row['name'],
                'captures_time' => ! empty($row['captures_time']),
                'captures_reference' => ! empty($row['captures_reference']),
                'reference_label' => $row['reference_label'] ?? null,
                'is_mandatory' => ! empty($row['is_mandatory']),
                'alert_after_hours' => filled($row['alert_after_hours'] ?? null) ? (int) $row['alert_after_hours'] : null,
                'planned_offset_days' => filled($row['planned_offset_days'] ?? null) ? (int) $row['planned_offset_days'] : null,
                'is_detention_start' => ! empty($row['is_detention_start']),
                'is_detention_end' => ! empty($row['is_detention_end']),
            ];

            if (! empty($row['id']) && $existing->has((int) $row['id'])) {
                $existing[(int) $row['id']]->update($attributes);
            } else {
                $template->items()->create($attributes);
            }
        }
    }

    // ---- Document checklist templates ---------------------------------------

    public function createChecklist(): View
    {
        $this->authorize('trade_lanes.create');

        return view('templates.checklist', $this->checklistData(new DocumentChecklistTemplate(['is_active' => true, 'shipment_type' => 'both'])));
    }

    public function editChecklist(DocumentChecklistTemplate $template): View
    {
        $this->authorize('trade_lanes.edit');

        return view('templates.checklist', $this->checklistData($template));
    }

    public function storeChecklist(Request $request): RedirectResponse
    {
        $this->authorize('trade_lanes.create');

        $template = DB::transaction(function () use ($request) {
            $template = DocumentChecklistTemplate::create($this->checklistHeader($request));
            $this->syncChecklistItems($template, $request);

            return $template;
        });

        return redirect()->route('templates.checklists.edit', $template)->with('success', "Checklist '{$template->name}' created.");
    }

    public function updateChecklist(Request $request, DocumentChecklistTemplate $template): RedirectResponse
    {
        $this->authorize('trade_lanes.edit');

        DB::transaction(function () use ($request, $template) {
            $template->update($this->checklistHeader($request));
            $this->syncChecklistItems($template, $request);
        });

        return redirect()->route('templates.checklists.edit', $template)->with('success', 'Checklist saved.');
    }

    public function destroyChecklist(DocumentChecklistTemplate $template): RedirectResponse
    {
        $this->authorize('trade_lanes.delete');

        if (TradeLane::where('document_checklist_template_id', $template->id)->exists()) {
            return back()->with('error', 'This checklist is used by a trade lane. Point the lane at another checklist first.');
        }

        $template->delete();

        return redirect()->route('templates.index')->with('success', 'Checklist deleted.');
    }

    private function checklistData(DocumentChecklistTemplate $template): array
    {
        return [
            'template' => $template,
            'items' => $template->exists
                ? DocumentChecklistItem::with('documentType')->where('document_checklist_template_id', $template->id)->orderBy('sort_order')->get()
                : collect(),
            'documentTypes' => DocumentType::where('is_active', true)->orderBy('name')->get(),
            'modes' => Job::OPERATION_TYPES,
        ];
    }

    private function checklistHeader(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:191',
            'operation_type' => 'nullable|in:' . implode(',', array_keys(Job::OPERATION_TYPES)),
            'shipment_type' => 'required|in:' . implode(',', self::SHIPMENT_TYPES),
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    private function syncChecklistItems(DocumentChecklistTemplate $template, Request $request): void
    {
        $rows = collect($request->input('items', []))
            ->filter(fn ($row) => filled($row['document_type_id'] ?? null))
            ->unique('document_type_id')
            ->values();

        $request->validate(['items.*.document_type_id' => 'nullable|exists:document_types,id']);

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'A checklist needs at least one document.']);
        }

        DocumentChecklistItem::where('document_checklist_template_id', $template->id)->delete();

        foreach ($rows as $index => $row) {
            DocumentChecklistItem::create([
                'document_checklist_template_id' => $template->id,
                'document_type_id' => (int) $row['document_type_id'],
                'is_mandatory' => ! empty($row['is_mandatory']),
                'blocks_billing' => ! empty($row['blocks_billing']),
                'sort_order' => $index + 1,
            ]);
        }
    }
}
