<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;

/** One line of the ITC-HS policy list: a code (or code prefix) and how goods under it may be traded. */
class ItcHsCode extends Model
{
    use RecordsActivity;

    /** From least to most restrictive; the stricter of two policies wins. */
    public const SEVERITY = ['free' => 0, 'stc' => 1, 'restricted' => 2, 'prohibited' => 3];

    protected $fillable = ['hs_code', 'description', 'policy', 'authority', 'policy_note', 'effective_from', 'is_active'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'is_active' => 'boolean'];
    }

    public function auditDescription(): ?string
    {
        return $this->hs_code;
    }

    /**
     * The most specific active policy line covering an HS code: 8-digit beats 6, 4 and 2.
     * Punctuation in the code ("0713.10") is ignored.
     */
    public static function coveringCode(?string $code, ?\DateTimeInterface $on = null): ?self
    {
        $digits = preg_replace('/\D/', '', (string) $code);

        if ($digits === '') {
            return null;
        }

        $on ??= now();

        return static::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', $on))
            ->whereIn('hs_code', collect([8, 6, 4, 2])->filter(fn ($n) => strlen($digits) >= $n)->map(fn ($n) => substr($digits, 0, $n))->all())
            ->orderByRaw('length(hs_code) desc')
            ->first();
    }
}
