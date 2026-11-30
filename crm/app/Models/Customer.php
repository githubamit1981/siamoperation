<?php

namespace App\Models;

use App\Models\Concerns\HasPartyApproval;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\TracksSanctionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, HasPartyApproval, RecordsActivity, SoftDeletes, TracksSanctionStatus;

    protected $fillable = [
        'code', 'name', 'address', 'city', 'country_id', 'country_state_id', 'pincode',
        'gstin', 'pan', 'udyam_no', 'msme_category', 'iec', 'email', 'phone', 'credit_limit', 'credit_days',
        'preferred_billing_entity_id', 'account_manager_id', 'currency_id', 'sanction_status', 'sanction_note', 'is_active',
        'dsr_email', 'dsr_daily', 'dsr_frequency', 'dsr_weekday', 'dsr_recipients', 'kyc_verified_on',
        'approval_status', 'approved_by', 'approved_at', 'rejection_reason',
        'default_gta_option',
    ];

    /** Days for a weekly status report (ISO numbering, as Carbon's dayOfWeekIso). */
    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /** Everyone the status report goes to: the main address, then up to four more; invalid or repeated ones are dropped. */
    public function dsrRecipients(): array
    {
        return collect([$this->dsr_email])->merge(preg_split('/[\s,;]+/', (string) $this->dsr_recipients) ?: [])
            ->map(fn ($e) => mb_strtolower(trim((string) $e)))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique()->take(5)->values()->all();
    }

    /** Whether the status report is due on this day: every day, or on the chosen weekday. */
    public function dsrDueOn(\Carbon\CarbonInterface $day): bool
    {
        return $this->dsr_frequency !== 'weekly' || (int) $day->dayOfWeekIso === (int) ($this->dsr_weekday ?: 1);
    }

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:4',
            'credit_days' => 'integer',
            'kyc_verified_on' => 'date',
            'is_active' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(CountryState::class, 'country_state_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /** The customer's own portal logins. */
    public function portalLogins(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(User::class)->whereHas('role', fn ($q) => $q->where('slug', Role::CUSTOMER));
    }

    /** The member of staff the customer deals with; shown on their portal dashboard. */
    public function accountManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_manager_id');
    }

    public function preferredBillingEntity(): BelongsTo
    {
        return $this->belongsTo(BillingEntity::class, 'preferred_billing_entity_id');
    }

    public function contacts(): MorphMany
    {
        return $this->morphMany(Contact::class, 'contactable');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function consignees(): HasMany
    {
        return $this->hasMany(Consignee::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** Issued, unpaid invoice value. */
    /** Issued invoices that are past their due date (the customer's credit days) and still unpaid. */
    public function overdueInvoices()
    {
        return $this->invoices()
            ->receivable()
            ->where('type', '!=', 'credit_note')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->get()
            ->filter(fn ($invoice) => $invoice->balanceDue() > 0)
            ->values();
    }

    /**
     * What is missing from this customer's registration details, for the KYC check. A customer counts as verified only once
     * staff have entered the date they finished checking the documents; the gaps list what would be worth checking.
     *
     * @return array<int, string>
     */
    public function kycGaps(): array
    {
        return array_values(array_filter([
            blank($this->pan) ? 'PAN' : null,
            blank($this->gstin) ? 'GSTIN' : null,
            blank($this->email) ? 'email address' : null,
            $this->kyc_verified_on === null ? 'KYC not yet verified by staff' : null,
        ]));
    }

    public function isKycVerified(): bool
    {
        return $this->kyc_verified_on !== null;
    }

    public function outstandingAmount(): float
    {
        return (float) $this->invoices()
            ->receivable()
            ->selectRaw('COALESCE(SUM(' . Invoice::signedBalanceSql('invoices') . '), 0) AS bal')
            ->value('bal');
    }

    /**
     * How much headroom is left against the credit limit. Null means no limit
     * is set, which is not the same as zero headroom.
     */
    public function creditHeadroom(): ?float
    {
        if ((float) $this->credit_limit <= 0) {
            return null;
        }

        return round((float) $this->credit_limit - $this->outstandingAmount(), 4);
    }
}
