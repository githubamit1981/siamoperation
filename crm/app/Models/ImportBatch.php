<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportBatch extends Model
{
    protected $fillable = ['master', 'file_name', 'user_id', 'check_only', 'total_rows', 'imported_rows', 'failed_rows', 'errors', 'notes'];

    protected function casts(): array
    {
        return ['check_only' => 'boolean', 'errors' => 'array', 'notes' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
