<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceiptAllocation extends Model
{
    use HasFactory;

    protected $table = 'receipt_allocations';

    protected $fillable = [
        'receipt_id',
        'invoice_id',
        'amount',
        'tds_amount',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'tds_amount' => 'decimal:4',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
