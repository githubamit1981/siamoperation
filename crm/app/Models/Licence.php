<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An Advance Authorisation or EPCG licence: duty-free imports allowed, against an export obligation, until a date. */
class Licence extends Model
{
    use RecordsActivity;

    public const TYPES = ['advance_auth' => 'Advance Authorisation', 'epcg' => 'EPCG', 'other' => 'Other'];

    protected $fillable = ['type', 'licence_no', 'customer_id', 'issued_on', 'valid_to', 'import_limit_inr', 'export_obligation_inr', 'is_closed', 'remarks', 'created_by'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'valid_to' => 'date', 'import_limit_inr' => 'decimal:2', 'export_obligation_inr' => 'decimal:2', 'is_closed' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public function auditDescription(): ?string
    {
        return $this->licence_no;
    }
}
