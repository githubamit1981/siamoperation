<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplianceException extends Model
{
    use HasFactory;

    protected $table = 'compliance_exceptions';

    protected $fillable = [
        'job_id',
        'rule_code',
        'subject_type',
        'subject_id',
        'severity',
        'message',
        'was_overridden',
        'override_reason',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'was_overridden' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
