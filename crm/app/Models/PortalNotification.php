<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One item in a portal login's notification bell; written alongside the matching customer email (see PortalMailer). */
class PortalNotification extends Model
{
    /** The icon for each kind of notice, by email template. */
    public const ICONS = [
        'portal.shipment_booked' => 'truck',
        'portal.unit_delivered' => 'patch-check',
        'portal.delay_alert' => 'exclamation-triangle',
        'portal.document_requested' => 'file-earmark-plus',
        'portal.quotation_waiting' => 'file-earmark-ruled',
        'portal.invoice_issued' => 'receipt',
        'portal.query_answered' => 'chat-left-text',
        'portal.upload_reviewed' => 'file-earmark-check',
        'portal.dispute_resolved' => 'shield-check',
        'portal.payment_reviewed' => 'cash-coin',
    ];

    protected $fillable = ['user_id', 'customer_id', 'template_key', 'title', 'url', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function icon(): string
    {
        return self::ICONS[$this->template_key] ?? 'bell';
    }
}
