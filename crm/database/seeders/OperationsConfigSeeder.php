<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\Currency;
use App\Models\DetentionRule;
use App\Models\DocumentChecklistItem;
use App\Models\DocumentChecklistTemplate;
use App\Models\DocumentType;
use App\Models\Incoterm;
use App\Models\MilestoneTemplate;
use App\Models\MilestoneTemplateItem;
use App\Models\Port;
use App\Models\TradeLane;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class OperationsConfigSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedMilestoneTemplates();
        $this->seedDocumentChecklists();
        $this->seedTradeLanes();
        $this->seedStarterChecklists();
        $this->seedDetentionRules();
    }

    /**
     * A starting checklist for every kind of job that had none (import, domestic, the other road lanes, sea, air, rail),
     * so every lane has document control from day one. They are STARTERS built from the documents the site already knows:
     * Operations should review each list against the client's real paperwork. Existing templates and items are never
     * changed, and a lane that already has a checklist keeps it.
     */
    protected function seedStarterChecklists(): void
    {
        // name => [operation type, shipment type, lane codes it is given to, [document, mandatory, blocks billing]]
        $starters = [
            'Road Export - Nepal, Bhutan and other lanes (starter)' => ['road', 'export', ['IN-NP-ROAD-EXP', 'IN-BT-ROAD-EXP'], [
                ['Export Invoice', true, false], ['Export Packing List', true, false], ['Tax Invoice', true, false], ['LUT Copy', true, false],
                ['Lorry Receipt (LR)', true, false], ['Shipping Bill', true, false], ['E-Way Bill', true, false],
                ['Receiving Challan', true, true], ['Cargo Manifest', true, true], ['Transporter / Vendor Bill', true, true],
            ]],
            'Road Import - into India (starter)' => ['road', 'import', ['BD-IN-ROAD-IMP'], [
                ['Export Invoice', true, false], ['Export Packing List', true, false], ['Bill of Entry', true, false], ['Tax Invoice', true, false],
                ['Lorry Receipt (LR)', true, false], ['E-Way Bill', true, false],
                ['Receiving Challan', true, true], ['Cargo Manifest', true, true], ['Transporter / Vendor Bill', true, true],
            ]],
            'Road - Domestic (starter)' => ['road', 'domestic', ['IN-IN-ROAD-DOM'], [
                ['Tax Invoice', true, false], ['Lorry Receipt (LR)', true, false], ['E-Way Bill', true, false],
                ['Receiving Challan', true, true], ['Transporter / Vendor Bill', true, true],
            ]],
            'Sea Export (starter)' => ['sea', 'export', ['IN-LK-SEA-EXP', 'IN-SG-SEA-EXP', 'IN-NL-SEA-EXP'], [
                ['Export Invoice', true, false], ['Export Packing List', true, false], ['Shipping Bill', true, false], ['HBL / AWB', true, false],
                ['Tax Invoice', true, false], ['LUT Copy', true, false], ['Certificate of Origin', false, false],
            ]],
            'Air Export (starter)' => ['air', 'export', ['IN-BD-AIR-EXP'], [
                ['Export Invoice', true, false], ['Export Packing List', true, false], ['Shipping Bill', true, false], ['HBL / AWB', true, false],
                ['Tax Invoice', true, false], ['LUT Copy', true, false],
            ]],
            'Rail Export (starter)' => ['rail', 'export', [], [
                ['Export Invoice', true, false], ['Export Packing List', true, false], ['Shipping Bill', true, false], ['Consignment Note (CN)', true, false],
                ['Tax Invoice', true, false], ['LUT Copy', true, false],
            ]],
        ];

        foreach ($starters as $name => [$operation, $shipment, $laneCodes, $documents]) {
            $template = DocumentChecklistTemplate::firstOrCreate(['name' => $name], ['operation_type' => $operation, 'shipment_type' => $shipment, 'is_active' => true]);

            if ($template->wasRecentlyCreated) {
                foreach ($documents as $index => [$document, $mandatory, $blocksBilling]) {
                    if ($type = DocumentType::where('name', $document)->first()) {
                        DocumentChecklistItem::firstOrCreate(
                            ['document_checklist_template_id' => $template->id, 'document_type_id' => $type->id],
                            ['is_mandatory' => $mandatory, 'blocks_billing' => $blocksBilling, 'sort_order' => $index + 1]
                        );
                    }
                }
            }

            TradeLane::whereIn('code', $laneCodes)->whereNull('document_checklist_template_id')->update(['document_checklist_template_id' => $template->id]);
        }
    }

    protected function seedMilestoneTemplates(): void
    {
        foreach ($this->templates() as $definition) {
            $template = MilestoneTemplate::updateOrCreate(
                ['name' => $definition['name']],
                [
                    'operation_type' => $definition['operation_type'],
                    'shipment_type' => $definition['shipment_type'],
                    'description' => $definition['description'] ?? null,
                    'is_default' => $definition['is_default'] ?? false,
                    'is_active' => true,
                ]
            );

            foreach ($definition['items'] as $index => $item) {
                MilestoneTemplateItem::updateOrCreate(
                    ['milestone_template_id' => $template->id, 'sequence' => $index + 1],
                    [
                        'code' => $item['code'],
                        'name' => $item['name'],
                        'captures_time' => $item['time'] ?? false,
                        'captures_reference' => isset($item['reference']),
                        'reference_label' => $item['reference'] ?? null,
                        'is_mandatory' => $item['mandatory'] ?? true,
                        'alert_after_hours' => $item['alert_hours'] ?? null,
                        'planned_offset_days' => $item['offset'] ?? null,
                        'is_detention_start' => $item['detention_start'] ?? false,
                        'is_detention_end' => $item['detention_end'] ?? false,
                    ]
                );
            }
        }
    }

    /**
     * The road chain is the SOP Part 1 sequence for India -> Bangladesh via
     * Petrapole. Detention is flagged to run Kalitala entry -> unloading, which
     * is how the client's own detention sheet computes it.
     */
    protected function templates(): array
    {
        return [
            [
                'name' => 'Road Export - India to Bangladesh (Petrapole/Benapole)',
                'operation_type' => 'road',
                'shipment_type' => 'export',
                'description' => 'SOP Part 1 vehicle loading and border sequence.',
                'is_default' => true,
                'items' => [
                    ['code' => 'placement', 'name' => 'Vehicle Placement at Loading Point', 'offset' => 0, 'alert_hours' => 48],
                    ['code' => 'reporting', 'name' => 'Vehicle Reporting', 'offset' => 1, 'alert_hours' => 48],
                    ['code' => 'loading', 'name' => 'Loading Completed', 'offset' => 1, 'alert_hours' => 48],
                    ['code' => 'cn_issue', 'name' => 'CN Issued', 'offset' => 2, 'alert_hours' => 48],
                    ['code' => 'release', 'name' => 'Released from Factory', 'offset' => 2, 'alert_hours' => 72],
                    ['code' => 'kt_entry', 'name' => 'Kalitala (KT) Entry', 'reference' => 'Kalitala Entry Serial No', 'offset' => 5, 'alert_hours' => 72, 'detention_start' => true],
                    ['code' => 'cwc_entry', 'name' => 'CWC / Central Entry', 'offset' => 7, 'alert_hours' => 72],
                    ['code' => 'customs_clearance', 'name' => 'Indian Customs Clearance (LEO)', 'time' => true, 'offset' => 8, 'alert_hours' => 48],
                    ['code' => 'export', 'name' => 'Export / Border Crossing', 'offset' => 9, 'alert_hours' => 48],
                    ['code' => 'bnd_entry', 'name' => 'Benapole (BND) Entry', 'offset' => 10, 'alert_hours' => 48],
                    ['code' => 'unloading', 'name' => 'Unloading at Benapole', 'offset' => 11, 'detention_end' => true],
                ],
            ],
            [
                'name' => 'Road Export - India to Nepal (Raxaul/Birgunj)',
                'operation_type' => 'road',
                'shipment_type' => 'export',
                'items' => [
                    ['code' => 'placement', 'name' => 'Vehicle Placement at Loading Point', 'offset' => 0],
                    ['code' => 'reporting', 'name' => 'Vehicle Reporting', 'offset' => 1],
                    ['code' => 'loading', 'name' => 'Loading Completed', 'offset' => 1],
                    ['code' => 'cn_issue', 'name' => 'CN Issued', 'offset' => 2],
                    ['code' => 'release', 'name' => 'Released from Factory', 'offset' => 2],
                    ['code' => 'kt_entry', 'name' => 'Border Parking Entry', 'reference' => 'Parking Serial No', 'offset' => 5, 'detention_start' => true],
                    ['code' => 'customs_clearance', 'name' => 'Indian Customs Clearance (LEO)', 'time' => true, 'offset' => 7],
                    ['code' => 'export', 'name' => 'Export / Border Crossing', 'offset' => 8],
                    ['code' => 'bnd_entry', 'name' => 'Birgunj Entry', 'offset' => 9],
                    ['code' => 'unloading', 'name' => 'Unloading at Destination', 'offset' => 10, 'detention_end' => true],
                ],
            ],
            [
                'name' => 'Sea Export - Generic',
                'operation_type' => 'sea',
                'shipment_type' => 'export',
                'is_default' => true,
                'items' => [
                    ['code' => 'booking_confirmed', 'name' => 'Carrier Booking Confirmed', 'offset' => 0],
                    ['code' => 'empty_pickup', 'name' => 'Empty Container Pickup', 'offset' => 2],
                    ['code' => 'stuffing', 'name' => 'Stuffing / Loading Completed', 'offset' => 3],
                    ['code' => 'cfs_gate_in', 'name' => 'CFS / Port Gate In', 'offset' => 4, 'detention_start' => true],
                    ['code' => 'customs_clearance', 'name' => 'Customs Clearance (LEO)', 'time' => true, 'offset' => 5],
                    ['code' => 'sob', 'name' => 'Shipped On Board', 'reference' => 'B/L No', 'offset' => 6],
                    ['code' => 'sailed', 'name' => 'Vessel Sailed', 'offset' => 6],
                    ['code' => 'arrival', 'name' => 'Arrival at Port of Discharge', 'offset' => 20],
                    ['code' => 'unloading', 'name' => 'Delivered at Destination', 'offset' => 25, 'detention_end' => true],
                ],
            ],
            [
                'name' => 'Air Export - Generic',
                'operation_type' => 'air',
                'shipment_type' => 'export',
                'is_default' => true,
                'items' => [
                    ['code' => 'booking_confirmed', 'name' => 'Airline Booking Confirmed', 'offset' => 0],
                    ['code' => 'pickup', 'name' => 'Cargo Pickup', 'offset' => 1],
                    ['code' => 'warehouse_in', 'name' => 'Airport Warehouse In', 'offset' => 1, 'detention_start' => true],
                    ['code' => 'customs_clearance', 'name' => 'Customs Clearance (LEO)', 'time' => true, 'offset' => 2],
                    ['code' => 'awb_issued', 'name' => 'AWB Issued', 'reference' => 'MAWB No', 'offset' => 2],
                    ['code' => 'departed', 'name' => 'Flight Departed', 'offset' => 3],
                    ['code' => 'arrival', 'name' => 'Arrival at Destination Airport', 'offset' => 4],
                    ['code' => 'unloading', 'name' => 'Delivered to Consignee', 'offset' => 6, 'detention_end' => true],
                ],
            ],
            [
                'name' => 'Rail Export - Generic',
                'operation_type' => 'rail',
                'shipment_type' => 'export',
                'is_default' => true,
                'items' => [
                    ['code' => 'rake_indent', 'name' => 'Rake Indent Placed', 'offset' => 0],
                    ['code' => 'loading', 'name' => 'Wagon Loading Completed', 'offset' => 2],
                    ['code' => 'icd_gate_in', 'name' => 'ICD Gate In', 'offset' => 3, 'detention_start' => true],
                    ['code' => 'customs_clearance', 'name' => 'Customs Clearance (LEO)', 'time' => true, 'offset' => 4],
                    ['code' => 'rake_departed', 'name' => 'Rake Departed', 'reference' => 'Rake No', 'offset' => 5],
                    ['code' => 'arrival', 'name' => 'Arrival at Destination Terminal', 'offset' => 9],
                    ['code' => 'unloading', 'name' => 'Unloading Completed', 'offset' => 10, 'detention_end' => true],
                ],
            ],
            [
                'name' => 'Road Import - India from Bangladesh',
                'operation_type' => 'road',
                'shipment_type' => 'import',
                'items' => [
                    ['code' => 'placement', 'name' => 'Vehicle Placement at Origin', 'offset' => 0],
                    ['code' => 'loading', 'name' => 'Loading at Origin', 'offset' => 1],
                    ['code' => 'bnd_entry', 'name' => 'Benapole Departure', 'offset' => 2],
                    ['code' => 'import_border', 'name' => 'Petrapole Entry', 'offset' => 3, 'detention_start' => true],
                    ['code' => 'be_filed', 'name' => 'Bill of Entry Filed', 'reference' => 'B.E. No', 'offset' => 4],
                    ['code' => 'customs_clearance', 'name' => 'Indian Customs Clearance (OOC)', 'time' => true, 'offset' => 6],
                    ['code' => 'unloading', 'name' => 'Delivered to Consignee', 'offset' => 8, 'detention_end' => true],
                ],
            ],
            [
                // A move that stays inside India: no border, customs or detention clock.
                // The codes `release` and `unloading` are the ones the milestone
                // service reads to move a job to in-transit and delivered.
                'name' => 'Road - Domestic (India)',
                'operation_type' => 'road',
                'shipment_type' => 'domestic',
                'description' => 'Inland road consignment covered by an LR; no border milestones.',
                'is_default' => true,
                'items' => [
                    ['code' => 'placement', 'name' => 'Vehicle Placement at Loading Point', 'offset' => 0, 'alert_hours' => 48],
                    ['code' => 'reporting', 'name' => 'Vehicle Reporting', 'offset' => 1, 'alert_hours' => 48],
                    ['code' => 'loading', 'name' => 'Loading Completed', 'offset' => 1, 'alert_hours' => 48],
                    ['code' => 'lr_issue', 'name' => 'LR Issued', 'offset' => 2, 'alert_hours' => 48],
                    ['code' => 'release', 'name' => 'Released / Dispatched', 'offset' => 2, 'alert_hours' => 72],
                    ['code' => 'unloading', 'name' => 'Delivered at Destination', 'offset' => 4],
                ],
            ],
            ...self::moreModeTemplates(),
        ];
    }

    /**
     * Chains for the kinds of job that had none: rail import and domestic, sea import and air import. Without one, the
     * units on such a job (wagons, containers, consignments) could not be tracked, the job never moved on by itself and
     * no detention clock started. Starters built from the existing chains: Operations should review them on the
     * Templates screen. Departure codes (rake_departed, sailed, departed) put a unit in transit; `unloading` delivers it.
     */
    public static function moreModeTemplates(): array
    {
        return [
            [
                'name' => 'Rail Import - Generic',
                'operation_type' => 'rail',
                'shipment_type' => 'import',
                'description' => 'Wagons of an import rake: arrival at the ICD, customs clearance and delivery.',
                'is_default' => true,
                'items' => [
                    ['code' => 'rake_departed', 'name' => 'Rake Departed from Origin', 'offset' => 0],
                    ['code' => 'arrival', 'name' => 'Rake Arrived at ICD', 'offset' => 4, 'alert_hours' => 48, 'detention_start' => true],
                    ['code' => 'be_filed', 'name' => 'Bill of Entry Filed', 'reference' => 'Bill of Entry No', 'offset' => 5, 'alert_hours' => 48],
                    ['code' => 'customs_clearance', 'name' => 'Customs Clearance (OOC)', 'time' => true, 'offset' => 6, 'alert_hours' => 48],
                    ['code' => 'release', 'name' => 'Released from ICD', 'offset' => 7, 'alert_hours' => 48],
                    ['code' => 'unloading', 'name' => 'Delivered to Consignee', 'offset' => 9, 'detention_end' => true],
                ],
            ],
            [
                'name' => 'Rail - Domestic (India)',
                'operation_type' => 'rail',
                'shipment_type' => 'domestic',
                'description' => 'Wagons moved inside India on a railway receipt; no customs milestones.',
                'is_default' => true,
                'items' => [
                    ['code' => 'rake_indent', 'name' => 'Rake Indent Placed', 'offset' => 0],
                    ['code' => 'loading', 'name' => 'Wagon Loading Completed', 'offset' => 2, 'alert_hours' => 48],
                    ['code' => 'rr_issued', 'name' => 'Railway Receipt (RR) Issued', 'reference' => 'RR No', 'offset' => 2],
                    ['code' => 'rake_departed', 'name' => 'Rake Departed', 'offset' => 3, 'alert_hours' => 48],
                    ['code' => 'arrival', 'name' => 'Arrival at Destination Terminal', 'offset' => 6, 'detention_start' => true],
                    ['code' => 'unloading', 'name' => 'Unloading Completed', 'offset' => 7, 'detention_end' => true],
                ],
            ],
            [
                'name' => 'Sea Import - Generic',
                'operation_type' => 'sea',
                'shipment_type' => 'import',
                'description' => 'Containers arriving by sea: vessel arrival, delivery order, customs clearance and delivery.',
                'is_default' => true,
                'items' => [
                    ['code' => 'sailed', 'name' => 'Vessel Sailed from Origin', 'offset' => 0],
                    ['code' => 'arrival', 'name' => 'Vessel Arrived at Port', 'offset' => 15, 'alert_hours' => 48, 'detention_start' => true],
                    ['code' => 'do_received', 'name' => 'Delivery Order Received', 'reference' => 'DO No', 'offset' => 16, 'alert_hours' => 48],
                    ['code' => 'be_filed', 'name' => 'Bill of Entry Filed', 'reference' => 'Bill of Entry No', 'offset' => 16, 'alert_hours' => 48],
                    ['code' => 'customs_clearance', 'name' => 'Customs Clearance (OOC)', 'time' => true, 'offset' => 18, 'alert_hours' => 48],
                    ['code' => 'release', 'name' => 'Port / CFS Gate Out', 'offset' => 19, 'alert_hours' => 48],
                    ['code' => 'unloading', 'name' => 'Delivered to Consignee', 'offset' => 20, 'detention_end' => true],
                    ['code' => 'empty_return', 'name' => 'Empty Container Returned', 'offset' => 22, 'mandatory' => false],
                ],
            ],
            [
                'name' => 'Air Import - Generic',
                'operation_type' => 'air',
                'shipment_type' => 'import',
                'description' => 'Consignments arriving by air: arrival, customs clearance and delivery.',
                'is_default' => true,
                'items' => [
                    ['code' => 'departed', 'name' => 'Flight Departed from Origin', 'offset' => 0],
                    ['code' => 'arrival', 'name' => 'Arrived at Destination Airport', 'offset' => 1, 'alert_hours' => 24],
                    ['code' => 'warehouse_in', 'name' => 'Airport Warehouse In', 'offset' => 1, 'alert_hours' => 24, 'detention_start' => true],
                    ['code' => 'be_filed', 'name' => 'Bill of Entry Filed', 'reference' => 'Bill of Entry No', 'offset' => 2, 'alert_hours' => 24],
                    ['code' => 'customs_clearance', 'name' => 'Customs Clearance (OOC)', 'time' => true, 'offset' => 3, 'alert_hours' => 24],
                    ['code' => 'unloading', 'name' => 'Delivered to Consignee', 'offset' => 4, 'detention_end' => true],
                ],
            ],
        ];
    }

    protected function seedDocumentChecklists(): void
    {
        $template = DocumentChecklistTemplate::updateOrCreate(
            ['name' => 'Road Export - India to Bangladesh'],
            ['operation_type' => 'road', 'shipment_type' => 'export', 'is_active' => true]
        );

        $documents = [
            ['Export Invoice', true, false],
            ['Export Packing List', true, false],
            ['Tax Invoice', true, false],
            ['LUT Copy', true, false],
            ['Consignment Note (CN)', true, false],
            ['Lorry Receipt (LR)', true, false],
            ['Shipping Bill', true, false],
            // SOP Part 3 - originals that must be in hand before billing.
            ['Receiving Challan', true, true],
            ['Cargo Manifest', true, true],
            ['Kalitala Parking Slip', true, true],
            ['CWC Parking Slip', true, true],
            ['Transporter / Vendor Bill', true, true],
        ];

        foreach ($documents as $index => [$name, $mandatory, $blocksBilling]) {
            $type = DocumentType::where('name', $name)->first();

            if (! $type) {
                continue;
            }

            DocumentChecklistItem::updateOrCreate(
                ['document_checklist_template_id' => $template->id, 'document_type_id' => $type->id],
                ['is_mandatory' => $mandatory, 'blocks_billing' => $blocksBilling, 'sort_order' => $index + 1]
            );
        }
    }

    protected function seedTradeLanes(): void
    {
        $country = fn (string $iso2) => Country::where('iso2', $iso2)->value('id');
        $port = fn (string $name) => Port::where('name', $name)->value('id');
        $template = fn (string $name) => MilestoneTemplate::where('name', $name)->value('id');
        $checklist = DocumentChecklistTemplate::where('name', 'Road Export - India to Bangladesh')->value('id');
        $fob = Incoterm::where('code', 'FOB')->value('id');
        $cif = Incoterm::where('code', 'CIF')->value('id');

        $lanes = [
            [
                'name' => 'India (Petrapole) to Bangladesh (Benapole) - Road Export',
                'code' => 'IN-BD-ROAD-EXP',
                'origin' => 'IN', 'origin_port' => 'Petrapole Land Customs Station',
                'destination' => 'BD', 'destination_port' => 'Benapole Land Port',
                'operation_type' => 'road', 'shipment_type' => 'export',
                'template' => 'Road Export - India to Bangladesh (Petrapole/Benapole)',
                'checklist' => $checklist, 'transit_days' => 11, 'incoterm' => $fob,
            ],
            [
                'name' => 'Bangladesh (Benapole) to India (Petrapole) - Road Import',
                'code' => 'BD-IN-ROAD-IMP',
                'origin' => 'BD', 'origin_port' => 'Benapole Land Port',
                'destination' => 'IN', 'destination_port' => 'Petrapole Land Customs Station',
                'operation_type' => 'road', 'shipment_type' => 'import',
                'template' => 'Road Import - India from Bangladesh',
                'checklist' => null, 'transit_days' => 8, 'incoterm' => $cif,
            ],
            [
                'name' => 'India (Raxaul) to Nepal (Birgunj) - Road Export',
                'code' => 'IN-NP-ROAD-EXP',
                'origin' => 'IN', 'origin_port' => 'Raxaul Land Customs Station',
                'destination' => 'NP', 'destination_port' => 'Birgunj Dry Port',
                'operation_type' => 'road', 'shipment_type' => 'export',
                'template' => 'Road Export - India to Nepal (Raxaul/Birgunj)',
                'checklist' => null, 'transit_days' => 10, 'incoterm' => $fob,
            ],
            [
                'name' => 'India (Jaigaon) to Bhutan (Phuentsholing) - Road Export',
                'code' => 'IN-BT-ROAD-EXP',
                'origin' => 'IN', 'origin_port' => 'Jaigaon Land Customs Station',
                'destination' => 'BT', 'destination_port' => 'Phuentsholing Land Port',
                'operation_type' => 'road', 'shipment_type' => 'export',
                'template' => 'Road Export - India to Nepal (Raxaul/Birgunj)',
                'checklist' => null, 'transit_days' => 9, 'incoterm' => $fob,
            ],
            [
                'name' => 'India (Kolkata) to Sri Lanka (Colombo) - Sea Export',
                'code' => 'IN-LK-SEA-EXP',
                'origin' => 'IN', 'origin_port' => 'Kolkata Port',
                'destination' => 'LK', 'destination_port' => 'Colombo Port',
                'operation_type' => 'sea', 'shipment_type' => 'export',
                'template' => 'Sea Export - Generic',
                'checklist' => null, 'transit_days' => 14, 'incoterm' => $cif,
            ],
            [
                'name' => 'India (Kolkata) to Singapore - Sea Export',
                'code' => 'IN-SG-SEA-EXP',
                'origin' => 'IN', 'origin_port' => 'Kolkata Port',
                'destination' => 'SG', 'destination_port' => 'Port of Singapore',
                'operation_type' => 'sea', 'shipment_type' => 'export',
                'template' => 'Sea Export - Generic',
                'checklist' => null, 'transit_days' => 12, 'incoterm' => $cif,
            ],
            [
                'name' => 'India (Kolkata) to Netherlands (Rotterdam) - Sea Export',
                'code' => 'IN-NL-SEA-EXP',
                'origin' => 'IN', 'origin_port' => 'Kolkata Port',
                'destination' => 'NL', 'destination_port' => 'Port of Rotterdam',
                'operation_type' => 'sea', 'shipment_type' => 'export',
                'template' => 'Sea Export - Generic',
                'checklist' => null, 'transit_days' => 28, 'incoterm' => $cif,
            ],
            [
                'name' => 'India (Kolkata) to Bangladesh (Dhaka) - Air Export',
                'code' => 'IN-BD-AIR-EXP',
                'origin' => 'IN', 'origin_port' => 'Kolkata (Netaji Subhas Chandra Bose) Airport',
                'destination' => 'BD', 'destination_port' => 'Dhaka (Hazrat Shahjalal) Airport',
                'operation_type' => 'air', 'shipment_type' => 'export',
                'template' => 'Air Export - Generic',
                'checklist' => null, 'transit_days' => 4, 'incoterm' => $cif,
            ],
            [
                'name' => 'India - Domestic Road',
                'code' => 'IN-IN-ROAD-DOM',
                'origin' => 'IN', 'origin_port' => '',
                'destination' => 'IN', 'destination_port' => '',
                'operation_type' => 'road', 'shipment_type' => 'domestic',
                'template' => 'Road - Domestic (India)',
                'checklist' => null, 'transit_days' => 4, 'incoterm' => null,
            ],
        ];

        foreach ($lanes as $lane) {
            // A checklist chosen for the lane since the last seeding is kept.
            $lane['checklist'] = TradeLane::where('code', $lane['code'])->value('document_checklist_template_id') ?? $lane['checklist'];

            TradeLane::updateOrCreate(['code' => $lane['code']], [
                'name' => $lane['name'],
                'origin_country_id' => $country($lane['origin']),
                'origin_port_id' => $port($lane['origin_port']),
                'destination_country_id' => $country($lane['destination']),
                'destination_port_id' => $port($lane['destination_port']),
                'operation_type' => $lane['operation_type'],
                'shipment_type' => $lane['shipment_type'],
                'milestone_template_id' => $template($lane['template']),
                'document_checklist_template_id' => $lane['checklist'],
                'default_incoterm_id' => $lane['incoterm'],
                'transit_days' => $lane['transit_days'],
                'is_active' => true,
            ]);
        }
    }

    /**
     * Baseline slabs observed in the client's TRANSPORT COST sheet:
     * 2 free days, then days 1-5, then day 6 to unloading. The billable card
     * runs at the customer rate and the payable card at the transporter rate;
     * the gap between them is the detention margin.
     */
    protected function seedDetentionRules(): void
    {
        $inr = Currency::where('code', 'INR')->value('id');
        $lane = TradeLane::where('code', 'IN-BD-ROAD-EXP')->value('id');
        $from = Carbon::create(2020, 4, 1);

        $rules = [
            [
                'name' => 'Default - Billable to customer (Bangladesh road)',
                'side' => DetentionRule::SIDE_BILLABLE,
                'free_days' => 2, 'slab1_days' => 5,
                'slab1_rate_per_day' => 3000, 'slab2_rate_per_day' => 3500,
                'trade_lane_id' => $lane,
            ],
            [
                'name' => 'Default - Payable to transporter (Bangladesh road)',
                'side' => DetentionRule::SIDE_PAYABLE,
                'free_days' => 2, 'slab1_days' => 5,
                'slab1_rate_per_day' => 2000, 'slab2_rate_per_day' => 2000,
                'trade_lane_id' => $lane,
            ],
            [
                'name' => 'Fallback - Billable to customer',
                'side' => DetentionRule::SIDE_BILLABLE,
                'free_days' => 2, 'slab1_days' => 5,
                'slab1_rate_per_day' => 3000, 'slab2_rate_per_day' => 3500,
                'trade_lane_id' => null,
            ],
            [
                'name' => 'Fallback - Payable to transporter',
                'side' => DetentionRule::SIDE_PAYABLE,
                'free_days' => 2, 'slab1_days' => 5,
                'slab1_rate_per_day' => 2000, 'slab2_rate_per_day' => 2000,
                'trade_lane_id' => null,
            ],
        ];

        foreach ($rules as $rule) {
            DetentionRule::updateOrCreate(
                ['name' => $rule['name']],
                $rule + ['currency_id' => $inr, 'effective_from' => $from, 'is_active' => true]
            );
        }
    }
}
