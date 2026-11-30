<?php

namespace Tests;

use App\Models\Customer;
use App\Models\Quotation;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** A job can only be booked against an approved customer quotation: this is one, ready to book. */
    protected function approvedQuotationId(?int $customerId = null, string $mode = 'road', string $type = 'export'): int
    {
        return Quotation::create([
            'quotation_no' => 'Q/TEST/' . uniqid(),
            'quotation_date' => now()->toDateString(),
            'direction' => 'sale',
            'customer_id' => $customerId ?? Customer::firstOrFail()->id,
            'operation_type' => $mode,
            'shipment_type' => $type,
            'status' => 'approved',
        ])->id;
    }
}
