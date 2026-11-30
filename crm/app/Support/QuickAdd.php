<?php

namespace App\Support;

use App\Models\Country;
use App\Models\MilestoneTemplate;
use App\Models\Port;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The reference lists behind the "+" add dialogs (jobs._quick-add) on the job, LR and quotation forms. Each list is only
 * loaded for someone who may add the kind of record that needs it.
 */
class QuickAdd
{
    /** @return array{quickCountries: Collection, quickTemplates: Collection, quickPorts: Collection} */
    public static function lists(User $user): array
    {
        $lanes = $user->can('trade_lanes.create');

        return [
            'quickCountries' => $lanes || $user->can('masters_parties.create') || $user->can('masters_operations.create')
                ? Country::orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'iso2'])
                : collect(),
            'quickTemplates' => $lanes
                ? MilestoneTemplate::where('is_active', true)->orderBy('name')->get(['id', 'name', 'operation_type'])
                : collect(),
            'quickPorts' => $lanes
                ? Port::where('is_active', true)->orderBy('name')->get(['id', 'name'])
                : collect(),
        ];
    }
}
