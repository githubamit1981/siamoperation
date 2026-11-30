<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MilestoneTemplateItem extends Model
{
    protected $fillable = [
        'milestone_template_id', 'sequence', 'code', 'name', 'captures_time',
        'captures_reference', 'reference_label', 'is_mandatory', 'alert_after_hours',
        'planned_offset_days', 'is_detention_start', 'is_detention_end',
    ];

    protected function casts(): array
    {
        return [
            'captures_time' => 'boolean',
            'captures_reference' => 'boolean',
            'is_mandatory' => 'boolean',
            'is_detention_start' => 'boolean',
            'is_detention_end' => 'boolean',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MilestoneTemplate::class, 'milestone_template_id');
    }
}
