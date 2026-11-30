<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A named set of list or report filters that one user has saved. */
class SavedFilter extends Model
{
    protected $fillable = ['user_id', 'area', 'name', 'query'];

    protected function casts(): array
    {
        return ['query' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
