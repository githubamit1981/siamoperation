<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    use RecordsActivity, HasFactory;

    protected $table = 'invoice_lines';

    protected $fillable = [
        'invoice_id',
        'job_vehicle_id',
        'charge_head_id',
        'cost_sheet_line_id',
        'billing_to_customer_id',
        'narration_id',
        'narration_text',
        'details',
        'hsn_sac_code_id',
        'hsn_sac_code',
        'quantity',
        'rate',
        'currency_id',
        'exchange_rate',
        'basic_amount',
        'cgst_percent',
        'cgst_amount',
        'sgst_percent',
        'sgst_amount',
        'igst_percent',
        'igst_amount',
        'is_rcm',
        'total_value',
        'total_value_inr',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'rate' => 'decimal:4',
            'basic_amount' => 'decimal:4',
            'cgst_amount' => 'decimal:4',
            'sgst_amount' => 'decimal:4',
            'igst_amount' => 'decimal:4',
            'total_value' => 'decimal:4',
            'total_value_inr' => 'decimal:4',
            'is_rcm' => 'boolean',
            'exchange_rate' => 'decimal:6',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function chargeHead(): BelongsTo
    {
        return $this->belongsTo(ChargeHead::class);
    }

    public function jobVehicle(): BelongsTo
    {
        return $this->belongsTo(JobVehicle::class);
    }
}
