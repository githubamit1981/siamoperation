<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class VehicleType extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'vehicle_types';

    protected $fillable = [
        'name',
        'size',
        'weight_capacity_mt',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'weight_capacity_mt' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }
}
