<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DocumentType extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'document_types';

    protected $fillable = [
        'name',
        'code',
        'category',
        'has_expiry',
        'is_generatable',
        'required_for_billing',
        'applies_export',
        'applies_import',
        'applies_domestic',
        'for_jobs',
        'for_parties',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'has_expiry' => 'boolean',
            'is_generatable' => 'boolean',
            'required_for_billing' => 'boolean',
            'for_jobs' => 'boolean',
            'for_parties' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
