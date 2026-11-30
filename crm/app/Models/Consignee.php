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

class Consignee extends Model
{
    use HasFactory, HasPartyApproval, RecordsActivity, SoftDeletes, TracksSanctionStatus;

    protected $table = 'consignees';

    protected $fillable = [
        'customer_id',
        'name',
        'address',
        'city',
        'pincode',
        'country_id',
        'country_state_id',
        'email',
        'phone',
        'gstin',
        'pan',
        'udyam_no',
        'msme_category',
        'sanction_status',
        'is_active',
        'approval_status',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(CountryState::class, 'country_state_id');
    }

    /**
     * Address as it should appear on a printed document.
     *
     * City, state and pincode are appended only when the stored address does
     * not already mention them — many addresses are captured as one complete
     * block, and repeating the town on the LR looks like a mistake.
     */
    public function postalAddress(): string
    {
        $address = trim((string) $this->address);

        $tail = collect([$this->city, $this->state?->name, $this->pincode])
            ->filter()
            ->reject(fn ($part) => $address !== '' && stripos($address, (string) $part) !== false)
            ->join(', ');

        $full = collect([$address, $tail])->filter()->join(', ');

        // Collapse the stray punctuation that joining fragments can leave.
        return trim(preg_replace(['/\s*,\s*(,\s*)+/', '/\s+/', '/[,\s]+$/'], [', ', ' ', ''], $full));
    }
}
