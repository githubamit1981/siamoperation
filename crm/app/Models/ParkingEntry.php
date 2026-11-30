<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParkingEntry extends Model
{
    use RecordsActivity, HasFactory;

    protected $table = 'parking_entries';

    protected $fillable = [
        'job_vehicle_id',
        'port_id',
        'vendor_id',
        'slip_no',
        'entry_date',
        'exit_date',
        'amount',
        'is_billable',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'exit_date' => 'date',
            'amount' => 'decimal:4',
            'is_billable' => 'boolean',
        ];
    }

    public function jobVehicle(): BelongsTo
    {
        return $this->belongsTo(JobVehicle::class);
    }

    public function port(): BelongsTo
    {
        return $this->belongsTo(Port::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
