<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CostSheet extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = [
        'job_id', 'ref_no', 'revision', 'origin', 'destination', 'shipper', 'consignee',
        'exchange_rate', 'gross_weight_mt', 'volume', 'no_of_packages', 'default_payment_terms',
        'revenue_total_inr', 'cost_total_inr', 'grand_total_inr', 'margin_percent',
        'status', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'exchange_rate' => 'decimal:6',
            'gross_weight_mt' => 'decimal:4',
            'volume' => 'decimal:4',
            'revenue_total_inr' => 'decimal:4',
            'cost_total_inr' => 'decimal:4',
            'grand_total_inr' => 'decimal:4',
            'margin_percent' => 'decimal:4',
            'approved_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CostSheetLine::class)->orderBy('sort_order');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isLocked(): bool
    {
        return $this->status === 'locked';
    }

    public function auditDescription(): ?string
    {
        return $this->ref_no;
    }

    /** Grand Total is Revenue minus Cost, matching the client's own cost sheet. */
    public function recalculateTotals(): void
    {
        $revenue = (float) $this->lines()->sum('sale_amount_inr');
        $cost = (float) $this->lines()->sum('cost_amount_inr');

        $this->revenue_total_inr = round($revenue, 4);
        $this->cost_total_inr = round($cost, 4);
        $this->grand_total_inr = round($revenue - $cost, 4);
        $this->margin_percent = $revenue > 0
            ? round(($revenue - $cost) / $revenue * 100, 4)
            : 0;
    }
}
