<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobInvoice extends Model
{
    use HasFactory;

    protected $table = 'job_invoices';

    protected $fillable = [
        'job_id',
        'type',
        'invoice_no',
        'invoice_date',
        'value',
        'currency_id',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'value' => 'decimal:4',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
