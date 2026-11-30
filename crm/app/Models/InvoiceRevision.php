<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An issued invoice as it was before Admin edited it: the invoice and its lines, with the reason for the change. */
class InvoiceRevision extends Model
{
    protected $fillable = ['invoice_id', 'revision', 'snapshot', 'reason', 'changed_by'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
