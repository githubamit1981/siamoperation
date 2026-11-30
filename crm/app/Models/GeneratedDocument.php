<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GeneratedDocument extends Model
{
    use HasFactory;

    protected $table = 'generated_documents';

    protected $fillable = [
        'documentable_type',
        'documentable_id',
        'template_key',
        'title',
        'file_path',
        'payload',
        'generated_by',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
