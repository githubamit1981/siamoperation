<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Job extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    public const OPERATION_TYPES = ['road' => 'By Road', 'rail' => 'By Rail', 'sea' => 'By Sea', 'air' => 'By Air'];

    /** A sea shipment's load: a full container of one shipper, or a part load in a shared container. */
    public const LOAD_TYPES = ['fcl' => 'FCL (full container)', 'lcl' => 'LCL (part load)'];

    /** Who pays the ocean freight: the shipper at origin, or the consignee at destination. */
    public const FREIGHT_TERMS = ['prepaid' => 'Freight prepaid', 'collect' => 'Freight collect'];

    public const STATUSES = [
        'draft' => 'Draft',
        'confirmed' => 'Confirmed',
        'in_transit' => 'In Transit',
        'under_clearance' => 'Under Clearance',
        'delivered' => 'Delivered',
        'docs_pending' => 'Docs Pending',
        'billing_pending' => 'Billing Pending',
        'billed' => 'Billed',
        'closed' => 'Closed',
        'cancelled' => 'Cancelled',
    ];

    protected static function booted(): void
    {
        // The running number of the job number (SLRE2627/0012 -> 12), kept for a fast "find job 12" search.
        static::saving(function (Job $job) {
            if ($job->isDirty('job_no')) {
                $tail = str_contains((string) $job->job_no, '/') ? substr(strrchr((string) $job->job_no, '/'), 1) : null;
                $job->job_seq = $tail !== null && ctype_digit($tail) ? (int) $tail : null;
            }
        });
    }

    public const OPEN_STATUSES = [
        'draft', 'confirmed', 'in_transit', 'under_clearance',
        'delivered', 'docs_pending', 'billing_pending',
    ];

    protected $fillable = [
        'job_no', 'job_date', 'financial_year_id', 'billing_entity_id', 'quotation_id',
        'shipment_type', 'operation_type', 'customer_id', 'consignee_id', 'billing_to_customer_id',
        'project_id', 'customer_order_no', 'work_order_no', 'work_order_date', 'supplier_name',
        'trade_lane_id', 'milestone_template_id', 'incoterm_id',
        'cargo_id', 'item_details', 'hsn_sac_code_id', 'gross_weight', 'net_weight', 'weight_type',
        'no_of_packages', 'packing_type', 'volume',
        'invoice_value', 'fob_value', 'currency_id', 'exchange_rate',
        'lc_number', 'lc_date', 'po_number', 'bank_cn_number', 'bank_cn_date',
        'loading_point_id', 'delivery_point_id', 'transhipment_point_id',
        'port_of_loading_id', 'port_of_discharge_id', 'place_of_delivery_id', 'has_transhipment',
        'transporter_id', 'no_of_vehicles', 'carrier_name', 'vessel_name', 'voyage_no',
        'hbl_awb_cn_no', 'hbl_awb_cn_date', 'mawb_no', 'coloader_id', 'agent_id',
        'rake_no', 'wagon_no', 'container_no', 'container_type',
        'load_type', 'freight_terms', 'booking_no', 'booking_on', 'booking_valid_until', 'equipment_requested', 'empty_depot', 'si_cut_off_on', 'vgm_cut_off_on', 'si_sent_on',
        'sb_no', 'sb_date', 'be_no', 'be_date', 'leo_date', 'leo_time', 'export_date',
        'etd', 'eta', 'cut_off_on', 'delay_notified_for', 'shipping_line_id', 'master_shipment_id', 'parent_job_id', 'leg_label', 'bl_type', 'bl_status', 'bl_issued_on', 'bl_released_on', 'bl_surrendered_on', 'bl_released_by', 'bl_hold_override_reason', 'is_dangerous', 'imo_class', 'un_number', 'is_reefer', 'reefer_temp_c', 'licence_id', 'forwarding_note_on', 'gate_in_on', 'stuffing_on', 'vgm_no', 'vgm_weight', 'vgm_on', 'shipped_on_board_on', 'igm_no', 'igm_date', 'discharge_on', 'duty_amount', 'duty_paid_on',
        'examination_on', 'out_of_charge_on', 'do_no', 'do_date', 'cfs_name', 'cfs_in_on', 'cfs_out_on', 'port_free_days', 'demurrage_per_day', 'equipment_free_days', 'equipment_rate_per_day', 'credit_override_reason', 'credit_override_by', 'credit_override_at',
        'fumigation_required', 'phyto_required', 'coo_required',
        'status', 'remarks', 'created_by', 'closed_at', 'closed_by',
    ];

    protected function casts(): array
    {
        return [
            'job_date' => 'date',
            'is_dangerous' => 'boolean', 'is_reefer' => 'boolean', 'reefer_temp_c' => 'decimal:1',
            'forwarding_note_on' => 'date', 'gate_in_on' => 'date', 'stuffing_on' => 'date', 'vgm_on' => 'date', 'shipped_on_board_on' => 'date', 'vgm_weight' => 'decimal:3',
            'bl_issued_on' => 'date', 'bl_released_on' => 'date', 'bl_surrendered_on' => 'date',
            'work_order_date' => 'date',
            'lc_date' => 'date',
            'bank_cn_date' => 'date',
            'hbl_awb_cn_date' => 'date',
            'sb_date' => 'date',
            'be_date' => 'date',
            'leo_date' => 'date',
            'export_date' => 'date',
            'etd' => 'date',
            'eta' => 'date',
            'cut_off_on' => 'date',
            'si_cut_off_on' => 'date', 'vgm_cut_off_on' => 'date', 'si_sent_on' => 'date', 'booking_on' => 'date', 'booking_valid_until' => 'date',
            'delay_notified_for' => 'date',
            'igm_date' => 'date', 'discharge_on' => 'date', 'duty_paid_on' => 'date', 'examination_on' => 'date', 'out_of_charge_on' => 'date',
            'do_date' => 'date', 'cfs_in_on' => 'date', 'cfs_out_on' => 'date', 'duty_amount' => 'decimal:4', 'demurrage_per_day' => 'decimal:4',
            'credit_override_at' => 'datetime',
            'closed_at' => 'datetime',
            'gross_weight' => 'decimal:4',
            'net_weight' => 'decimal:4',
            'volume' => 'decimal:4',
            'invoice_value' => 'decimal:4',
            'fob_value' => 'decimal:4',
            'exchange_rate' => 'decimal:6',
            'has_transhipment' => 'boolean',
            'fumigation_required' => 'boolean',
            'phyto_required' => 'boolean',
            'coo_required' => 'boolean',
        ];
    }

    /**
     * Restricts the query to the operation types the user is scoped to.
     * Applied at the query level so a Road user cannot reach Sea/Air/Rail
     * data by editing a URL or an export filter.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (! $user || ! $user->isOperationScoped()) {
            return $query;
        }

        return $query->whereIn('operation_type', $user->allowedOperationTypes());
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function consignee(): BelongsTo
    {
        return $this->belongsTo(Consignee::class);
    }

    public function billingToCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'billing_to_customer_id');
    }

    public function billingEntity(): BelongsTo
    {
        return $this->belongsTo(BillingEntity::class);
    }

    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function tradeLane(): BelongsTo
    {
        return $this->belongsTo(TradeLane::class);
    }

    /** The approved quotation this job was converted from, if any. */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function milestoneTemplate(): BelongsTo
    {
        return $this->belongsTo(MilestoneTemplate::class);
    }

    public function incoterm(): BelongsTo
    {
        return $this->belongsTo(Incoterm::class);
    }

    public function cargo(): BelongsTo
    {
        return $this->belongsTo(Cargo::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function transporter(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'transporter_id');
    }

    public function parentJob(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_job_id');
    }

    public function legs(): HasMany
    {
        return $this->hasMany(self::class, 'parent_job_id');
    }

    public function licence(): BelongsTo
    {
        return $this->belongsTo(Licence::class);
    }

    public function insurances(): HasMany
    {
        return $this->hasMany(CargoInsurance::class)->orderBy('id');
    }

    public function master(): BelongsTo
    {
        return $this->belongsTo(MasterShipment::class, 'master_shipment_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function coloader(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'coloader_id');
    }

    public function loadingPoint(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'loading_point_id');
    }

    public function deliveryPoint(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'delivery_point_id');
    }

    public function transhipmentPoint(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'transhipment_point_id');
    }

    public function portOfLoading(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'port_of_loading_id');
    }

    public function portOfDischarge(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'port_of_discharge_id');
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bl_released_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(JobVehicle::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(JobMilestone::class);
    }

    public function jobInvoices(): HasMany
    {
        return $this->hasMany(JobInvoice::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(JobStatusHistory::class)->latest();
    }

    public function notes(): HasMany
    {
        return $this->hasMany(JobNote::class)->latest();
    }

    /** Sell rates Admin changed and extra sell charges Admin added (JobSell). */
    public function sellChanges(): HasMany
    {
        return $this->hasMany(JobSellChange::class);
    }

    /** Money received for this job before it was invoiced (advances); applied to its invoice on issue. */
    public function advances(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    public function costEstimates(): HasMany
    {
        return $this->hasMany(JobCostEstimate::class)->orderBy('id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ExpenseEntry::class);
    }

    public function detentionEntries(): HasMany
    {
        return $this->hasMany(DetentionEntry::class);
    }

    public function costSheet(): HasOne
    {
        return $this->hasOne(CostSheet::class)->latestOfMany('revision');
    }

    public function costSheets(): HasMany
    {
        return $this->hasMany(CostSheet::class);
    }

    public function realisation(): HasOne
    {
        return $this->hasOne(ExportRealisation::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function documentSubmissions(): HasMany
    {
        return $this->hasMany(DocumentSubmission::class);
    }

    public function complianceExceptions(): HasMany
    {
        return $this->hasMany(ComplianceException::class);
    }

    /**
     * Reasons this job may not be deleted. Once money is attached the job is the
     * record that explains it, so it is cancelled rather than removed.
     *
     * @return string[]
     */
    public function deletionBlockers(): array
    {
        $blockers = [];

        $legs = $this->legs()->count();
        if ($legs > 0) {
            $blockers[] = "{$legs} linked leg job(s) (remove or delete the legs first)";
        }

        $invoices = $this->invoices()->count();
        if ($invoices > 0) {
            $blockers[] = "{$invoices} invoice(s) (delete draft invoices first; issued ones can only be cancelled)";
        }

        $expenses = $this->expenses()->where('status', 'approved')->count();
        if ($expenses > 0) {
            $blockers[] = "{$expenses} approved expense(s)";
        }

        $sheets = $this->costSheets()->whereIn('status', ['approved', 'locked'])->count();
        if ($sheets > 0) {
            $blockers[] = "{$sheets} approved cost sheet(s)";
        }

        $bills = VendorBill::where('job_id', $this->id)->whereNotIn('status', ['draft', 'rejected'])->count();
        if ($bills > 0) {
            $blockers[] = "{$bills} vendor bill(s) in progress";
        }

        return $blockers;
    }

    /** A leg is a linked job in its own mode; customs, duty, licences and realisation stay with the job it is a leg of. */
    public function isLeg(): bool
    {
        return $this->parent_job_id !== null;
    }

    public function isClosed(): bool
    {
        return in_array($this->status, ['closed', 'cancelled'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function modeLabel(): string
    {
        return self::OPERATION_TYPES[$this->operation_type] ?? ucfirst($this->operation_type);
    }

    /** Percentage of milestones completed across all vehicles on the job. */
    public function progressPercent(): int
    {
        $total = $this->milestones()->count();

        if ($total === 0) {
            return 0;
        }

        return (int) round($this->milestones()->where('is_completed', true)->count() / $total * 100);
    }
}
