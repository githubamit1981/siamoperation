<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A scan of the bill or receipt behind an expense. Stored on the private disk; served only through the site. */
class ExpenseAttachment extends Model
{
    use RecordsActivity;

    public const MIMES = 'pdf,jpg,jpeg,png';

    public const MAX_KB = 1024;

    protected $fillable = ['expense_entry_id', 'file_path', 'original_name', 'mime_type', 'size_bytes', 'uploaded_by'];

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ExpenseEntry::class, 'expense_entry_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function auditDescription(): ?string
    {
        return 'Bill scan: ' . $this->original_name;
    }
}
