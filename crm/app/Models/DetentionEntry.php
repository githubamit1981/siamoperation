<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetentionEntry extends Model
{
    use RecordsActivity;

    /** Recalculation rewrites these constantly; only the outcome is audited. */
    protected array $auditExclude = ['calculated_at'];

    protected $fillable = [
        'job_id', 'job_vehicle_id',
        'clock_start_date', 'clock_end_date', 'clock_start_code', 'clock_end_code', 'total_days',
        'payable_rule_id', 'payable_free_days', 'payable_chargeable_days',
        'payable_slab1_days', 'payable_slab1_rate', 'payable_slab1_amount',
        'payable_slab2_days', 'payable_slab2_rate', 'payable_slab2_amount', 'payable_total',
        'billable_rule_id', 'billable_free_days', 'billable_chargeable_days',
        'billable_slab1_days', 'billable_slab1_rate', 'billable_slab1_amount',
        'billable_slab2_days', 'billable_slab2_rate', 'billable_slab2_amount', 'billable_total',
        'detention_margin', 'detention_margin_percent',
        'is_overridden', 'override_reason', 'approved_by', 'approved_at', 'calculated_at',
    ];

    protected function casts(): array
    {
        return [
            'clock_start_date' => 'date',
            'clock_end_date' => 'date',
            'payable_slab1_rate' => 'decimal:4',
            'payable_slab1_amount' => 'decimal:4',
            'payable_slab2_rate' => 'decimal:4',
            'payable_slab2_amount' => 'decimal:4',
            'payable_total' => 'decimal:4',
            'billable_slab1_rate' => 'decimal:4',
            'billable_slab1_amount' => 'decimal:4',
            'billable_slab2_rate' => 'decimal:4',
            'billable_slab2_amount' => 'decimal:4',
            'billable_total' => 'decimal:4',
            'detention_margin' => 'decimal:4',
            'detention_margin_percent' => 'decimal:4',
            'is_overridden' => 'boolean',
            'approved_at' => 'datetime',
            'calculated_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function jobVehicle(): BelongsTo
    {
        return $this->belongsTo(JobVehicle::class);
    }

    public function payableRule(): BelongsTo
    {
        return $this->belongsTo(DetentionRule::class, 'payable_rule_id');
    }

    public function billableRule(): BelongsTo
    {
        return $this->belongsTo(DetentionRule::class, 'billable_rule_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function auditDescription(): ?string
    {
        return $this->jobVehicle?->vehicle_no;
    }
}
