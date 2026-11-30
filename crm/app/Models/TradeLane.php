<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TradeLane extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = [
        'name', 'code', 'origin_country_id', 'origin_port_id',
        'destination_country_id', 'destination_port_id', 'operation_type', 'shipment_type',
        'milestone_template_id', 'document_checklist_template_id', 'default_incoterm_id',
        'transit_days', 'compliance_rules', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'compliance_rules' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function originCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'origin_country_id');
    }

    public function destinationCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'destination_country_id');
    }

    public function originPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'origin_port_id');
    }

    public function destinationPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'destination_port_id');
    }

    public function milestoneTemplate(): BelongsTo
    {
        return $this->belongsTo(MilestoneTemplate::class);
    }

    public function documentChecklistTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentChecklistTemplate::class);
    }

    public function defaultIncoterm(): BelongsTo
    {
        return $this->belongsTo(Incoterm::class, 'default_incoterm_id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }

    public function routeLabel(): string
    {
        $from = $this->originPort?->name ?? $this->originCountry?->name ?? '?';
        $to = $this->destinationPort?->name ?? $this->destinationCountry?->name ?? '?';

        return "{$from} → {$to}";
    }
}
