<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer's or transporter's request to have their login closed; staff complete it (business records are kept). */
class AccountDeletionRequest extends Model
{
    use RecordsActivity;

    public const PENDING = 'pending';

    public const DONE = 'done';

    public const REJECTED = 'rejected';

    protected $fillable = ['user_id', 'reason', 'status', 'handled_by', 'handled_at'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function auditDescription(): ?string
    {
        return 'Account deletion request #' . $this->id;
    }
}
