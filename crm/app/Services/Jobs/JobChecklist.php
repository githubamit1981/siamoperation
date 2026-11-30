<?php

namespace App\Services\Jobs;

use App\Models\DocumentChecklistItem;
use App\Models\DocumentChecklistTemplate;
use App\Models\DocumentType;
use App\Models\Job;
use Illuminate\Support\Collection;

/**
 * The documents a job is expected to collect (`F-DOC-03`), and how far along it is.
 *
 * The checklist comes from the job's trade lane, or failing that the best-matching active template for its
 * mode and direction. A document counts as done when its original or a copy has been marked received, sent or
 * acknowledged, or a file of that type has been uploaded. Percent complete looks at the mandatory items only.
 */
class JobChecklist
{
    public function templateFor(Job $job): ?DocumentChecklistTemplate
    {
        $job->loadMissing('tradeLane.documentChecklistTemplate');

        $fromLane = $job->tradeLane?->documentChecklistTemplate;

        if ($fromLane && $fromLane->is_active) {
            return $fromLane;
        }

        return DocumentChecklistTemplate::query()
            ->where('is_active', true)
            ->whereIn('shipment_type', [$job->shipment_type, 'both'])
            ->where(fn ($q) => $q->where('operation_type', $job->operation_type)->orWhereNull('operation_type'))
            // A mode-specific list beats a generic one, and an exact direction beats "both".
            ->orderByRaw('CASE WHEN operation_type IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw("CASE WHEN shipment_type = 'both' THEN 1 ELSE 0 END")
            ->orderBy('id')
            ->first();
    }

    /**
     * @return array{template: ?DocumentChecklistTemplate, items: Collection<int, array{type: DocumentType, mandatory: bool, blocks_billing: bool, state: string, done: bool}>, done: int, total: int, percent: int, missing_mandatory: Collection}
     */
    public function forJob(Job $job): array
    {
        $template = $this->templateFor($job);

        if (! $template) {
            return ['template' => null, 'items' => collect(), 'done' => 0, 'total' => 0, 'percent' => 100, 'missing_mandatory' => collect()];
        }

        $job->loadMissing(['documentSubmissions', 'documents']);

        $items = DocumentChecklistItem::with('documentType')
            ->where('document_checklist_template_id', $template->id)
            ->orderBy('sort_order')
            ->get()
            ->filter(fn ($item) => $item->documentType && $item->documentType->is_active)
            ->map(function (DocumentChecklistItem $item) use ($job) {
                $submission = $job->documentSubmissions
                    ->where('document_type_id', $item->document_type_id)
                    ->first(fn ($s) => in_array($s->state, ['received', 'sent', 'acknowledged'], true));
                $uploaded = $job->documents->where('document_type_id', $item->document_type_id)->isNotEmpty();

                return [
                    'type' => $item->documentType,
                    'mandatory' => (bool) $item->is_mandatory,
                    'blocks_billing' => (bool) $item->blocks_billing,
                    'state' => $submission ? 'received' : ($uploaded ? 'uploaded' : 'missing'),
                    'done' => $submission !== null || $uploaded,
                ];
            })
            ->values();

        $mandatory = $items->where('mandatory', true);
        $done = $mandatory->where('done', true)->count();
        $total = $mandatory->count();

        return [
            'template' => $template,
            'items' => $items,
            'done' => $done,
            'total' => $total,
            'percent' => $total > 0 ? (int) round($done / $total * 100) : 100,
            'missing_mandatory' => $mandatory->where('done', false)->pluck('type')->values(),
        ];
    }

    /** Document types this job's checklist says must be in hand before it can be billed. */
    public function blockingTypes(Job $job): Collection
    {
        $template = $this->templateFor($job);

        if (! $template) {
            return collect();
        }

        return DocumentChecklistItem::with('documentType')
            ->where('document_checklist_template_id', $template->id)
            ->where('blocks_billing', true)
            ->get()
            ->pluck('documentType')
            ->filter(fn ($type) => $type && $type->is_active)
            ->values();
    }
}
