<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehicle extends Model
{
    use RecordsActivity, HasFactory, SoftDeletes;

    protected $table = 'vehicles';

    protected $fillable = [
        'vehicle_no',
        'vehicle_type_id',
        'vendor_id',
        'owner_name',
        'owner_pan',
        'rc_number',
        'rc_expiry',
        'insurance_expiry',
        'fitness_expiry',
        'permit_expiry',
        'puc_expiry',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'rc_expiry' => 'date',
            'insurance_expiry' => 'date',
            'fitness_expiry' => 'date',
            'permit_expiry' => 'date',
            'puc_expiry' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
