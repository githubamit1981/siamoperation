<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\AgentLedgerEntry;
use App\Models\BillingEntity;
use App\Models\BookingRequest;
use App\Models\CargoInsurance;
use App\Models\ChargeHead;
use App\Models\Consignee;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\DutyRate;
use App\Models\ExpenseEntry;
use App\Models\FinancialYear;
use App\Models\FreightRate;
use App\Models\HsnSacCode;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobStatusHistory;
use App\Models\Licence;
use App\Models\MasterShipment;
use App\Models\PortFreeTimeRule;
use App\Models\Vendor;
use App\Services\Accounts\AgentLedger;
use App\Services\Accounts\ExportRealisations;
use App\Services\Jobs\BlRelease;
use App\Services\Jobs\DutyEstimator;
use App\Services\Jobs\JobLegs;
use App\Services\Jobs\JobNumbering;
use App\Services\Jobs\MasterShipments;
use App\Services\Jobs\MilestoneService;
use App\Services\Quotations\FreightRates;
use App\Support\Iso6346;

/**
 * Illustrative sea, air, rail and multi-leg activity for the sample-data load: booked jobs with their containers, wagons and consignments,
 * master shipments, bills of lading, export stages, import clearance and duty, container detention, legs, insurance, licences,
 * realisation, freight rate cards, an overseas agent's account and a customer booking request. It is used by SampleActivitySeeder, which tracks
 * every record created here so that `siam:sample-data --purge` takes them all away again. All names, numbers and amounts are made up.
 */
trait SampleModeData
{
    private int $unitSeq = 100;

    private function modeData(): void
    {
        $fy = FinancialYear::where('is_current', true)->first();
        $entity = BillingEntity::where('short_code', 'SLPL')->first() ?? BillingEntity::firstOrFail();
        $usd = Currency::where('code', 'USD')->value('id');
        $inr = Currency::where('code', 'INR')->value('id');
        $customers = Customer::orderBy('id')->take(4)->get()->values();
        $consignee = Consignee::orderBy('id')->value('id');
        $hsn = HsnSacCode::where('type', 'hsn')->orderBy('id')->first();

        // ---- carriers and rates
        $line = $this->track(Vendor::create(['code' => 'SMPL-SEA', 'name' => 'Sample Ocean Line', 'approval_status' => 'approved', 'is_active' => true]));
        $airline = $this->track(Vendor::create(['code' => 'SMPL-AIR', 'name' => 'Sample Airlines Cargo', 'approval_status' => 'approved', 'is_active' => true]));
        $rail = $this->track(Vendor::create(['code' => 'SMPL-RLY', 'name' => 'Sample Rail Container Services', 'approval_status' => 'approved', 'is_active' => true]));

        $this->track(PortFreeTimeRule::create(['vendor_id' => $line->id, 'free_days' => 5, 'rate_per_day' => 2500, 'detention_free_days' => 7, 'detention_rate_per_day' => 1800, 'currency_id' => $inr, 'effective_from' => '2026-04-01', 'is_active' => true]));

        $cards = [
            ['sea', $line, 'per_20ft', $usd, 900, 1100, 150, 200, 'THC + BAF', 0, 18, 1, 27],
            ['sea', $line, 'per_40ft', $usd, 1600, 1950, 250, 320, 'THC + BAF', 0, 18, 1, 27],
            ['air', $airline, 'per_kg', $usd, 3.2, 3.9, 0.4, 0.55, 'Fuel + security', 300, 3, 3, 27],
            ['rail', $rail, 'per_wagon', $inr, 38000, 44000, 1500, 2200, 'Terminal handling', 0, 4, 1, 2],
        ];
        $cardModels = [];

        foreach ($cards as [$mode, $vendor, $basis, $currency, $buy, $sell, $sBuy, $sSell, $note, $min, $days, $from, $to]) {
            $cardModels[$basis] = $this->track(FreightRate::create([
                'operation_type' => $mode, 'vendor_id' => $vendor->id, 'origin_port_id' => $from, 'destination_port_id' => $to, 'basis' => $basis, 'currency_id' => $currency,
                'buy_rate' => $buy, 'sell_rate' => $sell, 'surcharge_buy' => $sBuy, 'surcharge_sell' => $sSell, 'surcharge_note' => $note, 'min_charge' => $min,
                'transit_days' => $days, 'valid_from' => '2026-09-01', 'valid_to' => '2027-03-31', 'is_active' => true, 'remarks' => 'Sample rate card',
            ]));
        }

        if ($hsn) {
            $this->track(DutyRate::create(['hsn_sac_code_id' => $hsn->id, 'bcd_percent' => 7.5, 'sws_percent' => 10, 'cess_percent' => 0, 'igst_percent' => 18, 'effective_from' => '2026-04-01', 'notes' => 'Sample duty rate', 'is_active' => true]));
        }

        $this->remember($entity, ['lut_no', 'lut_valid_from', 'lut_valid_to']);
        $entity->update(['lut_no' => 'AD190926SAMPLE01', 'lut_valid_from' => '2026-04-01', 'lut_valid_to' => now()->addDays(20)->toDateString()]);

        // ---- jobs
        $base = fn (array $a) => $a + [
            'job_date' => now()->subDays(12)->toDateString(), 'financial_year_id' => $fy?->id, 'billing_entity_id' => $entity->id, 'consignee_id' => $consignee, 'weight_type' => 'KGS',
            'currency_id' => $usd, 'exchange_rate' => 84.15, 'created_by' => $this->admin->id,
        ];

        // 1. Sea export, full containers, on a master bill with a second shipper
        $s1 = $this->sampleJob($base([
            'shipment_type' => 'export', 'operation_type' => 'sea', 'customer_id' => $customers[0]->id, 'incoterm_id' => 4, 'port_of_loading_id' => 1, 'port_of_discharge_id' => 27,
            'carrier_name' => 'Sample Ocean Line', 'vessel_name' => 'MV SAMPLE STAR', 'voyage_no' => '2641W', 'shipping_line_id' => $line->id, 'hbl_awb_cn_no' => 'SLSIN260901', 'hbl_awb_cn_date' => now()->subDays(6)->toDateString(),
            'item_details' => 'Transformer parts (sample)', 'gross_weight' => 38000, 'net_weight' => 36500, 'no_of_packages' => 120, 'packing_type' => 'Wooden cases', 'volume' => 52,
            'invoice_value' => 42000, 'fob_value' => 42000, 'sb_no' => '3456789', 'sb_date' => now()->subDays(9)->toDateString(), 'leo_date' => now()->subDays(7)->toDateString(),
            'cut_off_on' => now()->addDays(2)->toDateString(), 'etd' => now()->addDays(3)->toDateString(), 'eta' => now()->addDays(22)->toDateString(),
            'forwarding_note_on' => now()->subDays(10)->toDateString(), 'gate_in_on' => now()->subDays(8)->toDateString(), 'stuffing_on' => now()->subDays(8)->toDateString(),
            'vgm_no' => 'VGM/SL/0912', 'vgm_weight' => 38900, 'vgm_on' => now()->subDays(7)->toDateString(), 'status' => 'confirmed',
        ]));
        $u1 = $this->sampleUnit($s1, 'MSKU', '20GP', 19000, ['seal_no' => 'SL771201', 'unit_ref' => 'BKG-77120', 'equipment_out_on' => now()->subDays(10)->toDateString(), 'equipment_in_on' => now()->subDays(8)->toDateString(), 'depot_name' => 'Kolkata Empty Depot (sample)'], 4);
        $u2 = $this->sampleUnit($s1, 'MSKU', '20GP', 19000, ['seal_no' => 'SL771202', 'unit_ref' => 'BKG-77120', 'equipment_out_on' => now()->subDays(10)->toDateString(), 'depot_name' => 'Kolkata Empty Depot (sample)'], 3);

        $s2 = $this->sampleJob($base([
            'shipment_type' => 'export', 'operation_type' => 'sea', 'customer_id' => $customers[1]->id, 'incoterm_id' => 4, 'port_of_loading_id' => 1, 'port_of_discharge_id' => 27,
            'hbl_awb_cn_no' => 'SLSIN260902', 'hbl_awb_cn_date' => now()->subDays(6)->toDateString(), 'item_details' => 'Industrial paint, LCL (sample)', 'gross_weight' => 2400, 'no_of_packages' => 40, 'volume' => 6.5,
            'invoice_value' => 9500, 'sb_no' => '3456790', 'sb_date' => now()->subDays(8)->toDateString(), 'is_dangerous' => true, 'imo_class' => '3', 'un_number' => 'UN1263', 'status' => 'confirmed',
        ]));

        $master = $this->track(MasterShipment::create([
            'master_no' => 'MAEU-SAMPLE-2641', 'mode' => 'sea', 'carrier_id' => $line->id, 'carrier_name' => 'Sample Ocean Line', 'vessel_name' => 'MV SAMPLE STAR', 'voyage_no' => '2641W',
            'port_of_loading_id' => 1, 'port_of_discharge_id' => 27, 'etd' => now()->addDays(3)->toDateString(), 'eta' => now()->addDays(22)->toDateString(), 'cut_off_on' => now()->addDays(2)->toDateString(),
            'status' => 'open', 'remarks' => 'Sample master bill', 'created_by' => $this->admin->id,
        ]));
        app(MasterShipments::class)->attach($master, $s1->fresh());
        app(MasterShipments::class)->attach($master, $s2->fresh());

        $bl = app(BlRelease::class);
        $bl->step($s1->fresh(), 'issue', $this->admin, ['type' => 'original', 'on' => now()->subDays(5)->toDateString()]);
        $bl->step($s2->fresh(), 'issue', $this->admin, ['type' => 'telex', 'on' => now()->subDays(5)->toDateString()]);

        $realisation = app(ExportRealisations::class);
        $r1 = $this->track($realisation->open($s1->fresh(), $this->admin));
        $this->track($realisation->receive($r1->load('receipts', 'currency'), ['received_on' => now()->subDays(2)->toDateString(), 'amount' => 15000, 'exchange_rate' => 84.1, 'reference' => 'FIRC-SAMPLE-0091'], $this->admin));
        $r1->update(['bank_name' => 'Sample Bank, Kolkata', 'ad_code' => '0510001', 'drawback_amount' => 18250.5, 'rodtep_amount' => 9800]);

        // 3. Sea import with clearance, duty, port demurrage and a road leg
        $s3 = $this->sampleJob($base([
            'shipment_type' => 'import', 'operation_type' => 'sea', 'customer_id' => $customers[0]->id, 'incoterm_id' => 6, 'port_of_loading_id' => 32, 'port_of_discharge_id' => 2,
            'carrier_name' => 'Sample Ocean Line', 'vessel_name' => 'MV SAMPLE ARRIVAL', 'voyage_no' => '2638E', 'shipping_line_id' => $line->id, 'hbl_awb_cn_no' => 'SOL-HAM-8891', 'hbl_awb_cn_date' => now()->subDays(24)->toDateString(),
            'item_details' => 'CNC machine parts (sample)', 'hsn_sac_code_id' => $hsn?->id, 'gross_weight' => 22000, 'no_of_packages' => 18, 'volume' => 44, 'invoice_value' => 45000, 'fob_value' => 45000,
            'eta' => now()->subDays(10)->toDateString(), 'igm_no' => '2091456', 'igm_date' => now()->subDays(10)->toDateString(), 'discharge_on' => now()->subDays(9)->toDateString(),
            'be_no' => '7788123', 'be_date' => now()->subDays(7)->toDateString(), 'examination_on' => now()->subDays(5)->toDateString(), 'cfs_name' => 'Haldia CFS (sample)',
            'port_free_days' => 5, 'demurrage_per_day' => 2500, 'status' => 'under_clearance',
        ]));
        $this->sampleUnit($s3, 'HLCU', '40HC', 11000, ['seal_no' => 'H4471A', 'unit_ref' => 'BL SOL-HAM-8891', 'equipment_out_on' => now()->subDays(3)->toDateString(), 'depot_name' => 'Haldia Empty Depot (sample)'], 5);
        $this->sampleUnit($s3, 'HLCU', '40HC', 11000, ['seal_no' => 'H4471B', 'unit_ref' => 'BL SOL-HAM-8891'], 2);

        if ($hsn) {
            $estimate = app(DutyEstimator::class)->estimate($s3->fresh(), 180000, 25000, true);
            $s3->update(['duty_amount' => $estimate['total'], 'duty_paid_on' => now()->subDays(4)->toDateString(), 'out_of_charge_on' => now()->subDays(3)->toDateString()]);
            $this->expense($s3, 'DUTY', 'Customs duty paid on Bill of Entry 7788123', (float) $estimate['total'], 'approved', null);
        }

        $bl->step($s3->fresh(), 'issue', $this->admin, ['type' => 'original', 'on' => now()->subDays(20)->toDateString()]);
        $bl->step($s3->fresh(), 'release', $this->admin, ['on' => now()->subDays(12)->toDateString()]);

        $leg = app(JobLegs::class)->add($s3->fresh(), 'road', 'Haldia port to consignee factory', $this->admin);
        $this->track($leg);
        $leg->update(['loading_point_id' => \App\Models\Location::orderBy('id')->value('id'), 'status' => 'confirmed', 'etd' => now()->addDay()->toDateString()]);
        $this->sampleUnit($leg, 'WB', '', 22, ['transporter_id' => Vendor::transporters()->where('is_active', true)->orderBy('id')->value('id'), 'weight_type' => 'MTS'], 1, 'WB23AB4567');

        // 4. Air export and 5. air import
        $a1 = $this->sampleJob($base([
            'shipment_type' => 'export', 'operation_type' => 'air', 'customer_id' => $customers[1]->id, 'incoterm_id' => 2, 'port_of_loading_id' => 3, 'port_of_discharge_id' => 27, 'carrier_name' => 'Sample Airlines Cargo',
            'mawb_no' => '176-12345675', 'hbl_awb_cn_no' => 'SLAWB260904', 'hbl_awb_cn_date' => now()->subDays(5)->toDateString(), 'item_details' => 'Electronic modules (sample)', 'gross_weight' => 480, 'no_of_packages' => 12, 'volume' => 3.2,
            'invoice_value' => 18000, 'sb_no' => '3456801', 'sb_date' => now()->subDays(6)->toDateString(), 'leo_date' => now()->subDays(5)->toDateString(), 'shipped_on_board_on' => now()->subDays(4)->toDateString(), 'status' => 'in_transit',
        ]));
        $this->sampleUnit($a1, 'PMC', '', 480, ['unit_ref' => 'SA 402'], 4, 'PMC-30112');
        $airMaster = $this->track(MasterShipment::create(['master_no' => '176-12345675', 'mode' => 'air', 'carrier_id' => $airline->id, 'carrier_name' => 'Sample Airlines Cargo', 'vessel_name' => 'SA 402', 'port_of_loading_id' => 3, 'port_of_discharge_id' => 27, 'etd' => now()->subDays(4)->toDateString(), 'status' => 'departed', 'remarks' => 'Sample master airway bill', 'created_by' => $this->admin->id]));
        app(MasterShipments::class)->attach($airMaster, $a1->fresh());
        $bl->step($a1->fresh(), 'issue', $this->admin, ['type' => 'telex', 'on' => now()->subDays(4)->toDateString()]);
        $bl->step($a1->fresh(), 'release', $this->admin, ['on' => now()->subDays(3)->toDateString()]);
        $this->track($realisation->open($a1->fresh(), $this->admin));

        $a2 = $this->sampleJob($base([
            'shipment_type' => 'import', 'operation_type' => 'air', 'customer_id' => $customers[2]->id, 'incoterm_id' => 6, 'port_of_loading_id' => 27, 'port_of_discharge_id' => 3, 'carrier_name' => 'Sample Airlines Cargo',
            'mawb_no' => '176-98765430', 'hbl_awb_cn_no' => 'SLAWB260905', 'item_details' => 'Lab instruments (sample)', 'hsn_sac_code_id' => $hsn?->id, 'gross_weight' => 220, 'no_of_packages' => 6, 'volume' => 1.5, 'invoice_value' => 12500,
            'be_no' => '7788150', 'be_date' => now()->subDays(2)->toDateString(), 'status' => 'under_clearance', 'eta' => now()->subDays(3)->toDateString(),
        ]));
        $this->sampleUnit($a2, 'PMC', '', 220, ['unit_ref' => 'SA 611'], 3, 'PMC-88120');

        // 6. Rail export and 7. rail import
        $r = $this->sampleJob($base([
            'shipment_type' => 'export', 'operation_type' => 'rail', 'customer_id' => $customers[2]->id, 'incoterm_id' => 4, 'port_of_loading_id' => 1, 'port_of_discharge_id' => 2, 'carrier_name' => 'Sample Rail Container Services',
            'rake_no' => 'RK-2609', 'item_details' => 'Steel sections (sample)', 'gross_weight' => 62000, 'no_of_packages' => 300, 'invoice_value' => 30000, 'sb_no' => '3456820', 'sb_date' => now()->subDays(3)->toDateString(), 'status' => 'confirmed',
        ]));
        $this->sampleUnit($r, 'WGN', '', 62000, ['unit_ref' => 'RR-778812'], 2, 'WGN 3300 1201');
        $ri = $this->sampleJob($base([
            'shipment_type' => 'import', 'operation_type' => 'rail', 'customer_id' => $customers[3]->id, 'incoterm_id' => 6, 'port_of_loading_id' => 2, 'port_of_discharge_id' => 1, 'carrier_name' => 'Sample Rail Container Services',
            'rake_no' => 'RK-2611', 'item_details' => 'Fertiliser bags (sample)', 'gross_weight' => 58000, 'no_of_packages' => 1160, 'invoice_value' => 21000, 'status' => 'confirmed',
        ]));
        $this->sampleUnit($ri, 'WGN', '', 58000, ['unit_ref' => 'RR-990031'], 1, 'WGN 3300 2210');

        // ---- costs, insurance, licence, agent account
        $this->expense($s1, 'OFRT', 'Ocean freight, 2 x 20GP Kolkata to Singapore (sample)', 2 * 900 * 84.15, 'approved', $line);
        $this->expense($s1, 'CFS', 'CFS handling and stuffing (sample)', 21500, 'submitted', null);
        $this->expense($s3, 'OFRT', 'Ocean freight Hamburg to Haldia (sample)', 2 * 2100 * 84.15, 'submitted', $line);
        $this->expense($a1, 'AFRT', 'Air freight 533.5 kg chargeable (sample)', 533.5 * 3.2 * 84.15, 'draft', $airline);

        foreach ([[$s1, 'MC/2026/SMPL/0417', 3300000, 'ICC (A)'], [$s3, 'MC/2026/SMPL/0402', 4100000, 'ICC (A)']] as [$job, $policy, $sum, $clauses]) {
            $this->track(CargoInsurance::create(['job_id' => $job->id, 'insurer' => 'Sample General Insurance', 'policy_no' => $policy, 'clauses' => $clauses, 'sum_insured' => $sum, 'currency_id' => $inr, 'premium' => round($sum * 0.0009, 2),
                'covered_from' => now()->subDays(12)->toDateString(), 'covered_to' => $job->eta ? \Illuminate\Support\Carbon::parse($job->eta)->addDays(10)->toDateString() : now()->addDays(30)->toDateString(), 'created_by' => $this->admin->id]));
        }

        $licence = $this->track(Licence::create(['type' => 'advance_auth', 'licence_no' => '0310SAMPLE01', 'customer_id' => $customers[0]->id, 'issued_on' => now()->subMonths(8)->toDateString(), 'valid_to' => now()->addDays(45)->toDateString(),
            'import_limit_inr' => 8000000, 'export_obligation_inr' => 12000000, 'remarks' => 'Sample licence', 'created_by' => $this->admin->id]));
        $s1->update(['licence_id' => $licence->id]);
        $s3->update(['licence_id' => $licence->id]);

        $agent = $this->track(Agent::create(['code' => 'AGT-SG1', 'name' => 'Singapore Freight Agent (sample)', 'country_id' => Country::where('iso2', 'SG')->value('id'), 'is_coloader' => true, 'currency_id' => $usd, 'sanction_status' => 'clear', 'approval_status' => 'approved', 'is_active' => true]));
        $ledger = app(AgentLedger::class);

        foreach ([['freight_billed', 2400, 'INV-SG-1187', 'Freight on SLSIN260901'], ['agent_charges', 380, 'SG-DN-552', 'Destination handling'], ['payment_received', 1500, 'TT-SG-0912', 'Part payment'], ['profit_share', 620, null, 'Profit share, 30%']] as [$category, $amount, $ref, $narration]) {
            $this->track($ledger->record($agent, ['entry_date' => now()->subDays(3)->toDateString(), 'category' => $category, 'currency_id' => $usd, 'amount' => $amount, 'exchange_rate' => 84.15, 'job_id' => $s1->id, 'reference' => $ref, 'narration' => $narration], $this->admin));
        }

        // ---- a freight quotation built from the rate cards, and a customer booking request
        $quotation = $this->quotation([
            'quotation_no' => $this->quotationNo($entity->id, $fy?->id), 'billing_entity_id' => $entity->id, 'financial_year_id' => $fy?->id, 'quotation_date' => now()->subDays(2)->toDateString(), 'valid_until' => now()->addDays(28)->toDateString(),
            'direction' => 'sale', 'customer_id' => $customers[3]->id, 'operation_type' => 'sea', 'shipment_type' => 'export', 'loading_point' => 'Kolkata', 'delivery_point' => 'Singapore', 'terms' => 'Sample quotation from the freight rate cards.',
        ], [], 1, $usd);
        app(FreightRates::class)->addTo($quotation->fresh(), $cardModels['per_20ft'], 2);

        $this->track(BookingRequest::create(['customer_id' => $customers[3]->id, 'requested_by' => $this->admin->id, 'operation_type' => 'sea', 'shipment_type' => 'export', 'loading_point' => 'Kolkata port', 'delivery_point' => 'Singapore',
            'cargo_description' => 'Tea in bags, 1 x 20GP (sample)', 'weight' => 18.5, 'weight_type' => 'MTS', 'vehicles_needed' => 1, 'ready_on' => now()->addDays(8)->toDateString(), 'contact_name' => 'Sample Contact', 'contact_phone' => '+91 90000 00000', 'notes' => 'Sample booking request', 'status' => 'new']));

        // an issued invoice from the main sample load also shows its e-invoice reference
        if ($invoice = Invoice::whereIn('status', ['issued', 'part_paid', 'paid'])->where('type', 'tax')->orderBy('id')->first()) {
            $invoice->update(['irn' => hash('sha256', 'sample-irn-' . $invoice->id), 'irn_ack_no' => '112610000000' . $invoice->id, 'irn_ack_on' => $invoice->invoice_date?->toDateString()]);
        }
    }

    /** A job with its number, status history and (to be purged) the job itself. */
    private function sampleJob(array $attributes): Job
    {
        $entity = BillingEntity::find($attributes['billing_entity_id']);
        $fy = FinancialYear::find($attributes['financial_year_id']);
        $job = $this->track(Job::create($attributes + ['job_no' => JobNumbering::next($entity, $fy, $attributes['shipment_type'], $attributes['operation_type']), 'remarks' => 'SAMPLE record: illustrative only.']));
        $this->track(JobStatusHistory::create(['job_id' => $job->id, 'to_status' => $job->status, 'reason' => 'Sample data', 'changed_by' => $this->admin->id]));

        return $job;
    }

    /** A container, wagon or consignment on a job, with its milestone chain started: the first few milestones are completed. */
    private function sampleUnit(Job $job, string $prefix, string $size, float $weight, array $extra, int $done, ?string $number = null): \App\Models\JobVehicle
    {
        if ($number === null) {
            $body = $prefix . str_pad((string) (++$this->unitSeq + 700000), 6, '0', STR_PAD_LEFT);
            $number = $body . Iso6346::checkDigit($body);
        }

        $unit = $this->track($job->vehicles()->create($extra + ['vehicle_no' => $number, 'vehicle_size' => $size ?: null, 'weight' => $weight, 'weight_type' => 'KGS', 'status' => 'in_transit']));
        $job->update(['no_of_vehicles' => $job->vehicles()->count()]);
        app(MilestoneService::class)->applyToVehicle($unit);

        foreach ($unit->milestones()->orderBy('sequence')->take($done)->get() as $i => $milestone) {
            app(MilestoneService::class)->complete($milestone, now()->subDays(max(1, $done - $i + 1))->toDateString(), null, null, null, $this->admin->id);
        }

        return $unit;
    }

    private function expense(Job $job, string $head, string $narration, float $amount, string $status, ?Vendor $vendor): void
    {
        $expense = new ExpenseEntry([
            'job_id' => $job->id, 'charge_head_id' => ChargeHead::where('code', $head)->value('id'), 'vendor_id' => $vendor?->id, 'narration_text' => $narration, 'basis' => 'lumpsum', 'quantity' => 1,
            'rate' => round($amount, 2), 'currency_id' => Currency::where('code', 'INR')->value('id'), 'exchange_rate' => 1, 'status' => $status, 'created_by' => $this->admin->id,
        ]);
        $expense->recalculate();

        if ($status === 'approved') {
            $expense->approved_by = $this->admin->id;
            $expense->approved_at = now();
        }

        $expense->save();
        $this->track($expense);
    }
}
