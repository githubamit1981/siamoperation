<?php

namespace Database\Seeders;

use App\Models\Bank;
use App\Models\BillingEntity;
use App\Models\ChargeHead;
use App\Models\Country;
use App\Models\CountryState;
use App\Models\Currency;
use App\Models\DocumentType;
use App\Models\FinancialYear;
use App\Models\HsnSacCode;
use App\Models\Narration;
use App\Models\NumberSequence;
use App\Models\VehicleType;
use App\Services\Jobs\JobNumbering;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedFinancialYears();
        $this->seedBillingEntities();
        $this->seedHsnSac();
        $this->seedChargeHeads();
        $this->seedVehicleTypes();
        $this->seedDocumentTypes();
    }

    /** Indian financial years run 1 April to 31 March. */
    protected function seedFinancialYears(): void
    {
        $today = Carbon::today();
        $startYear = $today->month >= 4 ? $today->year : $today->year - 1;

        for ($year = $startYear - 3; $year <= $startYear + 1; $year++) {
            FinancialYear::updateOrCreate(
                ['label' => sprintf('%d-%d', $year, $year + 1)],
                [
                    'short_label' => sprintf('%02d-%02d', $year % 100, ($year + 1) % 100),
                    'starts_on' => Carbon::create($year, 4, 1),
                    'ends_on' => Carbon::create($year + 1, 3, 31),
                    'is_current' => $year === $startYear,
                    'is_closed' => $year < $startYear - 1,
                ]
            );
        }
    }

    protected function seedBillingEntities(): void
    {
        $india = Country::where('iso2', 'IN')->first();
        $wb = CountryState::where('name', 'West Bengal')->first();
        $inr = Currency::where('code', 'INR')->first();

        $bank = Bank::firstOrCreate(
            ['name' => 'Example Logistics Operating Account'],
            ['branch' => 'Kolkata', 'ifsc' => null, 'account_name' => 'Example Logistics Private Limited', 'is_active' => true, 'is_default' => true]
        );

        $entities = [
            [
                'name' => 'Example Logistics Private Limited',
                'short_code' => 'SLPL',
                'gstin' => '19AAACS5005S1ZX',
                'cin' => 'U63040WB2019PTC000001',
                'segment' => 'EXP',
            ],
            [
                'name' => 'Example International',
                'short_code' => 'SI',
                'gstin' => null,
                'cin' => null,
                'segment' => 'EXP',
            ],
        ];

        $currentFy = FinancialYear::where('is_current', true)->first();

        foreach ($entities as $data) {
            $entity = BillingEntity::updateOrCreate(['short_code' => $data['short_code']], [
                'name' => $data['name'],
                'legal_name' => $data['name'],
                'address' => 'Room No. 101, Example House, 1st Floor, 1 Sample Road',
                'city' => 'Kolkata',
                'pincode' => '700001',
                'country_id' => $india?->id,
                'country_state_id' => $wb?->id,
                'gstin' => $data['gstin'],
                'cin' => $data['cin'],
                'email' => 'info@example.com',
                'phone' => '03300000001, 03300000002 , 03300000003',
                'bank_id' => $bank->id,
                'base_currency_id' => $inr?->id,
                'tax_regime' => 'IndiaGST',
                'logo_path' => 'images/logo.png',
                'is_active' => true,
            ]);

            // Job series, per entity per FY, per mode and direction: SLRE2627/0001, SLSI2627/0001, SLRD2627/0001 ...
            foreach (array_keys(JobNumbering::MODE_CODES) as $mode) {
                foreach (array_keys(JobNumbering::DIRECTION_CODES) as $direction) {
                    $segment = JobNumbering::segment($mode, $direction);
                    NumberSequence::firstOrCreate(
                        [
                            'document_type' => 'job',
                            'billing_entity_id' => $entity->id,
                            'financial_year_id' => $currentFy?->id,
                            'operation_type' => null,
                            'segment' => $segment,
                        ],
                        [
                            'prefix' => $entity->short_code === 'SLPL' ? 'SL' : 'SI',
                            'segment' => $segment,
                            'next_number' => 1,
                            'padding' => JobNumbering::PADDING,
                            'format' => JobNumbering::FORMAT,
                        ]
                    );
                }
            }

            NumberSequence::firstOrCreate(
                [
                    'document_type' => 'tax_invoice',
                    'billing_entity_id' => $entity->id,
                    'financial_year_id' => $currentFy?->id,
                    'operation_type' => null,
                ],
                [
                    'prefix' => $entity->short_code === 'SLPL' ? 'SLTR' : 'SITR',
                    'segment' => null,
                    'next_number' => 1,
                    'padding' => 3,
                    'format' => '{PREFIX}{FYC}/{SEQ}',
                ]
            );

            NumberSequence::firstOrCreate(
                [
                    'document_type' => 'quotation',
                    'billing_entity_id' => $entity->id,
                    'financial_year_id' => $currentFy?->id,
                    'operation_type' => null,
                ],
                [
                    'prefix' => 'QT',
                    'next_number' => 1,
                    'padding' => 4,
                    'format' => '{PREFIX}{FYC}/{SEQ}',
                ]
            );

            // Credit and debit notes and proformas, so their rules show on Numbering Rules before the first one is issued.
            foreach (['credit_note' => 'CN', 'debit_note' => 'DN', 'proforma' => 'PI'] as $type => $prefix) {
                NumberSequence::firstOrCreate(
                    ['document_type' => $type, 'billing_entity_id' => $entity->id, 'financial_year_id' => $currentFy?->id, 'operation_type' => null],
                    ['prefix' => $prefix, 'next_number' => 1, 'padding' => 3, 'format' => '{PREFIX}{FYC}/{SEQ}']
                );
            }
        }
    }

    protected function seedHsnSac(): void
    {
        // CGST and SGST are each half the IGST rate; the billing engine reads
        // cgst+sgst for an intra-state supply and igst for an inter-state one,
        // so both columns have to be populated.
        $codes = [
            ['996511', 'sac', 'Road transport services of goods', 2.5, 2.5, 5],
            ['996512', 'sac', 'Railway transport services of goods', 2.5, 2.5, 5],
            ['996521', 'sac', 'Water transport services of goods', 2.5, 2.5, 5],
            ['996531', 'sac', 'Air transport services of goods', 9, 9, 18],
            ['996713', 'sac', 'Clearing and forwarding services', 9, 9, 18],
            ['996719', 'sac', 'Other cargo handling services', 9, 9, 18],
            ['996729', 'sac', 'Other goods transport support services', 9, 9, 18],
            ['9949', 'sac', 'Other services (legacy charge master code)', 9, 9, 18],
            ['996799', 'sac', 'Other supporting transport services', 9, 9, 18],
            ['84305020', 'hsn', 'Machinery - other moving/grading machinery', 9, 9, 18],
        ];

        foreach ($codes as [$code, $type, $description, $cgst, $sgst, $igst]) {
            HsnSacCode::updateOrCreate(['code' => $code], [
                'type' => $type,
                'description' => $description,
                'cgst_percent' => $cgst,
                'sgst_percent' => $sgst,
                'igst_percent' => $igst,
                'is_active' => true,
            ]);
        }
    }

    /**
     * The client's Narration Master, extended with the heads that appear in
     * their live transport record but were missing from the blueprint sheet
     * (CO/COO, BND service, SLOT, statistical, penalty, fumigation) and the
     * sea/air import heads from the arrival costing sheets.
     */
    protected function seedChargeHeads(): void
    {
        $sac = fn (string $code) => HsnSacCode::where('code', $code)->value('id');

        $heads = [
            ['Transportation Charges', 'TRANS', '996511', 'per_vehicle', false, false],
            ['Loading Charges', 'LOAD', '996719', 'per_vehicle', false, false],
            ['Unloading Charges', 'UNLOAD', '996719', 'per_vehicle', false, false],
            ['Labour Charges', 'LABOUR', '996719', 'per_vehicle', false, false],
            ['Kalitala Parking Fee', 'KTPARK', '996729', 'per_vehicle', false, true],
            ['Central Parking Fee', 'CWCPARK', '996729', 'per_vehicle', false, true],
            ['Other Parking Fee', 'OTHPARK', '996729', 'per_vehicle', false, true],
            ['Service Charges', 'SERVICE', '996713', 'per_vehicle', false, false],
            ['Customs Clearance Charges', 'CLEAR', '996713', 'per_vehicle', false, false],
            ['Add. Customs Clearance Charges', 'ADDCLEAR', '996713', 'per_vehicle', false, false],
            ['Detention Charges', 'DETEN', '996729', 'per_vehicle', true, false],
            ['CN Charges', 'CN', '996729', 'per_vehicle', false, false],
            // Present in the live records, absent from the blueprint sheet.
            ['Certificate of Origin Charges', 'COO', '996713', 'per_vehicle', false, false],
            ['BND Service Charges', 'BND', '996713', 'per_vehicle', false, false],
            ['Slot Charges', 'SLOT', '996729', 'per_vehicle', false, false],
            ['Statistical Charges', 'STAT', '996729', 'per_vehicle', false, false],
            ['Penalty', 'PENALTY', '996729', 'lumpsum', false, false],
            ['Fumigation Charges', 'FUMI', '996713', 'per_vehicle', false, false],
            // Sea / air forwarding heads.
            ['Ocean Freight', 'OFRT', '996521', 'lumpsum', false, false],
            ['Air Freight', 'AFRT', '996531', 'per_mt', false, false],
            ['Bill of Lading Fee', 'BLFEE', '996799', 'lumpsum', false, false],
            ['Terminal Handling Charges', 'THC', '996719', 'lumpsum', false, false],
            ['Seal Fee', 'SEAL', '996799', 'lumpsum', false, false],
            ['IGM Filing Charges', 'IGM', '996713', 'lumpsum', false, false],
            ['Delivery Order Charges', 'DO', '996713', 'lumpsum', false, false],
            ['CFS Charges', 'CFS', '996719', 'lumpsum', false, false],
            // A truck's LR charges paid to the transporter (hamali is booked under Labour, statistical under Statistical).
            ['LR Surcharge', 'LRSUR', '996729', 'per_vehicle', false, false],
            ['Risk Charges', 'RISK', '996729', 'per_vehicle', false, false],
        ];

        foreach ($heads as $index => [$name, $code, $sacCode, $basis, $isDetention, $isParking]) {
            $head = ChargeHead::updateOrCreate(['name' => $name], [
                'code' => $code,
                'hsn_sac_code_id' => $sac($sacCode),
                'default_basis' => $basis,
                'is_detention' => $isDetention,
                'is_parking' => $isParking,
                'sort_order' => $index + 1,
                'is_active' => true,
            ]);

            Narration::firstOrCreate(
                ['charge_head_id' => $head->id, 'text' => $name],
                ['is_active' => true]
            );
        }

        // Paid on the customer's behalf and billed to them at cost. Set here (not in the list above) so re-seeding never
        // undoes a change made on the Charge Heads screen to any other head.
        ChargeHead::whereIn('code', ['DO', 'CFS'])->update(['is_pass_through' => true]);
        ChargeHead::firstOrCreate(['code' => 'DUTY'], [
            'name' => 'Customs Duty (pass-through)', 'applies_to' => 'both', 'default_basis' => 'lumpsum', 'is_pass_through' => true, 'sort_order' => 0, 'is_active' => true,
        ]);
    }

    /** Vehicle types drawn from the client's fleet records, with weight capacity. */
    protected function seedVehicleTypes(): void
    {
        $types = [
            ['40 Ft Trailer', "40'", 20], ['20 Ft Trailer', "20'", 20],
            ['32 Ft Container', "32'", 16], ['24 Ft Taras', "24'", 21],
            ['22 Ft Taras', "22'", 15], ['15 MT Taras', null, 15],
            ['Full Body', null, 15], ['Truck-10', null, 10], ['Truck-12', null, 12],
            ['Truck-16', null, 16], ['Truck-24', null, 24],
        ];

        foreach ($types as [$name, $size, $capacity]) {
            VehicleType::updateOrCreate(['name' => $name], [
                'size' => $size,
                'weight_capacity_mt' => $capacity,
                'is_active' => true,
            ]);
        }
    }

    protected function seedDocumentTypes(): void
    {
        // The five originals that gate billing come from SOP Part 3.
        $types = [
            ['Receiving Challan', 'Operations', false, false, true],
            ['Cargo Manifest', 'Operations', false, true, true],
            ['Kalitala Parking Slip', 'Operations', false, false, true],
            ['CWC Parking Slip', 'Operations', false, false, true],
            ['Transporter / Vendor Bill', 'Finance', false, false, true],
            ['Export Invoice', 'Commercial', false, true, false],
            ['Export Packing List', 'Commercial', false, true, false],
            ['Tax Invoice', 'Finance', false, true, false],
            ['LUT Copy', 'Compliance', true, false, false],
            ['AD Code & IFSC Registration Letter', 'Compliance', false, false, false],
            ['Shipping Bill', 'Customs', false, false, false],
            ['Bill of Entry', 'Customs', false, false, false],
            ['HBL / AWB', 'Transport', false, false, false],
            ['Consignment Note (CN)', 'Transport', false, true, false],
            ['Lorry Receipt (LR)', 'Transport', false, true, false],
            ['E-Way Bill', 'Compliance', true, false, false],
            ['Fumigation Certificate', 'Compliance', true, false, false],
            ['Phytosanitary Certificate', 'Compliance', true, false, false],
            ['Certificate of Origin', 'Compliance', true, false, false],
            ['Pre-shipment Inspection Certificate', 'Compliance', true, false, false],
            ['Import Licence', 'Compliance', true, false, false],
            ['Customer PAN', 'KYC', false, false, false],
            ['Customer GST Certificate', 'KYC', false, false, false],
            ['Customer IEC', 'KYC', false, false, false],
            ['Driving Licence', 'Vehicle', true, false, false],
            ['RC Book', 'Vehicle', true, false, false],
            ['Vehicle Insurance', 'Vehicle', true, false, false],
            ['Fitness Certificate', 'Vehicle', true, false, false],
            ['Vehicle Permit', 'Vehicle', true, false, false],
        ];

        foreach ($types as [$name, $category, $hasExpiry, $generatable, $forBilling]) {
            DocumentType::updateOrCreate(['name' => $name], [
                'category' => $category,
                'has_expiry' => $hasExpiry,
                'is_generatable' => $generatable,
                'required_for_billing' => $forBilling,
                'is_active' => true,
            ]);
        }

        // Border documents do not exist on a domestic move.
        DocumentType::whereIn('name', ['Kalitala Parking Slip', 'CWC Parking Slip', 'Cargo Manifest'])
            ->update(['applies_domestic' => false]);
    }
}
