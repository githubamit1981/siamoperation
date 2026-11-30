<?php

namespace App\Services\Tax;

/**
 * Everything a tax-regime driver needs to decide how one line is taxed,
 * gathered once per invoice so the driver stays free of model lookups.
 */
class TaxContext
{
    public function __construct(
        /** Two-letter GST state code of the supplying entity, e.g. "19" for West Bengal. */
        public readonly ?string $supplierStateCode,
        /** GST state code of the place of supply. */
        public readonly ?string $placeOfSupplyStateCode,
        public readonly ?string $supplierCountryIso2 = 'IN',
        public readonly ?string $recipientCountryIso2 = 'IN',
        /** True when the recipient holds a GSTIN. */
        public readonly bool $recipientIsRegistered = true,
        /** Export shipment with a Letter of Undertaking on file. */
        public readonly bool $hasLut = false,
        /** Export invoices may be raised with payment of IGST instead of under LUT. */
        public readonly bool $exportWithPayment = false,
        /**
         * Set when the user has declared this an export of service. It overrides
         * the country comparison, because the customer master may not carry the
         * recipient's real country and the declaration is the operative fact.
         */
        public readonly bool $treatAsExport = false,
    ) {
    }

    public function isCrossBorder(): bool
    {
        if ($this->treatAsExport) {
            return true;
        }

        return $this->recipientCountryIso2 !== null
            && $this->supplierCountryIso2 !== null
            && $this->recipientCountryIso2 !== $this->supplierCountryIso2;
    }

    public function isInterState(): bool
    {
        // An unknown place of supply is treated as inter-state, which is the
        // safer default: IGST is creditable to the recipient either way,
        // whereas a wrong CGST/SGST split is not.
        if (blank($this->supplierStateCode) || blank($this->placeOfSupplyStateCode)) {
            return true;
        }

        return $this->supplierStateCode !== $this->placeOfSupplyStateCode;
    }
}
