<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MilestoneTemplate extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'operation_type', 'shipment_type', 'description', 'is_default', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(MilestoneTemplateItem::class)->orderBy('sequence');
    }

    /** Fallback chain when a job's lane has no template of its own. */
    public static function defaultFor(string $operationType, string $shipmentType): ?self
    {
        return static::query()
            ->where('operation_type', $operationType)
            ->whereIn('shipment_type', [$shipmentType, 'both'])
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->with('items')
            ->first();
    }
}
