<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobMilestoneHistory extends Model
{
    use HasFactory;

    protected $table = 'job_milestone_history';

    protected $fillable = [
        'job_milestone_id',
        'old_date',
        'new_date',
        'reason',
        'changed_by',
    ];

    protected function casts(): array
    {
        return [
            'old_date' => 'date',
            'new_date' => 'date',
        ];
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
