<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatabaseBackupRun extends Model
{
    protected $fillable = [
        'type', 'status', 'file_name', 'file_size', 'files_included', 'tables_count', 'rows_count',
        'table_counts', 'started_at', 'finished_at', 'error', 'user_id',
        'verified_at', 'verify_ok', 'verify_note', 'file_deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'table_counts' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'verified_at' => 'datetime',
            'file_deleted_at' => 'datetime',
            'verify_ok' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isSuccess(): bool
    {
        return $this->status === 'success';
    }

    /** True while the archive is still on disk. */
    public function hasFile(): bool
    {
        return $this->isSuccess() && $this->file_name && ! $this->file_deleted_at;
    }

    public function durationSeconds(): ?int
    {
        return $this->started_at && $this->finished_at
            ? $this->started_at->diffInSeconds($this->finished_at)
            : null;
    }
}
