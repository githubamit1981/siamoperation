<?php

namespace App\Services\Tax;

/**
 * Contract for a country's tax rules (scope F-BIL-03a).
 *
 * Billing never reaches for GST directly; it resolves a driver from the
 * billing entity's `tax_regime` and asks that. Adding an overseas VAT entity
 * later is a new driver plus an entity row, not a change to the billing module.
 * IndiaGst is the only implementation in this scope.
 */
interface TaxRegimeDriver
{
    /** Stable key stored on billing_entities.tax_regime. */
    public function key(): string;

    public function label(): string;

    /** Compute the tax breakup for one line at the given rate percentages. */
    public function calculateLine(
        float $basicAmount,
        float $ratePercent,
        TaxContext $context,
        bool $reverseCharge = false
    ): TaxLineResult;

    /** Human-readable note printed on the invoice, e.g. the LUT declaration. */
    public function invoiceDeclaration(TaxContext $context): ?string;

    /** Tax component labels this regime uses, for table headings. */
    public function componentLabels(): array;
}
