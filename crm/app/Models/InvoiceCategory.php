<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A bill type: Service, Transport, Transport (exempted item), Reimbursement. Each has its own number series, PDF title,
 * declaration and GST process. The process is one of four rules written in code (InvoiceBuilder): slcf (GST at each
 * charge's SAC rate), gta (goods transport agency: reverse charge 5% or forward charge 5% / 12%), exempt (no tax) and
 * none (reimbursement, outside GST). Admin can add a type in Master Data; it picks one of these four rules.
 */
class InvoiceCategory extends Model
{
    use RecordsActivity, SoftDeletes;

    public const PROCESSES = [
        'slcf' => 'GST at the SAC rate (service)',
        'gta' => 'GTA: reverse charge 5% or forward charge 5% / 12%',
        'exempt' => 'Exempted: no tax, with a declaration',
        'none' => 'Outside GST (reimbursement)',
    ];

    public const GTA_OPTIONS = [
        'rcm5' => 'Reverse charge 5% — the customer pays the tax',
        'fwd5' => 'Forward charge 5% — we charge the tax',
        'fwd12' => 'Forward charge 12% — we charge the tax',
    ];

    protected $fillable = ['code', 'name', 'pdf_title', 'prefix', 'gst_process', 'hsn_sac_code', 'declaration', 'e_invoice', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['e_invoice' => 'boolean', 'is_active' => 'boolean'];
    }

    public function chargeHeads(): HasMany
    {
        return $this->hasMany(ChargeHead::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** The bill a charge normally goes on: its own setting, or else transport → Transport, pass-through → Reimbursement, the rest → Service. */
    public static function forHead(?ChargeHead $head): ?self
    {
        if ($head?->invoice_category_id) {
            return $head->invoiceCategory;
        }

        $code = match (true) {
            $head?->code === 'TRANS' => 'TRANSPORT',
            (bool) $head?->is_pass_through => 'REIMBURSEMENT',
            default => 'SERVICE',
        };

        return once(fn () => static::all()->keyBy('code'))->get($code);
    }

    /**
     * Whether a charge may go on this bill type: its own bill type, or the exempted form of it — Transport (Exempted
     * Item) bills the same transport charges as the Transport bill, without GST.
     */
    public function fits(?ChargeHead $head): bool
    {
        $own = static::forHead($head);

        return $own === null
            || (int) $own->id === (int) $this->id
            || ($this->gst_process === 'exempt' && $own->gst_process === 'gta');
    }

    /** The tax rate this type charges on a line, before the CGST/SGST/IGST split; null means "the charge's own SAC rate". */
    public function ratePercent(?string $gtaOption): ?float
    {
        return match ($this->gst_process) {
            'gta' => $gtaOption === 'fwd12' ? 12.0 : 5.0,
            'exempt', 'none' => 0.0,
            default => null,
        };
    }
}
