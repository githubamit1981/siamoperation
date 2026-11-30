<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The carrier's master bill (MBL / MAWB) under which several shippers' house jobs travel. */
class MasterShipment extends Model
{
    use RecordsActivity;

    public const STATUSES = ['open' => 'Open', 'departed' => 'Departed', 'arrived' => 'Arrived', 'closed' => 'Closed'];

    public const MODES = ['sea' => 'Sea', 'air' => 'Air', 'rail' => 'Rail'];

    protected $fillable = [
        'master_no', 'mode', 'carrier_id', 'carrier_name', 'vessel_name', 'voyage_no', 'port_of_loading_id', 'port_of_discharge_id',
        'etd', 'eta', 'cut_off_on', 'status', 'remarks', 'created_by',
    ];

    protected function casts(): array
    {
        return ['etd' => 'date', 'eta' => 'date', 'cut_off_on' => 'date'];
    }

    /** A user scoped to some modes sees only masters in those modes. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (! $user || ! $user->isOperationScoped()) {
            return $query;
        }

        return $query->whereIn('mode', $user->allowedOperationTypes());
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'carrier_id');
    }

    public function portOfLoading(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'port_of_loading_id');
    }

    public function portOfDischarge(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'port_of_discharge_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function auditDescription(): ?string
    {
        return $this->master_no;
    }
}
