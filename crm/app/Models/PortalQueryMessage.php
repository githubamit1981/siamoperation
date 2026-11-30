<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortalQueryMessage extends Model
{
    protected $fillable = ['portal_query_id', 'user_id', 'from_staff', 'body', 'attachment_path', 'attachment_name'];

    protected function casts(): array
    {
        return ['from_staff' => 'boolean'];
    }

    public function portalQuery(): BelongsTo
    {
        return $this->belongsTo(PortalQuery::class, 'portal_query_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
