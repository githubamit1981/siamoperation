<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One remittance received against an export realisation. */
class ExportRealisationReceipt extends Model
{
    use RecordsActivity;

    protected $fillable = ['export_realisation_id', 'received_on', 'amount', 'exchange_rate', 'amount_inr', 'reference', 'created_by'];

    protected function casts(): array
    {
        return ['received_on' => 'date', 'amount' => 'decimal:4', 'exchange_rate' => 'decimal:6', 'amount_inr' => 'decimal:4'];
    }

    public function realisation(): BelongsTo
    {
        return $this->belongsTo(ExportRealisation::class, 'export_realisation_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditDescription(): ?string
    {
        return 'Receipt of ' . $this->amount . ' on ' . $this->received_on?->format('d-m-Y');
    }
}
