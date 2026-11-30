<?php

namespace Tests\Unit;

use App\Services\Tax\IndiaGstDriver;
use App\Services\Tax\TaxContext;
use PHPUnit\Framework\TestCase;

/**
 * The GST split decides what a customer is billed, so each branch is pinned
 * here. These cases are the ones the client's CA has to sign off (scope 9,
 * gate P4-GATE-01).
 */
class IndiaGstDriverTest extends TestCase
{
    private IndiaGstDriver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = new IndiaGstDriver();
    }

    private function domestic(?string $supplier, ?string $placeOfSupply): TaxContext
    {
        return new TaxContext(
            supplierStateCode: $supplier,
            placeOfSupplyStateCode: $placeOfSupply,
        );
    }

    public function test_intra_state_supply_splits_the_rate_into_cgst_and_sgst(): void
    {
        // West Bengal supplier billing a West Bengal customer at 18%.
        $result = $this->driver->calculateLine(100000, 18, $this->domestic('19', '19'));

        $this->assertSame(9.0, $result->cgstPercent);
        $this->assertSame(9000.0, $result->cgstAmount);
        $this->assertSame(9.0, $result->sgstPercent);
        $this->assertSame(9000.0, $result->sgstAmount);
        $this->assertSame(0.0, $result->igstAmount);
        $this->assertSame(18000.0, $result->taxTotal());
        $this->assertSame(118000.0, $result->totalValue());
    }

    public function test_inter_state_supply_charges_igst_at_the_full_rate(): void
    {
        // West Bengal supplier billing a Delhi customer.
        $result = $this->driver->calculateLine(100000, 18, $this->domestic('19', '07'));

        $this->assertSame(0.0, $result->cgstAmount);
        $this->assertSame(0.0, $result->sgstAmount);
        $this->assertSame(18.0, $result->igstPercent);
        $this->assertSame(18000.0, $result->igstAmount);
        $this->assertSame(118000.0, $result->totalValue());
    }

    public function test_a_five_percent_transport_rate_splits_to_two_and_a_half_each(): void
    {
        $result = $this->driver->calculateLine(60000, 5, $this->domestic('19', '19'));

        $this->assertSame(2.5, $result->cgstPercent);
        $this->assertSame(1500.0, $result->cgstAmount);
        $this->assertSame(1500.0, $result->sgstAmount);
        $this->assertSame(3000.0, $result->taxTotal());
    }

    public function test_an_export_under_lut_carries_no_tax(): void
    {
        $context = new TaxContext(
            supplierStateCode: '19',
            placeOfSupplyStateCode: null,
            recipientCountryIso2: 'BD',
            hasLut: true,
        );

        $result = $this->driver->calculateLine(250000, 18, $context);

        $this->assertTrue($result->isZeroRated);
        $this->assertSame(0.0, $result->taxTotal());
        $this->assertSame(250000.0, $result->totalValue());
        $this->assertSame('Zero-rated export under LUT', $result->basis);
    }

    public function test_an_export_without_an_lut_on_file_is_still_zero_rated_but_flagged(): void
    {
        $context = new TaxContext(
            supplierStateCode: '19',
            placeOfSupplyStateCode: null,
            recipientCountryIso2: 'BD',
            hasLut: false,
        );

        $result = $this->driver->calculateLine(250000, 18, $context);

        $this->assertTrue($result->isZeroRated);
        $this->assertSame(0.0, $result->taxTotal());
        $this->assertStringContainsString('LUT not recorded', $result->basis);
    }

    public function test_an_export_on_payment_of_igst_charges_the_full_rate(): void
    {
        $context = new TaxContext(
            supplierStateCode: '19',
            placeOfSupplyStateCode: null,
            recipientCountryIso2: 'BD',
            exportWithPayment: true,
        );

        $result = $this->driver->calculateLine(250000, 18, $context);

        $this->assertFalse($result->isZeroRated);
        $this->assertSame(45000.0, $result->igstAmount);
    }

    public function test_reverse_charge_shows_the_tax_but_does_not_add_it_to_the_amount_payable(): void
    {
        $result = $this->driver->calculateLine(100000, 5, $this->domestic('19', '07'), reverseCharge: true);

        $this->assertTrue($result->isRcm);
        $this->assertSame(5000.0, $result->igstAmount);
        $this->assertSame(5000.0, $result->taxTotal());
        // The customer pays the basic amount only.
        $this->assertSame(100000.0, $result->totalValue());
    }

    public function test_reverse_charge_within_one_state_still_splits_cgst_and_sgst(): void
    {
        $result = $this->driver->calculateLine(100000, 5, $this->domestic('19', '19'), reverseCharge: true);

        $this->assertSame(2500.0, $result->cgstAmount);
        $this->assertSame(2500.0, $result->sgstAmount);
        $this->assertSame(100000.0, $result->totalValue());
    }

    public function test_an_unknown_place_of_supply_falls_back_to_igst(): void
    {
        // IGST is creditable to the recipient either way; a wrong CGST/SGST
        // split is not, so the unknown case must not guess intra-state.
        $result = $this->driver->calculateLine(100000, 18, $this->domestic('19', null));

        $this->assertSame(18000.0, $result->igstAmount);
        $this->assertSame(0.0, $result->cgstAmount);
    }

    public function test_a_zero_rate_line_produces_no_tax(): void
    {
        $result = $this->driver->calculateLine(100000, 0, $this->domestic('19', '19'));

        $this->assertSame(0.0, $result->taxTotal());
        $this->assertSame(100000.0, $result->totalValue());
    }

    public function test_the_export_declaration_is_returned_for_a_cross_border_supply(): void
    {
        $context = new TaxContext(
            supplierStateCode: '19',
            placeOfSupplyStateCode: null,
            recipientCountryIso2: 'BD',
            hasLut: true,
        );

        $this->assertStringContainsString('Letter of Undertaking', $this->driver->invoiceDeclaration($context));
        $this->assertNull($this->driver->invoiceDeclaration($this->domestic('19', '19')));
    }

    public function test_rounding_holds_to_four_places_on_an_odd_amount(): void
    {
        $result = $this->driver->calculateLine(33333.33, 18, $this->domestic('19', '19'));

        $this->assertSame(2999.9997, $result->cgstAmount);
        $this->assertSame(2999.9997, $result->sgstAmount);
        $this->assertSame(5999.9994, $result->taxTotal());
    }
}
