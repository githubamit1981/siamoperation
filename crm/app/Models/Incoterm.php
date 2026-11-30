<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Incoterm extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'incoterms';

    protected $fillable = [
        'code',
        'name',
        'description',
        'cost_responsibility',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cost_responsibility' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
