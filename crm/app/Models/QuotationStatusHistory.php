<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationStatusHistory extends Model
{
    use HasFactory;

    protected $table = 'quotation_status_history';

    protected $fillable = [
        'quotation_id',
        'from_status',
        'to_status',
        'reason',
        'changed_by',
    ];

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
