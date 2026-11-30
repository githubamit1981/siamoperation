<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentSubmission extends Model
{
    use HasFactory;

    protected $table = 'document_submissions';

    protected $fillable = [
        'job_id',
        'job_vehicle_id',
        'document_type_id',
        'state',
        'received_on',
        'sent_on',
        'sent_mode',
        'ho_received_on',
        'reference_no',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'sent_on' => 'date',
            'ho_received_on' => 'date',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function jobVehicle(): BelongsTo
    {
        return $this->belongsTo(JobVehicle::class);
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }
}
