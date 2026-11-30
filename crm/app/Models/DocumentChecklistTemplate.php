<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DocumentChecklistTemplate extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'document_checklist_templates';

    protected $fillable = [
        'name',
        'operation_type',
        'shipment_type',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
