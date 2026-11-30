<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class JobVehicle extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    /**
     * Every status but delivered and cancelled. Queries use this list (IN) rather than NOT IN, so the index on status
     * reads only the units still moving instead of every unit ever booked.
     */
    public const MOVING_STATUSES = ['planned', 'placed', 'loaded', 'in_transit', 'at_border'];

    protected $fillable = [
        'job_id', 'vehicle_id', 'vehicle_no', 'transhipment_vehicle_no', 'vehicle_type_id',
        'vehicle_size', 'transporter_id', 'driver_id', 'driver_name', 'driver_mobile',
        'driver_licence_no', 'rc_book_no', 'owner_pan', 'weight', 'weight_type', 'no_of_packages',
        'lr_no', 'lr_date', 'cn_no', 'cn_date', 'way_bill_no', 'way_bill_valid_until',
        'pod_received_by', 'pod_received_at', 'pod_condition', 'pod_note', 'pod_recorded_by', 'seal_no', 'unit_ref', 'equipment_out_on', 'equipment_in_on', 'depot_name',
        'kt_entry_serial_no', 'loading_point_id', 'delivery_point_id', 'status', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'lr_date' => 'date',
            'cn_date' => 'date',
            'way_bill_valid_until' => 'date',
            'pod_received_at' => 'datetime',
            'last_milestone_on' => 'date',
            'equipment_out_on' => 'date',
            'equipment_in_on' => 'date',
            'weight' => 'decimal:4',
        ];
    }

    /** The day this container went out: the date entered on it, or on a sea export the empty pick-up milestone. */
    public function equipmentOutDate(): ?\Illuminate\Support\Carbon
    {
        return $this->equipment_out_on ?? $this->sea_export_milestone(['empty_pickup']);
    }

    /** The day this container came back: the date entered on it, or on a sea export its gate-in milestone at the port. */
    public function equipmentInDate(): ?\Illuminate\Support\Carbon
    {
        return $this->equipment_in_on ?? $this->sea_export_milestone(['cfs_gate_in']);
    }

    private function sea_export_milestone(array $codes): ?\Illuminate\Support\Carbon
    {
        $job = $this->job;

        return $job && $job->operation_type === 'sea' && $job->shipment_type === 'export' ? \App\Support\MilestoneFacts::date($job, $codes, $this->id) : null;
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    public function transporter(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'transporter_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function loadingPoint(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'loading_point_id');
    }

    public function deliveryPoint(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'delivery_point_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(JobMilestone::class)->orderBy('sequence');
    }

    public function detention(): HasOne
    {
        return $this->hasOne(DetentionEntry::class);
    }

    /** The active consignment note carries this vehicle's customer demurrage terms. */
    public function lrRegister(): HasOne
    {
        return $this->hasOne(LrRegister::class, 'job_vehicle_id')->where('status', 'used');
    }

    public function parkingEntries(): HasMany
    {
        return $this->hasMany(ParkingEntry::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ExpenseEntry::class);
    }

    /** Registration that actually crosses the border, when the load is transhipped. */
    public function displayVehicleNo(): string
    {
        return $this->transhipment_vehicle_no
            ? "{$this->vehicle_no} / {$this->transhipment_vehicle_no}"
            : $this->vehicle_no;
    }

    /** Vehicles still on the road: not delivered, not cancelled. */
    public function scopeMoving($query)
    {
        return $query->whereIn('job_vehicles.status', self::MOVING_STATUSES);
    }

    /**
     * Moving vehicles whose latest recorded milestone is `$days` or more days old. Done in SQL so a dashboard
     * or bell over tens of thousands of vehicles never loads them all into memory.
     */
    public function scopeStuckFor($query, int $days)
    {
        return $query->moving()->where('job_vehicles.last_milestone_on', '<=', now()->subDays($days)->toDateString());
    }

    /**
     * Vehicles whose detention clock has started but not ended: a start milestone (the one the template flags, or
     * Kalitala entry) with a date, and no end milestone (flagged, or unloading) with a date.
     */
    public function scopeDetentionRunning($query)
    {
        // A vehicle has "reached" a clock point when it has a dated milestone with that code or one the template flags.
        $reached = function (string $flag, string $code, ?array $among = null) {
            $base = fn () => \Illuminate\Support\Facades\DB::table('job_milestones as m')->whereNotNull('m.actual_date')
                ->when($among !== null, fn ($q) => $q->whereIn('m.job_vehicle_id', $among))
                ->when($among === null, fn ($q) => $q->join('job_vehicles as v', 'v.id', '=', 'm.job_vehicle_id')->whereIn('v.status', self::MOVING_STATUSES));

            return $base()->where('m.code', $code)->pluck('m.job_vehicle_id')
                ->merge($base()->join('milestone_template_items as i', 'i.id', '=', 'm.milestone_template_item_id')->where("i.{$flag}", 1)->pluck('m.job_vehicle_id'))
                ->unique()->values();
        };

        // Two indexed look-ups on the milestone table, then the set difference: far cheaper than a correlated
        // NOT EXISTS per vehicle when there are a hundred thousand of them.
        $started = $reached('is_detention_start', 'kt_entry');
        $ended = $started->isEmpty() ? collect() : $started->chunk(2000)->flatMap(fn ($chunk) => $reached('is_detention_end', 'unloading', $chunk->all()))->unique();

        return $query->moving()->whereIn('job_vehicles.id', $started->diff($ended)->values()->all());
    }

    public function currentMilestone(): ?JobMilestone
    {
        return $this->milestones->where('is_completed', true)->last();
    }

    /** Sequence number of the furthest step this vehicle has recorded, or null if none. */
    public function reachedSequence(): ?int
    {
        $reached = $this->milestones->where('is_completed', true)->max('sequence');

        return $reached === null ? null : (int) $reached;
    }

    /**
     * The step after the furthest one reached. A step nobody recorded on the way
     * past is skipped, not pending, so a delivered truck has no next step.
     */
    public function nextMilestone(): ?JobMilestone
    {
        $reached = $this->reachedSequence();

        return $this->milestones->first(
            fn ($m) => ! $m->is_completed && ($reached === null || $m->sequence > $reached)
        );
    }

    /** True when a later step is recorded but this one never was. */
    public function isSkipped(JobMilestone $milestone): bool
    {
        $reached = $this->reachedSequence();

        return ! $milestone->is_completed && $reached !== null && $milestone->sequence < $reached;
    }

    public function progressPercent(): int
    {
        $total = $this->milestones->count();

        if ($total === 0) {
            return 0;
        }

        return (int) round($this->milestones->where('is_completed', true)->count() / $total * 100);
    }

    /** Days parked at the current milestone, for stuck-vehicle alerts. */
    public function daysAtCurrentMilestone(): ?int
    {
        $current = $this->currentMilestone();

        if (! $current || ! $current->actual_date) {
            return null;
        }

        return (int) $current->actual_date->diffInDays(now());
    }
}
