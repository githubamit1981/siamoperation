<?php

namespace Database\Seeders;

use App\Models\BillingEntity;
use App\Models\Cargo;
use App\Models\ChargeHead;
use App\Models\Consignee;
use App\Models\ExpenseEntry;
use App\Models\Country;
use App\Models\CountryState;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\FinancialYear;
use App\Models\HsnSacCode;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\Location;
use App\Models\LrRegister;
use App\Models\NumberSequence;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\TradeLane;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Models\Vendor;
use App\Services\CostSheets\CostSheetBuilder;
use App\Services\Detention\DetentionCalculator;
use App\Services\Jobs\MilestoneService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample operating data so the dashboards, registers and the detention engine
 * have something to show on a fresh install. Shapes and names follow the
 * client's own transport record.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $india = Country::where('iso2', 'IN')->first();
        $bangladesh = Country::where('iso2', 'BD')->first();
        $wb = CountryState::where('name', 'West Bengal')->first();
        $delhi = CountryState::where('name', 'Delhi')->first();
        $inr = Currency::where('code', 'INR')->first();
        $usd = Currency::where('code', 'USD')->first();
        $entity = BillingEntity::where('short_code', 'SLPL')->first();
        $fy = FinancialYear::where('is_current', true)->first();
        $lane = TradeLane::where('code', 'IN-BD-ROAD-EXP')->first();
        $creator = User::where('email', 'admin@example.com')->first();

        $customers = [
            ['EPT01', 'Eastern Port Terminals', 'Kolkata', $wb, '19AABCP1234A1Z5'],
            ['NFP01', 'Northfield Power Projects', 'New Delhi', $delhi, '07AAACN2002N1ZQ'],
            ['DCW01', 'Delta Civil Works Ltd', 'Kolkata', $wb, '19AAACD3003D1ZD'],
            ['VEL01', 'Voltline Electricals Pvt Ltd', 'Kolkata', $wb, '19AAFCP9876H1Z2'],
        ];

        foreach ($customers as [$code, $name, $city, $state, $gstin]) {
            Customer::updateOrCreate(['code' => $code], [
                'name' => $name,
                'city' => $city,
                'country_id' => $india?->id,
                'country_state_id' => $state?->id,
                'gstin' => $gstin,
                'currency_id' => $inr?->id,
                'credit_limit' => 5000000,
                'credit_days' => 45,
                'preferred_billing_entity_id' => $entity?->id,
                'approval_status' => 'approved',
                'is_active' => true,
            ]);
        }

        $vendors = [
            ['BB01', 'Border Link Roadways', true, false],
            ['MNG01', 'Meridian Carriers', true, false],
            ['TNL01', 'TNL / Flywing Transport', true, false],
            ['RGS01', 'Highway Star Transport', true, false],
            ['JVK01', 'JVK Carriers', true, false],
            ['KTP01', 'Kalitala Parking Services', false, true],
            ['CWC01', 'Central Warehousing Corporation', false, true],
            ['MMI01', 'MMI Clearing Agents', false, false],
        ];

        foreach ($vendors as [$code, $name, $isTransporter, $isParking]) {
            Vendor::updateOrCreate(['code' => $code], [
                'name' => $name,
                'city' => 'Kolkata',
                'country_id' => $india?->id,
                'country_state_id' => $wb?->id,
                'is_transporter' => $isTransporter,
                'is_parking_vendor' => $isParking,
                'tds_percent' => $isTransporter ? 1 : 0,
                'payment_terms_days' => 30,
                'approval_status' => 'approved',
                'is_active' => true,
            ]);
        }

        $consignees = [
            ['Benapole Trading House', $bangladesh, 'EPT01', 'Benapole', null, null],
            ['Rampal Power Project', $bangladesh, 'NFP01', 'Benapole', null, null],
            // Domestic parties carry a GSTIN, because the LR prints one.
            [
                'GREENFIELD FEEDS PVT LTD. ODISHA', $india, null, 'Bhadrak', '21AADCG4004G1ZD',
                'C/O SRI KRUASHNA FEEDS,394/18936/192227, BASUDEBPUR TAHASIL, P,S. KASLAMARINO,BIDELPUR, BHADRAK ,ODISHA - 756164,',
            ],
            [
                'GREENFIELD FEEDS PVT LTD ODISHA-WEST BENGAL', $india, null, 'Malda', '19AADCG4004G1ZY',
                'WARE HOUSE NO.15,MOUZA JUANJRA,JLNO.101,NARYANPUR,MALDA, WB-732141',
            ],
        ];

        foreach ($consignees as [$name, $country, $customerCode, $city, $gstin, $address]) {
            Consignee::updateOrCreate(['name' => $name], [
                'customer_id' => $customerCode ? Customer::where('code', $customerCode)->value('id') : null,
                'country_id' => $country?->id,
                'city' => $city,
                'gstin' => $gstin,
                'address' => $address,
                'approval_status' => 'approved',
                'is_active' => true,
            ]);
        }

        $locations = [
            ['PCT Sahibabad', 'Sahibabad', $delhi, true, false],
            ['Jangalpur, Howrah', 'Howrah', $wb, true, false],
            ['Joka, Kolkata', 'Kolkata', $wb, true, false],
            ['Benapole', 'Benapole', null, false, true],
            ['Bongaon / Kalitala', 'Bongaon', $wb, false, false],
        ];

        foreach ($locations as [$name, $city, $state, $isLoading, $isDelivery]) {
            Location::updateOrCreate(['name' => $name], [
                'city' => $city,
                'country_id' => $state ? $india?->id : $bangladesh?->id,
                'country_state_id' => $state?->id,
                'is_loading_point' => $isLoading,
                'is_delivery_point' => $isDelivery,
                'is_transhipment_point' => $name === 'Bongaon / Kalitala',
                'is_active' => true,
            ]);
        }

        $hsn = HsnSacCode::where('code', '84305020')->first();

        foreach ([['Spare Parts', 'Wooden Box'], ['Wire Rope', 'Cartons'], ['DG Set', 'Nos'], ['Steel Structure', 'Nos']] as [$name, $packing]) {
            Cargo::updateOrCreate(['name' => $name], [
                'hsn_sac_code_id' => $hsn?->id,
                'default_packing_type' => $packing,
                'policy' => 'free',
                'is_active' => true,
            ]);
        }

        foreach ([['RAMPAL', 'EPT01', '20HTR1550'], ['GENERAL', 'DCW01', null]] as [$name, $customerCode, $orderNo]) {
            Project::updateOrCreate(['name' => $name], [
                'customer_id' => Customer::where('code', $customerCode)->value('id'),
                'order_no' => $orderNo,
                'approval_status' => 'approved',
                'is_active' => true,
            ]);
        }

        $taras = VehicleType::where('name', '15 MT Taras')->first();
        $trailer = VehicleType::where('name', '40 Ft Trailer')->first();
        $bharat = Vendor::where('code', 'BB01')->first();
        $mangalam = Vendor::where('code', 'MNG01')->first();

        $fleet = [
            ['DL1M6615', $taras, $bharat], ['HR55X0127', $taras, $bharat],
            ['DL1M6541', $taras, $bharat], ['BR01GH1448', $taras, $mangalam],
            ['UP42AT9555', $taras, $mangalam], ['WB25M4715', $trailer, $bharat],
            ['NL01AG3083', $trailer, $mangalam], ['GJ39T9328', $trailer, $bharat],
        ];

        foreach ($fleet as [$no, $type, $vendor]) {
            Vehicle::updateOrCreate(['vehicle_no' => $no], [
                'vehicle_type_id' => $type?->id,
                'vendor_id' => $vendor?->id,
                'insurance_expiry' => Carbon::today()->addDays(rand(-20, 300)),
                'fitness_expiry' => Carbon::today()->addDays(rand(10, 400)),
                'permit_expiry' => Carbon::today()->addDays(rand(-10, 365)),
                'is_active' => true,
            ]);
        }

        foreach ([['Ramesh Yadav', '9800011111'], ['Sukhdev Singh', '9800022222'], ['Abdul Karim', '9800033333']] as [$name, $mobile]) {
            Driver::updateOrCreate(['name' => $name], [
                'mobile' => $mobile,
                'licence_no' => 'WB' . rand(1000000, 9999999),
                'licence_expiry' => Carbon::today()->addDays(rand(-30, 500)),
                'is_active' => true,
            ]);
        }

        $this->seedJobs($entity, $fy, $lane, $creator, $inr, $usd);
    }

    protected function seedJobs($entity, $fy, $lane, $creator, $inr, $usd): void
    {
        if (Job::count() > 0) {
            return;
        }

        $milestones = app(MilestoneService::class);
        $detention = app(DetentionCalculator::class);

        $pct = Customer::where('code', 'EPT01')->first();
        $bhel = Customer::where('code', 'NFP01')->first();
        $itd = Customer::where('code', 'DCW01')->first();
        $rampal = Project::where('name', 'RAMPAL')->first();
        $bharat = Vendor::where('code', 'BB01')->first();
        $mangalam = Vendor::where('code', 'MNG01')->first();
        $spares = Cargo::where('name', 'Spare Parts')->first();
        $loading = Location::where('name', 'PCT Sahibabad')->first();
        $delivery = Location::where('name', 'Benapole')->first();
        $benapole = Consignee::where('name', 'Benapole Trading House')->first();
        $taras = VehicleType::where('name', '15 MT Taras')->first();

        // Four jobs at different points in the lifecycle, so the dashboard and
        // the registers each have something meaningful to display.
        $definitions = [
            [
                'customer' => $pct, 'project' => $rampal, 'transporter' => $bharat,
                'days_ago' => 40, 'status' => 'billing_pending', 'progress' => 11,
                'vehicles' => [['DL1M6615', 'Ramesh Yadav', '9800011111'], ['HR55X0127', 'Sukhdev Singh', '9800022222']],
            ],
            [
                'customer' => $bhel, 'project' => $rampal, 'transporter' => $bharat,
                'days_ago' => 22, 'status' => 'in_transit', 'progress' => 7,
                'vehicles' => [['DL1M6541', 'Abdul Karim', '9800033333']],
            ],
            [
                'customer' => $itd, 'project' => null, 'transporter' => $mangalam,
                'days_ago' => 9, 'status' => 'in_transit', 'progress' => 5,
                'vehicles' => [['BR01GH1448', 'Ramesh Yadav', '9800011111'], ['UP42AT9555', 'Sukhdev Singh', '9800022222']],
            ],
            [
                'customer' => $pct, 'project' => $rampal, 'transporter' => $mangalam,
                'days_ago' => 3, 'status' => 'confirmed', 'progress' => 2,
                'vehicles' => [['NL01AG3083', 'Abdul Karim', '9800033333']],
            ],
        ];

        $lrSerial = 2223001;

        foreach ($definitions as $definition) {
            $jobDate = Carbon::today()->subDays($definition['days_ago']);

            // Drawn from the real sequence so the counter advances and the
            // first job booked by a user cannot collide with the demo data.
            $jobNo = \App\Services\Jobs\JobNumbering::next($entity, $fy, 'export', 'road');

            $job = Job::create([
                'job_no' => $jobNo,
                'job_date' => $jobDate,
                'financial_year_id' => $fy?->id,
                'billing_entity_id' => $entity?->id,
                'shipment_type' => 'export',
                'operation_type' => 'road',
                'customer_id' => $definition['customer']?->id,
                'consignee_id' => $benapole?->id,
                'billing_to_customer_id' => $definition['customer']?->id,
                'project_id' => $definition['project']?->id,
                'trade_lane_id' => $lane?->id,
                'milestone_template_id' => $lane?->milestone_template_id,
                'cargo_id' => $spares?->id,
                'item_details' => 'Project cargo - spare parts',
                'gross_weight' => 37.5,
                'net_weight' => 36.2,
                'weight_type' => 'MTS',
                'no_of_packages' => 240,
                'packing_type' => 'Wooden Box',
                'invoice_value' => 2850000,
                'fob_value' => 2850000,
                'currency_id' => $inr?->id,
                'exchange_rate' => 1,
                'loading_point_id' => $loading?->id,
                'delivery_point_id' => $delivery?->id,
                'transporter_id' => $definition['transporter']?->id,
                'no_of_vehicles' => count($definition['vehicles']),
                'sb_no' => (string) rand(3900000, 3999999),
                'sb_date' => $jobDate->copy()->addDays(6),
                'coo_required' => true,
                'status' => $definition['status'],
                'created_by' => $creator?->id,
            ]);

            foreach ($definition['vehicles'] as [$vehicleNo, $driverName, $driverMobile]) {
                $vehicle = Vehicle::where('vehicle_no', $vehicleNo)->first();

                $jobVehicle = JobVehicle::create([
                    'job_id' => $job->id,
                    'vehicle_id' => $vehicle?->id,
                    'vehicle_no' => $vehicleNo,
                    'vehicle_type_id' => $vehicle?->vehicle_type_id ?? $taras?->id,
                    'transporter_id' => $definition['transporter']?->id,
                    'driver_name' => $driverName,
                    'driver_mobile' => $driverMobile,
                    'weight' => 18.7,
                    'weight_type' => 'MTS',
                    'no_of_packages' => 120,
                    'lr_no' => (string) $lrSerial,
                    'lr_date' => $jobDate->copy()->addDays(1),
                    'loading_point_id' => $loading?->id,
                    'delivery_point_id' => $delivery?->id,
                    'status' => 'planned',
                ]);

                // The register owns LR numbers, so the vehicle's number has a
                // register row behind it, attached to this truck and job.
                LrRegister::create([
                    'lr_no' => (string) $lrSerial,
                    'serial_no' => $lrSerial,
                    'billing_entity_id' => $job->billing_entity_id,
                    'issued_on' => $jobDate->copy()->addDays(1),
                    'job_vehicle_id' => $jobVehicle->id,
                    'job_id' => $job->id,
                    'lr_date' => $jobDate->copy()->addDays(1),
                    'status' => 'issued',
                    'remarks' => 'Demo data',
                ]);
                $lrSerial++;

                $milestones->applyToVehicle($jobVehicle);
                $jobVehicle->load('milestones');

                // Walk the chain forward to the point this job has reached.
                foreach ($jobVehicle->milestones->take($definition['progress']) as $milestone) {
                    $offset = $milestone->templateItem?->planned_offset_days ?? $milestone->sequence;

                    $milestones->complete(
                        $milestone,
                        $jobDate->copy()->addDays($offset)->toDateString(),
                        null,
                        $milestone->code === 'kt_entry' ? (string) rand(30, 90) : null,
                        null,
                        $creator?->id
                    );
                }

                $detention->calculateForVehicle($jobVehicle->fresh(['milestones.templateItem', 'job', 'vehicleType']));
            }

            $this->seedMoneyTrail($job, $creator);
        }
    }

    /**
     * Gives the furthest-along jobs a quotation, booked costs and a cost sheet,
     * so the finance screens have something real to show on a fresh install.
     */
    protected function seedMoneyTrail(Job $job, ?User $creator): void
    {
        $job->loadMissing('vehicles');

        if ($job->vehicles->isEmpty()) {
            return;
        }

        $vehicleCount = $job->vehicles->count();
        $transport = ChargeHead::where('code', 'TRANS')->first();
        $clearance = ChargeHead::where('code', 'CLEAR')->first();
        $loading = ChargeHead::where('code', 'LOAD')->first();

        // Sale rates the customer agreed, held as a quotation on the job.
        $quotation = Quotation::create([
            'quotation_no' => NumberSequence::nextFor('quotation', $job->billing_entity_id, $job->financial_year_id, null, [
                'prefix' => 'QT', 'padding' => 4, 'format' => '{PREFIX}{FYC}/{SEQ}',
            ]),
            'version' => 1,
            'billing_entity_id' => $job->billing_entity_id,
            'financial_year_id' => $job->financial_year_id,
            'quotation_date' => $job->job_date->copy()->subDays(7),
            'valid_until' => $job->job_date->copy()->addDays(30),
            'direction' => 'sale',
            'customer_id' => $job->customer_id,
            'trade_lane_id' => $job->trade_lane_id,
            'operation_type' => $job->operation_type,
            'shipment_type' => $job->shipment_type,
            'cargo_id' => $job->cargo_id,
            'currency_id' => $job->currency_id,
            'exchange_rate' => 1,
            'status' => 'converted',
            'decided_at' => $job->job_date->copy()->subDays(5),
            'created_by' => $creator?->id,
        ]);

        $saleLines = [
            [$transport, 'Transportation Charges', 66000],
            [$clearance, 'Customs Clearance Charges', 3300],
            [$loading, 'Loading Charges', 600],
        ];

        foreach ($saleLines as $i => [$head, $description, $rate]) {
            $amount = $rate * $vehicleCount;

            $quotation->lines()->create([
                'charge_head_id' => $head?->id,
                'description' => $description,
                'basis' => 'per_vehicle',
                'quantity' => $vehicleCount,
                'rate' => $rate,
                'currency_id' => $job->currency_id,
                'exchange_rate' => 1,
                'amount' => $amount,
                'amount_inr' => $amount,
                'sort_order' => $i,
            ]);
        }

        $quotation->update([
            'subtotal' => $quotation->lines()->sum('amount'),
            'grand_total' => $quotation->lines()->sum('amount'),
        ]);

        $job->update(['quotation_id' => $quotation->id]);

        // Buy-side cost, approved so it reaches the cost sheet.
        $costLines = [
            [$transport, 60000, 'approved'],
            [$clearance, 3000, 'approved'],
            [$loading, 500, 'submitted'],
        ];

        foreach ($costLines as [$head, $rate, $status]) {
            $expense = new ExpenseEntry([
                'job_id' => $job->id,
                'charge_head_id' => $head?->id,
                'vendor_id' => $job->transporter_id,
                'narration_text' => $head?->name,
                'basis' => 'per_vehicle',
                'quantity' => $vehicleCount,
                'rate' => $rate,
                'currency_id' => $job->currency_id,
                'exchange_rate' => 1,
                'status' => $status,
                'created_by' => $creator?->id,
                'approved_by' => $status === 'approved' ? $creator?->id : null,
                'approved_at' => $status === 'approved' ? now() : null,
            ]);

            $expense->recalculate();
            $expense->save();
        }

        // Only the jobs far enough along get a sheet.
        if (in_array($job->status, ['billing_pending', 'billed'], true)) {
            app(CostSheetBuilder::class)->buildFor($job, $creator?->id);
        }
    }
}
