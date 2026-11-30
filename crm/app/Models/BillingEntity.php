<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BillingEntity extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = [
        'name', 'short_code', 'legal_name', 'address', 'city', 'country_id', 'country_state_id',
        'pincode', 'gstin', 'pan', 'cin', 'iec', 'udyam_no', 'contact_numbers', 'jurisdiction', 'lut_no', 'lut_valid_from', 'lut_valid_to', 'phone', 'email', 'website',
        'logo_path', 'letterhead_path', 'invoice_footer', 'bank_id', 'base_currency_id',
        'tax_regime', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'lut_valid_from' => 'date', 'lut_valid_to' => 'date'];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(CountryState::class, 'country_state_id');
    }

    /** A bank of this entity's own, chosen only when it must differ from the default account. */
    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    /** The account printed on this entity's invoices and bills: its own bank if it names one, else the default account. */
    public function invoiceBank(): ?Bank
    {
        return $this->bank ?? Bank::default();
    }

    public function baseCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'base_currency_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** Two-letter GST state code, used for place-of-supply determination. */
    public function gstStateCode(): ?string
    {
        return $this->state?->gst_state_code
            ?? ($this->gstin ? substr($this->gstin, 0, 2) : null);
    }
}
