<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobMilestone extends Model
{
    use RecordsActivity;

    protected static function booted(): void
    {
        // Keep the vehicle's "latest milestone date" current; the dashboard and bell read it instead of scanning milestones.
        $refresh = fn (self $m) => \Illuminate\Support\Facades\DB::table('job_vehicles')->where('id', $m->job_vehicle_id)->update([
            'last_milestone_on' => \Illuminate\Support\Facades\DB::raw('(select max(m.actual_date) from job_milestones m where m.job_vehicle_id = job_vehicles.id and m.is_completed = 1)'),
        ]);
        static::saved($refresh);
        static::deleted($refresh);
    }

    protected $fillable = [
        'job_id', 'job_vehicle_id', 'milestone_template_item_id', 'sequence', 'code', 'name',
        'planned_date', 'actual_date', 'actual_time', 'reference_no', 'location_id',
        'is_completed', 'remarks', 'updated_by', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'planned_date' => 'date',
            'actual_date' => 'date',
            'is_completed' => 'boolean',
            'completed_at' => 'datetime',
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

    public function templateItem(): BelongsTo
    {
        return $this->belongsTo(MilestoneTemplateItem::class, 'milestone_template_item_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function history(): HasMany
    {
        return $this->hasMany(JobMilestoneHistory::class)->latest();
    }

    public function auditDescription(): ?string
    {
        return $this->name;
    }

    /** True when the milestone is late against its planned date. */
    public function isOverdue(): bool
    {
        return ! $this->is_completed
            && $this->planned_date !== null
            && $this->planned_date->isPast();
    }

    /** True when the step was recorded in the system after it had already happened, so its plan was made afterwards. */
    public function enteredAfterTheFact(): bool
    {
        return $this->actual_date !== null && $this->created_at !== null
            && $this->created_at->copy()->startOfDay()->gt($this->actual_date);
    }

    /** Days late (+) or early (−) against the plan; null when there is no fair plan to measure against. */
    public function delayDays(): ?int
    {
        if (! $this->planned_date || ! $this->actual_date || $this->enteredAfterTheFact()) {
            return null;
        }

        return (int) $this->planned_date->diffInDays($this->actual_date, false);
    }
}
