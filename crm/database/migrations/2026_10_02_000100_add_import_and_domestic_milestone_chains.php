<?php

use App\Models\MilestoneTemplate;
use App\Models\MilestoneTemplateItem;
use Database\Seeders\OperationsConfigSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Rail import, rail domestic, sea import and air import jobs had no milestone chain, so their units could not be
 * tracked. Adds the starter chains, but only where no template of that name exists: a chain already set up or
 * edited on the Templates screen is never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (OperationsConfigSeeder::moreModeTemplates() as $definition) {
            if (MilestoneTemplate::where('name', $definition['name'])->exists()) {
                continue;
            }

            $template = MilestoneTemplate::create([
                'name' => $definition['name'],
                'operation_type' => $definition['operation_type'],
                'shipment_type' => $definition['shipment_type'],
                'description' => $definition['description'] ?? null,
                // Only the default when no other chain already serves this mode and direction.
                'is_default' => ! MilestoneTemplate::where('operation_type', $definition['operation_type'])
                    ->whereIn('shipment_type', [$definition['shipment_type'], 'both'])->where('is_default', true)->exists(),
                'is_active' => true,
            ]);

            foreach ($definition['items'] as $index => $item) {
                MilestoneTemplateItem::create([
                    'milestone_template_id' => $template->id,
                    'sequence' => $index + 1,
                    'code' => $item['code'],
                    'name' => $item['name'],
                    'captures_time' => $item['time'] ?? false,
                    'captures_reference' => isset($item['reference']),
                    'reference_label' => $item['reference'] ?? null,
                    'is_mandatory' => $item['mandatory'] ?? true,
                    'alert_after_hours' => $item['alert_hours'] ?? null,
                    'planned_offset_days' => $item['offset'] ?? null,
                    'is_detention_start' => $item['detention_start'] ?? false,
                    'is_detention_end' => $item['detention_end'] ?? false,
                ]);
            }
        }
    }

    public function down(): void
    {
        $names = array_column(OperationsConfigSeeder::moreModeTemplates(), 'name');

        // A chain already applied to units is kept: removing it would orphan their milestones.
        MilestoneTemplate::whereIn('name', $names)->get()
            ->reject(fn ($t) => \App\Models\JobMilestone::whereIn('milestone_template_item_id', $t->items()->select('id'))->exists())
            ->each(function ($t) {
                $t->items()->delete();
                $t->delete();
            });
    }
};
