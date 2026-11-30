<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** How many days a shipping line lets a container sit at a port before demurrage starts, and what it charges after that. */
class PortFreeTimeRule extends Model
{
    use RecordsActivity, SoftDeletes;

    protected $fillable = ['vendor_id', 'port_id', 'unit_type', 'free_days', 'rate_per_day', 'detention_free_days', 'detention_rate_per_day', 'currency_id', 'effective_from', 'effective_to', 'is_active'];

    protected function casts(): array
    {
        return ['free_days' => 'integer', 'rate_per_day' => 'decimal:4', 'detention_free_days' => 'integer', 'detention_rate_per_day' => 'decimal:4', 'effective_from' => 'date', 'effective_to' => 'date', 'is_active' => 'boolean'];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function port(): BelongsTo
    {
        return $this->belongsTo(Port::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function auditDescription(): ?string
    {
        return $this->vendor?->name . ($this->port ? ' at ' . $this->port->name : '') . ': ' . $this->free_days . ' free days';
    }
}
