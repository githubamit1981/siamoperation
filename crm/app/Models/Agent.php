<?php

namespace App\Models;

use App\Models\Concerns\HasPartyApproval;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\TracksSanctionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Agent extends Model
{
    use RecordsActivity, HasFactory, HasPartyApproval, SoftDeletes, TracksSanctionStatus;

    protected $table = 'agents';

    protected $fillable = [
        'code',
        'name',
        'country_id',
        'address',
        'email',
        'phone',
        'udyam_no',
        'msme_category',
        'is_coloader',
        'services',
        'currency_id',
        'commission_terms',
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
            'is_coloader' => 'boolean',
            'services' => 'array',
            'is_active' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
