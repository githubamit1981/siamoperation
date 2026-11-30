<?php

namespace App\Services\Tax;

use App\Models\BillingEntity;
use App\Models\Customer;
use InvalidArgumentException;

/**
 * Resolves the tax driver for a billing entity and assembles the context for
 * an invoice. This is the only place billing needs to know about regimes.
 */
class TaxRegimeManager
{
    /** @var array<string, class-string<TaxRegimeDriver>> */
    protected array $drivers = [
        'IndiaGST' => IndiaGstDriver::class,
    ];

    public function driverFor(?BillingEntity $entity): TaxRegimeDriver
    {
        return $this->driver($entity?->tax_regime ?? 'IndiaGST');
    }

    public function driver(string $key): TaxRegimeDriver
    {
        if (! isset($this->drivers[$key])) {
            throw new InvalidArgumentException(
                "No tax regime driver registered for [{$key}]. Overseas regimes are out of scope."
            );
        }

        return app($this->drivers[$key]);
    }

    /** @return array<string, string> key => label, for entity configuration screens */
    public function available(): array
    {
        $available = [];

        foreach (array_keys($this->drivers) as $key) {
            $available[$key] = $this->driver($key)->label();
        }

        return $available;
    }

    /**
     * Builds the context for an invoice.
     *
     * Place of supply is the recipient's state where they are registered, per
     * s.12(8) IGST Act for transport of goods to a registered person.
     */
    public function contextFor(
        BillingEntity $entity,
        ?Customer $customer,
        bool $isExport = false,
        bool $hasLut = false,
        bool $exportWithPayment = false
    ): TaxContext {
        $recipientRegistered = filled($customer?->gstin);

        $placeOfSupply = $customer?->state?->gst_state_code
            ?? ($customer?->gstin ? substr($customer->gstin, 0, 2) : null);

        // Billing an Indian customer for an export movement is still a domestic
        // supply of service, so the shipment's destination never decides this
        // on its own — either the customer is recorded outside India, or the
        // user declares it an export of service.
        $recipientCountry = $isExport
            ? ($customer?->country?->iso2 ?? 'IN')
            : 'IN';

        return new TaxContext(
            supplierStateCode: $entity->gstStateCode(),
            placeOfSupplyStateCode: $placeOfSupply,
            supplierCountryIso2: $entity->country?->iso2 ?? 'IN',
            recipientCountryIso2: $recipientCountry,
            recipientIsRegistered: $recipientRegistered,
            hasLut: $hasLut,
            exportWithPayment: $exportWithPayment,
            treatAsExport: $isExport,
        );
    }
}
