<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request for a customer login, made on the public sign-up page. It reaches Admin only once the email address is
 * confirmed, and no login exists until Admin approves it: approval links it to the customer with the same GSTIN, or
 * creates that customer, then creates the login.
 */
class CustomerSignup extends Model
{
    use RecordsActivity;

    public const UNVERIFIED = 'unverified';
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    public const STATUSES = [
        self::UNVERIFIED => 'Email not confirmed',
        self::PENDING => 'Waiting for approval',
        self::APPROVED => 'Approved',
        self::REJECTED => 'Not approved',
    ];

    /** The version of the terms a customer agrees to; change it when the terms change. */
    public const TERMS_VERSION = '2026-10';

    protected $fillable = [
        'company_name', 'gstin', 'pan', 'udyam_no', 'msme_category', 'iec', 'address', 'city', 'country_id', 'country_state_id', 'state_name', 'state_geocode', 'pincode',
        'contact_name', 'email', 'mobile', 'password', 'status', 'email_verified_at', 'rejection_reason',
        'decided_by', 'decided_at', 'customer_id', 'user_id', 'linked_existing',
        'terms_accepted_at', 'terms_ip', 'terms_version',
        'gst_certificate_path', 'gst_certificate_name', 'pan_card_path', 'pan_card_name',
    ];

    protected $hidden = ['password'];

    /** The password hash never goes into the audit log. */
    protected array $auditExclude = ['password'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'decided_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'linked_existing' => 'boolean',
        ];
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(CountryState::class, 'country_state_id');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** The state as the person gave it: the typed or picked name, or the state chosen before names were typed. */
    public function stateLabel(): ?string
    {
        return $this->state_name ?: $this->state?->name;
    }

    /** Whether the company is in India, where a GSTIN or PAN is required (no country given means India). */
    public function isIndian(): bool
    {
        return $this->country_id === null || $this->country?->iso2 === 'IN';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** The customer already on file with this GSTIN, which approval would link the login to. */
    public function existingCustomer(): ?Customer
    {
        return filled($this->gstin) ? Customer::where('gstin', strtoupper($this->gstin))->first() : null;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function auditDescription(): ?string
    {
        return $this->company_name . ' <' . $this->email . '>';
    }
}
