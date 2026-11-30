<?php

namespace App\Services\Tax;

/** The tax breakup a driver returns for one line. */
class TaxLineResult
{
    public function __construct(
        public readonly float $basicAmount,
        public readonly float $cgstPercent,
        public readonly float $cgstAmount,
        public readonly float $sgstPercent,
        public readonly float $sgstAmount,
        public readonly float $igstPercent,
        public readonly float $igstAmount,
        public readonly bool $isRcm,
        public readonly bool $isZeroRated,
        /** Short explanation shown in the UI so staff can see why. */
        public readonly string $basis,
    ) {
    }

    public function taxTotal(): float
    {
        return round($this->cgstAmount + $this->sgstAmount + $this->igstAmount, 4);
    }

    public function totalValue(): float
    {
        // Reverse-charge tax is paid by the recipient, so it is never added
        // to the amount the customer is asked to pay.
        return $this->isRcm
            ? round($this->basicAmount, 4)
            : round($this->basicAmount + $this->taxTotal(), 4);
    }
}
