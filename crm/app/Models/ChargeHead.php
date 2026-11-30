<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChargeHead extends Model
{
    use RecordsActivity, HasFactory, SoftDeletes;

    protected $table = 'charge_heads';

    protected $fillable = [
        'name',
        'code',
        'hsn_sac_code_id',
        'invoice_category_id',
        'applies_to',
        'default_basis',
        'is_detention',
        'is_pass_through',
        'is_parking',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_detention' => 'boolean',
            'is_parking' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** The bill this charge normally goes on (Service, Transport, Reimbursement ...). */
    public function invoiceCategory(): BelongsTo
    {
        return $this->belongsTo(InvoiceCategory::class);
    }

    public function hsnSacCode(): BelongsTo
    {
        return $this->belongsTo(HsnSacCode::class);
    }
}
