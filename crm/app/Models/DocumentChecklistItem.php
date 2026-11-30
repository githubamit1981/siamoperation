<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentChecklistItem extends Model
{
    use HasFactory;

    protected $table = 'document_checklist_items';

    protected $fillable = [
        'document_checklist_template_id',
        'document_type_id',
        'is_mandatory',
        'blocks_billing',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_mandatory' => 'boolean',
            'blocks_billing' => 'boolean',
        ];
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }
}
