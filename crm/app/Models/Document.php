<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Document extends Model
{
    use RecordsActivity, SoftDeletes;

    protected $fillable = [
        'documentable_type', 'documentable_id', 'document_type_id', 'title', 'file_path',
        'original_name', 'mime_type', 'size_bytes', 'version', 'expires_on',
        'is_original_received', 'is_customer_visible', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'expires_on' => 'date',
            'is_original_received' => 'boolean',
            'is_customer_visible' => 'boolean',
            'size_bytes' => 'integer',
        ];
    }

    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function auditDescription(): ?string
    {
        return $this->title;
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->isPast();
    }

    public function isExpiringSoon(int $days = 30): bool
    {
        return $this->expires_on !== null
            && ! $this->isExpired()
            && $this->expires_on->lte(now()->addDays($days));
    }

    public function humanSize(): string
    {
        $bytes = (int) $this->size_bytes;

        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($bytes < 1024) {
                return round($bytes, 1) . ' ' . $unit;
            }
            $bytes /= 1024;
        }

        return round($bytes, 1) . ' TB';
    }
}
