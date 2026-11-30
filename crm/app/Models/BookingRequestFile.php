<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A document the customer attached to a booking or quotation request; stored privately, downloaded through a check. */
class BookingRequestFile extends Model
{
    protected $fillable = ['booking_request_id', 'file_path', 'original_name', 'mime_type', 'size_bytes', 'uploaded_by'];

    public function bookingRequest(): BelongsTo
    {
        return $this->belongsTo(BookingRequest::class);
    }
}
