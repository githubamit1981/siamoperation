<?php

namespace App\Models;

use App\Models\Concerns\HasPartyApproval;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\TracksSanctionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vendor extends Model
{
    use HasFactory, HasPartyApproval, RecordsActivity, SoftDeletes, TracksSanctionStatus;

    protected $fillable = [
        'code', 'name', 'address', 'city', 'pincode', 'country_id', 'country_state_id',
        'gstin', 'pan', 'udyam_no', 'msme_category', 'email', 'phone', 'is_transporter', 'is_parking_vendor', 'is_cha',
        'service_categories', 'bank_name', 'bank_account', 'bank_ifsc', 'bank_micr',
        'tds_percent', 'payment_terms_days', 'sanction_status', 'is_active',
        'approval_status', 'approved_by', 'approved_at', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_transporter' => 'boolean',
            'is_parking_vendor' => 'boolean',
            'is_cha' => 'boolean',
            'service_categories' => 'array',
            'tds_percent' => 'decimal:3',
            'is_active' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function scopeTransporters(Builder $query): Builder
    {
        return $query->where('is_transporter', true);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(CountryState::class, 'country_state_id');
    }

    public function contacts(): MorphMany
    {
        return $this->morphMany(Contact::class, 'contactable');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(VendorBill::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(VendorPayment::class);
    }

    public function transportRates(): HasMany
    {
        return $this->hasMany(TransportRate::class);
    }

    public function outstandingAmount(): float
    {
        return (float) $this->bills()
            ->whereIn('status', ['approved', 'part_paid'])
            ->selectRaw('COALESCE(SUM(payable_amount - paid_amount), 0) AS bal')
            ->value('bal');
    }
}
