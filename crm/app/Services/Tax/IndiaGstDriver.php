<?php

namespace App\Services\Tax;

/**
 * Indian GST.
 *
 * The order of the tests matters and follows the Act:
 *
 *  1. A supply to a recipient outside India is a zero-rated export. Under a
 *     Letter of Undertaking no tax is charged at all; without one the exporter
 *     may instead pay IGST and claim a refund, so IGST is applied in full.
 *  2. Reverse charge shifts the liability to the recipient. Tax is still shown
 *     on the invoice for their records but is not added to what they pay.
 *  3. Otherwise the split is decided by place of supply: same state as the
 *     supplier means CGST + SGST at half the rate each, a different state
 *     means IGST at the full rate.
 *
 * Place of supply for transporting goods follows s.12(8) IGST Act: for a
 * registered recipient it is their location, which is what the caller passes in.
 */
class IndiaGstDriver implements TaxRegimeDriver
{
    public function key(): string
    {
        return 'IndiaGST';
    }

    public function label(): string
    {
        return 'India GST';
    }

    public function componentLabels(): array
    {
        return ['cgst' => 'CGST', 'sgst' => 'SGST', 'igst' => 'IGST'];
    }

    public function calculateLine(
        float $basicAmount,
        float $ratePercent,
        TaxContext $context,
        bool $reverseCharge = false
    ): TaxLineResult {
        $basic = round($basicAmount, 4);
        $rate = max(0.0, $ratePercent);

        if ($context->isCrossBorder()) {
            return $context->exportWithPayment
                ? $this->result($basic, 0, 0, $rate, false, false, 'Export with payment of IGST')
                : $this->result(
                    $basic, 0, 0, 0, false, true,
                    $context->hasLut
                        ? 'Zero-rated export under LUT'
                        : 'Zero-rated export (LUT not recorded)'
                );
        }

        if ($reverseCharge) {
            // Liability sits with the recipient; the split still follows place of supply.
            return $context->isInterState()
                ? $this->result($basic, 0, 0, $rate, true, false, 'Reverse charge, inter-state')
                : $this->result($basic, $rate / 2, $rate / 2, 0, true, false, 'Reverse charge, intra-state');
        }

        return $context->isInterState()
            ? $this->result($basic, 0, 0, $rate, false, false, 'Inter-state supply — IGST')
            : $this->result($basic, $rate / 2, $rate / 2, 0, false, false, 'Intra-state supply — CGST + SGST');
    }

    public function invoiceDeclaration(TaxContext $context): ?string
    {
        if (! $context->isCrossBorder()) {
            return null;
        }

        return $context->exportWithPayment
            ? 'Supply meant for export on payment of IGST.'
            : 'Supply meant for export under bond or Letter of Undertaking without payment of integrated tax.';
    }

    private function result(
        float $basic,
        float $cgstPercent,
        float $sgstPercent,
        float $igstPercent,
        bool $isRcm,
        bool $isZeroRated,
        string $basis
    ): TaxLineResult {
        return new TaxLineResult(
            basicAmount: $basic,
            cgstPercent: $cgstPercent,
            cgstAmount: round($basic * $cgstPercent / 100, 4),
            sgstPercent: $sgstPercent,
            sgstAmount: round($basic * $sgstPercent / 100, 4),
            igstPercent: $igstPercent,
            igstAmount: round($basic * $igstPercent / 100, 4),
            isRcm: $isRcm,
            isZeroRated: $isZeroRated,
            basis: $basis,
        );
    }
}
