<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Location extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'locations';

    protected $fillable = [
        'name',
        'country_id',
        'country_state_id',
        'port_id',
        'address',
        'city',
        'pincode',
        'is_loading_point',
        'is_delivery_point',
        'is_transhipment_point',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_loading_point' => 'boolean',
            'is_delivery_point' => 'boolean',
            'is_transhipment_point' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function port(): BelongsTo
    {
        return $this->belongsTo(Port::class);
    }
}
