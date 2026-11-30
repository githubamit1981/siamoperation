<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\Bank;
use App\Models\Cargo;
use App\Models\ChargeHead;
use App\Models\Consignee;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\DetentionRule;
use App\Models\DocumentType;
use App\Models\Driver;
use App\Models\HsnSacCode;
use App\Models\Incoterm;
use App\Models\Location;
use App\Models\Narration;
use App\Models\Port;
use App\Models\Project;
use App\Models\TransportRate;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Models\Vendor;

/**
 * Declarative definition of every master-data screen: which model backs it,
 * which columns the list shows, and which fields the form offers. One
 * controller then serves them all, so adding a master is a config change.
 */
class MasterRegistry
{
    /**
     * Which permission module (see PermissionRegistry) governs each master's display group. A role's
     * "Master Data" rights are granted separately per group, e.g. Fleet without Rates.
     */
    public const PERMISSION_GROUPS = [
        'Parties' => 'masters_parties',
        'Fleet' => 'masters_fleet',
        'Rates' => 'masters_rates',
        'Finance' => 'masters_finance',
        'Operations' => 'masters_operations',
        'Reference' => 'masters_reference',
        'Company' => 'masters_company',
    ];

    public static function all(): array
    {
        $masters = [
            'customers' => [
                'label' => 'Customers', 'description' => 'Companies you invoice, with GSTIN, credit terms and compliance status.', 'singular' => 'Customer', 'icon' => 'building',
                'model' => Customer::class, 'group' => 'Parties', 'documents' => true, 'approvable' => true,
                'search' => ['name', 'code', 'gstin', 'pan'],
                'with' => ['country', 'state'],
                'columns' => [
                    'code' => 'Code', 'name' => 'Name', 'city' => 'City',
                    'gstin' => 'GSTIN', 'credit_days' => 'Credit days',
                ],
                'fields' => [
                    'code' => ['label' => 'Customer code', 'type' => 'auto-code', 'rules' => 'nullable|string|max:30', 'sequence' => ['type' => 'customer', 'prefix' => 'SLPLC', 'format' => '{PREFIX}{SEQ}', 'padding' => 3]],
                    'name' => ['label' => 'Customer name', 'rules' => 'required|string|max:191'],
                    'address' => ['label' => 'Address', 'type' => 'textarea', 'rules' => 'nullable|string|max:500'],
                    'country_id' => ['label' => 'Country', 'type' => 'select', 'options' => Country::class, 'rules' => 'nullable|exists:countries,id'],
                    'country_state_id' => ['label' => 'State', 'type' => 'geo-state', 'rules' => 'nullable|string|max:191'],
                    'city' => ['label' => 'City', 'type' => 'geo-city', 'rules' => 'nullable|string|max:120'],
                    'pincode' => ['label' => 'PIN code', 'rules' => 'nullable|string|max:20'],
                    'gstin' => ['label' => 'GSTIN', 'rules' => 'nullable|string|max:20|gstin'],
                    'pan' => ['label' => 'PAN', 'rules' => 'nullable|string|max:20|pan'],
                    'udyam_no' => ['label' => 'Udyam (MSME) number, e.g. UDYAM-WB-10-0039729', 'rules' => 'nullable|string|max:30|udyam'],
                    'msme_category' => ['label' => 'MSME category (as on the Udyam certificate)', 'type' => 'enum', 'placeholder' => 'Select category', 'options' => \App\Support\TaxIds::MSME_CATEGORIES, 'rules' => 'nullable|in:micro,small,medium|required_with:udyam_no'],
                    'iec' => ['label' => 'IEC', 'rules' => 'nullable|string|max:20'],
                    'email' => ['label' => 'Email', 'type' => 'email', 'rules' => 'nullable|email|max:191'],
                    'phone' => ['label' => 'Phone', 'rules' => 'nullable|string|max:40'],
                    'credit_limit' => ['label' => 'Credit limit', 'type' => 'number', 'rules' => 'nullable|numeric|min:0'],
                    'credit_days' => ['label' => 'Credit days', 'type' => 'number', 'rules' => 'nullable|integer|min:0|max:365'],
                    'default_gta_option' => ['label' => 'Transport bills: GST option (empty = reverse charge 5%)', 'type' => 'enum', 'options' => \App\Models\InvoiceCategory::GTA_OPTIONS, 'rules' => 'nullable|in:rcm5,fwd5,fwd12'],
                    'account_manager_id' => ['label' => 'Account manager (shown to the customer on their portal dashboard)', 'type' => 'select', 'options' => \App\Models\User::class,
                        'where' => ['customer_id' => null, 'vendor_id' => null, 'is_active' => true], 'rules' => 'nullable|exists:users,id,customer_id,NULL,vendor_id,NULL'],
                    'kyc_verified_on' => ['label' => 'KYC verified on (enter once PAN, GST and IEC have been checked; leave empty until then)', 'type' => 'date', 'rules' => 'nullable|date'],
                    'dsr_daily' => ['label' => 'Send the status report by email', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'dsr_frequency' => ['label' => 'Status report: how often', 'type' => 'enum', 'options' => ['daily' => 'Every day', 'weekly' => 'Once a week'], 'rules' => 'nullable|in:daily,weekly'],
                    'dsr_weekday' => ['label' => 'Status report: day (when weekly)', 'type' => 'enum', 'options' => Customer::WEEKDAYS, 'rules' => 'nullable|integer|between:1,7'],
                    'dsr_recipients' => ['label' => 'Status report: more addresses (up to 4, separated by commas)', 'rules' => 'nullable|string|max:500'],
                    'dsr_email' => ['label' => 'Status report email address', 'type' => 'email', 'rules' => 'nullable|required_if:dsr_daily,1|email|max:191'],
                    'sanction_status' => ['label' => 'Compliance status', 'type' => 'enum', 'options' => ['clear' => 'Clear', 'restricted' => 'Restricted', 'blocked' => 'Blocked'], 'rules' => 'required|in:clear,restricted,blocked'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            // Doubles as the general counterparty list: a Lorry Receipt names
            // parties from here as consignor as well as consignee.
            'consignees' => [
                'label' => 'Consignees & Parties', 'description' => 'Receiving parties and LR consignors, linked to a customer where needed.', 'singular' => 'Party', 'icon' => 'person-badge',
                'model' => Consignee::class, 'group' => 'Parties', 'documents' => true, 'approvable' => true,
                'search' => ['name', 'gstin'], 'with' => ['customer', 'country'],
                'columns' => ['name' => 'Name', 'gstin' => 'GSTIN', 'customer.name' => 'Customer', 'country.name' => 'Country', 'city' => 'City'],
                'fields' => [
                    'name' => ['label' => 'Party name', 'rules' => 'required|string|max:191'],
                    'customer_id' => ['label' => 'Linked customer', 'type' => 'select', 'options' => Customer::class, 'rules' => 'nullable|exists:customers,id'],
                    'address' => ['label' => 'Address', 'type' => 'textarea', 'rules' => 'nullable|string|max:500'],
                    'country_id' => ['label' => 'Country', 'type' => 'select', 'options' => Country::class, 'rules' => 'nullable|exists:countries,id'],
                    'country_state_id' => ['label' => 'State', 'type' => 'geo-state', 'rules' => 'nullable|string|max:191'],
                    'city' => ['label' => 'City', 'type' => 'geo-city', 'rules' => 'nullable|string|max:120'],
                    'pincode' => ['label' => 'PIN code', 'rules' => 'nullable|string|max:20'],
                    'gstin' => ['label' => 'GSTIN', 'rules' => 'nullable|string|max:20|gstin'],
                    'pan' => ['label' => 'PAN', 'rules' => 'nullable|string|max:20|pan'],
                    'udyam_no' => ['label' => 'Udyam (MSME) number, e.g. UDYAM-WB-10-0039729', 'rules' => 'nullable|string|max:30|udyam'],
                    'msme_category' => ['label' => 'MSME category (as on the Udyam certificate)', 'type' => 'enum', 'placeholder' => 'Select category', 'options' => \App\Support\TaxIds::MSME_CATEGORIES, 'rules' => 'nullable|in:micro,small,medium|required_with:udyam_no'],
                    'email' => ['label' => 'Email', 'type' => 'email', 'rules' => 'nullable|email|max:191'],
                    'phone' => ['label' => 'Phone', 'rules' => 'nullable|string|max:40'],
                    'sanction_status' => ['label' => 'Compliance status', 'type' => 'enum', 'options' => ['clear' => 'Clear', 'restricted' => 'Restricted', 'blocked' => 'Blocked'], 'rules' => 'required|in:clear,restricted,blocked'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'vendors' => [
                'label' => 'Vendors & Transporters', 'description' => 'Suppliers you pay: transporters, parking yards and CHAs, with bank and TDS details.', 'singular' => 'Vendor', 'icon' => 'truck-front',
                'model' => Vendor::class, 'group' => 'Parties', 'documents' => true, 'approvable' => true,
                'search' => ['name', 'code', 'gstin'], 'with' => ['country', 'state'],
                'columns' => ['code' => 'Code', 'name' => 'Name', 'gstin' => 'GSTIN', 'is_transporter' => 'Transporter', 'payment_terms_days' => 'Terms'],
                'fields' => [
                    'code' => ['label' => 'Vendor code', 'type' => 'auto-code', 'rules' => 'nullable|string|max:30', 'sequence' => ['type' => 'vendor', 'prefix' => 'SLPLV', 'format' => '{PREFIX}{SEQ}', 'padding' => 3]],
                    'name' => ['label' => 'Vendor name', 'rules' => 'required|string|max:191'],
                    'address' => ['label' => 'Address', 'type' => 'textarea', 'rules' => 'nullable|string|max:500'],
                    'country_id' => ['label' => 'Country', 'type' => 'select', 'options' => Country::class, 'rules' => 'nullable|exists:countries,id'],
                    'country_state_id' => ['label' => 'State', 'type' => 'geo-state', 'rules' => 'nullable|string|max:191'],
                    'city' => ['label' => 'City', 'type' => 'geo-city', 'rules' => 'nullable|string|max:120'],
                    'pincode' => ['label' => 'PIN code', 'rules' => 'nullable|string|max:20'],
                    'gstin' => ['label' => 'GSTIN', 'rules' => 'nullable|string|max:20|gstin'],
                    'pan' => ['label' => 'PAN', 'rules' => 'nullable|string|max:20|pan'],
                    'udyam_no' => ['label' => 'Udyam (MSME) number, e.g. UDYAM-WB-10-0039729', 'rules' => 'nullable|string|max:30|udyam'],
                    'msme_category' => ['label' => 'MSME category (as on the Udyam certificate)', 'type' => 'enum', 'placeholder' => 'Select category', 'options' => \App\Support\TaxIds::MSME_CATEGORIES, 'rules' => 'nullable|in:micro,small,medium|required_with:udyam_no'],
                    'email' => ['label' => 'Email', 'type' => 'email', 'rules' => 'nullable|email|max:191'],
                    'phone' => ['label' => 'Phone', 'rules' => 'nullable|string|max:40'],
                    'is_transporter' => ['label' => 'Acts as transporter', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'is_parking_vendor' => ['label' => 'Acts as parking vendor', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'is_cha' => ['label' => 'Acts as CHA', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'bank_name' => ['label' => 'Bank name', 'rules' => 'nullable|string|max:191'],
                    'bank_account' => ['label' => 'Account number', 'rules' => 'nullable|string|max:40'],
                    'bank_ifsc' => ['label' => 'IFSC', 'rules' => 'nullable|string|max:20'],
                    'bank_micr' => ['label' => 'MICR code', 'rules' => 'nullable|string|max:20'],
                    'tds_percent' => ['label' => 'TDS %', 'type' => 'number', 'step' => '0.001', 'rules' => 'nullable|numeric|min:0|max:100'],
                    'payment_terms_days' => ['label' => 'Payment terms (days)', 'type' => 'number', 'rules' => 'nullable|integer|min:0'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'agents' => [
                'label' => 'Agents & Co-loaders', 'description' => 'Overseas partners used on cost sheets, with settlement currency and commission.', 'singular' => 'Agent', 'icon' => 'globe2',
                'model' => Agent::class, 'group' => 'Parties', 'approvable' => true,
                'search' => ['name', 'code'], 'with' => ['country', 'currency'],
                'columns' => ['code' => 'Code', 'name' => 'Name', 'country.name' => 'Country', 'is_coloader' => 'Co-loader'],
                'fields' => [
                    'code' => ['label' => 'Agent code', 'type' => 'auto-code', 'rules' => 'nullable|string|max:30', 'sequence' => ['type' => 'agent', 'prefix' => 'SLPLA', 'format' => '{PREFIX}{SEQ}', 'padding' => 3]],
                    'name' => ['label' => 'Agent name', 'rules' => 'required|string|max:191'],
                    'country_id' => ['label' => 'Country', 'type' => 'select', 'options' => Country::class, 'rules' => 'nullable|exists:countries,id'],
                    'address' => ['label' => 'Address', 'type' => 'textarea', 'rules' => 'nullable|string|max:500'],
                    'email' => ['label' => 'Email', 'type' => 'email', 'rules' => 'nullable|email|max:191'],
                    'phone' => ['label' => 'Phone', 'rules' => 'nullable|string|max:40'],
                    'udyam_no' => ['label' => 'Udyam (MSME) number, e.g. UDYAM-WB-10-0039729', 'rules' => 'nullable|string|max:30|udyam'],
                    'msme_category' => ['label' => 'MSME category (as on the Udyam certificate)', 'type' => 'enum', 'placeholder' => 'Select category', 'options' => \App\Support\TaxIds::MSME_CATEGORIES, 'rules' => 'nullable|in:micro,small,medium|required_with:udyam_no'],
                    'is_coloader' => ['label' => 'Acts as co-loader', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'currency_id' => ['label' => 'Settlement currency', 'type' => 'select', 'options' => Currency::class, 'rules' => 'nullable|exists:currencies,id'],
                    'commission_terms' => ['label' => 'Commission terms', 'type' => 'textarea', 'rules' => 'nullable|string|max:500'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'projects' => [
                'label' => 'Projects', 'description' => 'Customer projects and order references that jobs are booked against.', 'singular' => 'Project', 'icon' => 'diagram-3',
                'model' => Project::class, 'group' => 'Parties', 'approvable' => true,
                'search' => ['name', 'code', 'order_no'], 'with' => ['customer'],
                'columns' => ['name' => 'Project', 'customer.name' => 'Customer', 'order_no' => 'Order no', 'order_date' => 'Order date'],
                'fields' => [
                    'name' => ['label' => 'Project name', 'rules' => 'required|string|max:191'],
                    'code' => ['label' => 'Project code', 'rules' => 'nullable|string|max:40'],
                    'customer_id' => ['label' => 'Customer', 'type' => 'select', 'options' => Customer::class, 'rules' => 'nullable|exists:customers,id'],
                    'order_no' => ['label' => 'Order number', 'rules' => 'nullable|string|max:60'],
                    'order_date' => ['label' => 'Order date', 'type' => 'date', 'rules' => 'nullable|date'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'vehicles' => [
                'label' => 'Vehicles', 'description' => 'Fleet register with RC, insurance, fitness and permit expiry dates.', 'singular' => 'Vehicle', 'icon' => 'truck',
                'model' => Vehicle::class, 'group' => 'Fleet',
                'search' => ['vehicle_no', 'owner_name'], 'with' => ['vehicleType', 'vendor'],
                'columns' => ['vehicle_no' => 'Vehicle no', 'vehicleType.name' => 'Type', 'vendor.name' => 'Transporter', 'insurance_expiry' => 'Insurance', 'permit_expiry' => 'Permit'],
                'fields' => [
                    'vehicle_no' => ['label' => 'Vehicle number', 'rules' => 'required|string|max:40'],
                    'vehicle_type_id' => ['label' => 'Vehicle type', 'type' => 'select', 'options' => VehicleType::class, 'rules' => 'nullable|exists:vehicle_types,id'],
                    'vendor_id' => ['label' => 'Transporter', 'type' => 'select', 'options' => Vendor::class, 'rules' => 'nullable|exists:vendors,id'],
                    'owner_name' => ['label' => 'Owner name', 'rules' => 'nullable|string|max:191'],
                    'owner_pan' => ['label' => 'Owner PAN', 'rules' => 'nullable|string|max:20'],
                    'rc_number' => ['label' => 'RC number', 'rules' => 'nullable|string|max:40'],
                    'rc_expiry' => ['label' => 'RC expiry', 'type' => 'date', 'rules' => 'nullable|date'],
                    'insurance_expiry' => ['label' => 'Insurance expiry', 'type' => 'date', 'rules' => 'nullable|date'],
                    'fitness_expiry' => ['label' => 'Fitness expiry', 'type' => 'date', 'rules' => 'nullable|date'],
                    'permit_expiry' => ['label' => 'Permit expiry', 'type' => 'date', 'rules' => 'nullable|date'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'vehicle-types' => [
                'label' => 'Vehicle Types', 'description' => 'Truck and trailer classes with their weight capacity.', 'singular' => 'Vehicle type', 'icon' => 'rulers',
                'model' => VehicleType::class, 'group' => 'Fleet',
                'search' => ['name'],
                'columns' => ['name' => 'Name', 'size' => 'Size', 'weight_capacity_mt' => 'Capacity (MT)'],
                'fields' => [
                    'name' => ['label' => 'Type name', 'rules' => 'required|string|max:191'],
                    'size' => ['label' => 'Size', 'rules' => 'nullable|string|max:30'],
                    'weight_capacity_mt' => ['label' => 'Weight capacity (MT)', 'type' => 'number', 'step' => '0.001', 'rules' => 'nullable|numeric|min:0'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'drivers' => [
                'label' => 'Drivers', 'description' => 'Driver contact details and licence expiry for the vehicles you place.', 'singular' => 'Driver', 'icon' => 'person-vcard',
                'model' => Driver::class, 'group' => 'Fleet',
                'search' => ['name', 'mobile', 'licence_no'], 'with' => ['vendor'],
                'columns' => ['name' => 'Name', 'mobile' => 'Mobile', 'licence_no' => 'Licence', 'licence_expiry' => 'Expiry', 'vendor.name' => 'Transporter'],
                'fields' => [
                    'name' => ['label' => 'Driver name', 'rules' => 'required|string|max:191'],
                    'mobile' => ['label' => 'Mobile', 'rules' => 'nullable|string|max:30'],
                    'licence_no' => ['label' => 'Licence number', 'rules' => 'nullable|string|max:40'],
                    'licence_expiry' => ['label' => 'Licence expiry', 'type' => 'date', 'rules' => 'nullable|date'],
                    'vendor_id' => ['label' => 'Transporter', 'type' => 'select', 'options' => Vendor::class, 'rules' => 'nullable|exists:vendors,id'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'transport-rates' => [
                'label' => 'Transport Rate Cards', 'description' => 'Agreed transport cost and detention terms per lane and transporter.', 'singular' => 'Transport rate', 'icon' => 'cash-coin',
                'model' => TransportRate::class, 'group' => 'Rates',
                'search' => ['loading_point', 'delivery_point'], 'with' => ['vendor', 'vehicleType'],
                'columns' => ['vendor.name' => 'Transporter', 'vehicleType.name' => 'Vehicle type', 'loading_point' => 'From', 'delivery_point' => 'To', 'transport_cost' => 'Cost', 'detention_free_days' => 'Free days'],
                'fields' => [
                    'vendor_id' => ['label' => 'Transporter', 'type' => 'select', 'options' => Vendor::class, 'rules' => 'required|exists:vendors,id'],
                    'vehicle_type_id' => ['label' => 'Vehicle type', 'type' => 'select', 'options' => VehicleType::class, 'rules' => 'nullable|exists:vehicle_types,id'],
                    'loading_point' => ['label' => 'Loading point', 'rules' => 'nullable|string|max:191'],
                    'delivery_point' => ['label' => 'Delivery point', 'rules' => 'nullable|string|max:191'],
                    'transport_cost' => ['label' => 'Transport cost', 'type' => 'number', 'step' => '0.01', 'rules' => 'required|numeric|min:0'],
                    'detention_free_days' => ['label' => 'Detention free days', 'type' => 'number', 'rules' => 'nullable|integer|min:0'],
                    'detention_slab1_rate' => ['label' => 'Detention rate - days 1 to 5', 'type' => 'number', 'step' => '0.01', 'rules' => 'nullable|numeric|min:0'],
                    'detention_slab2_rate' => ['label' => 'Detention rate - day 6 to unloading', 'type' => 'number', 'step' => '0.01', 'rules' => 'nullable|numeric|min:0'],
                    'effective_from' => ['label' => 'Effective from', 'type' => 'date', 'rules' => 'nullable|date'],
                    'effective_to' => ['label' => 'Effective to', 'type' => 'date', 'rules' => 'nullable|date|after_or_equal:effective_from'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'detention-rules' => [
                'label' => 'Detention Rules', 'description' => 'Free days and slab rates, payable to transporters or billable to customers.', 'singular' => 'Detention rule', 'icon' => 'hourglass-split',
                'model' => DetentionRule::class, 'group' => 'Rates',
                'search' => ['name'], 'with' => ['customer', 'vendor', 'vehicleType', 'tradeLane'],
                'columns' => ['name' => 'Rule', 'side' => 'Side', 'free_days' => 'Free', 'slab1_days' => 'Slab 1 days', 'slab1_rate_per_day' => 'Slab 1 rate', 'slab2_rate_per_day' => 'Slab 2 rate'],
                'fields' => [
                    'name' => ['label' => 'Rule name', 'rules' => 'required|string|max:191'],
                    'side' => ['label' => 'Applies to', 'type' => 'enum', 'options' => ['billable' => 'Billable to customer', 'payable' => 'Payable to transporter'], 'rules' => 'required|in:billable,payable'],
                    'customer_id' => ['label' => 'Customer (optional)', 'type' => 'select', 'options' => Customer::class, 'rules' => 'nullable|exists:customers,id'],
                    'vendor_id' => ['label' => 'Transporter (optional)', 'type' => 'select', 'options' => Vendor::class, 'rules' => 'nullable|exists:vendors,id'],
                    'vehicle_type_id' => ['label' => 'Vehicle type (optional)', 'type' => 'select', 'options' => VehicleType::class, 'rules' => 'nullable|exists:vehicle_types,id'],
                    'free_days' => ['label' => 'Free days', 'type' => 'number', 'rules' => 'required|integer|min:0'],
                    'slab1_days' => ['label' => 'Slab 1 length (days)', 'type' => 'number', 'rules' => 'required|integer|min:0'],
                    'slab1_rate_per_day' => ['label' => 'Slab 1 rate per day', 'type' => 'number', 'step' => '0.01', 'rules' => 'required|numeric|min:0'],
                    'slab2_rate_per_day' => ['label' => 'Slab 2 rate per day (to unloading)', 'type' => 'number', 'step' => '0.01', 'rules' => 'required|numeric|min:0'],
                    'effective_from' => ['label' => 'Effective from', 'type' => 'date', 'rules' => 'required|date'],
                    'effective_to' => ['label' => 'Effective to', 'type' => 'date', 'rules' => 'nullable|date|after_or_equal:effective_from'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'charge-heads' => [
                'label' => 'Charge Heads', 'description' => 'The cost and revenue lines used on expenses, cost sheets and invoices.', 'singular' => 'Charge head', 'icon' => 'tags',
                'model' => ChargeHead::class, 'group' => 'Finance',
                'search' => ['name', 'code'], 'with' => ['hsnSacCode', 'invoiceCategory'],
                'columns' => ['name' => 'Name', 'code' => 'Code', 'hsnSacCode.code' => 'SAC', 'invoiceCategory.name' => 'Bill type', 'default_basis' => 'Basis'],
                'fields' => [
                    'name' => ['label' => 'Charge head', 'rules' => 'required|string|max:191'],
                    'code' => ['label' => 'Short code', 'rules' => 'nullable|string|max:30'],
                    'hsn_sac_code_id' => ['label' => 'SAC code', 'type' => 'select', 'options' => HsnSacCode::class, 'rules' => 'nullable|exists:hsn_sac_codes,id'],
                    'invoice_category_id' => ['label' => 'Bill type it goes on (Service, Transport, Reimbursement ...)', 'type' => 'select', 'options' => \App\Models\InvoiceCategory::class, 'rules' => 'nullable|exists:invoice_categories,id'],
                    'default_basis' => ['label' => 'Default basis', 'type' => 'enum', 'options' => ['per_vehicle' => 'Per vehicle', 'per_mt' => 'Per MT', 'per_package' => 'Per package', 'lumpsum' => 'Lump sum', 'percentage' => 'Percentage'], 'rules' => 'required|string'],
                    'applies_to' => ['label' => 'Applies to', 'type' => 'enum', 'options' => ['both' => 'Revenue and cost', 'revenue' => 'Revenue only', 'cost' => 'Cost only'], 'rules' => 'required|string'],
                    'sort_order' => ['label' => 'Sort order', 'type' => 'number', 'rules' => 'nullable|integer|min:0'],
                    'is_pass_through' => ['label' => 'Pass-through: paid on the customer\'s behalf and billed to them at cost (duty, delivery order, CFS)', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'invoice-types' => [
                'label' => 'Bill Types', 'description' => 'The kinds of bill a job is invoiced on (Service, Transport, Transport exempted, Reimbursement): each with its own number series, title, GST process and declaration.',
                'singular' => 'Bill type', 'icon' => 'files', 'model' => \App\Models\InvoiceCategory::class, 'group' => 'Finance',
                'search' => ['name', 'code', 'prefix'], 'with' => [],
                'columns' => ['name' => 'Bill type', 'prefix' => 'Number prefix', 'gst_process' => 'GST process', 'e_invoice' => 'e-Invoice'],
                'fields' => [
                    'name' => ['label' => 'Name (shown when choosing the bill type)', 'rules' => 'required|string|max:120'],
                    'code' => ['label' => 'Short code (e.g. SERVICE)', 'rules' => 'required|string|max:30|alpha_dash'],
                    'pdf_title' => ['label' => 'Title printed at the top of the bill', 'rules' => 'required|string|max:120'],
                    'prefix' => ['label' => 'Number prefix (the number prints as prefix + 26-27/001, e.g. SLCF/)', 'rules' => 'required|string|max:20'],
                    'gst_process' => ['label' => 'GST process', 'type' => 'enum', 'options' => \App\Models\InvoiceCategory::PROCESSES, 'rules' => 'required|in:slcf,gta,exempt,none'],
                    'hsn_sac_code' => ['label' => 'SAC printed on every line instead of the charge\'s own (empty = the charge\'s own; exempt transport uses 996511)', 'rules' => 'nullable|string|max:20'],
                    'declaration' => ['label' => 'Declaration printed on the bill', 'type' => 'textarea', 'rules' => 'nullable|string|max:1000'],
                    'e_invoice' => ['label' => 'Needs an e-invoice (IRN)', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'sort_order' => ['label' => 'Sort order', 'type' => 'number', 'rules' => 'nullable|integer|min:0'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'port-free-time' => [
                'label' => 'Port Free Time', 'description' => 'How many days each shipping line lets a container sit at a port before demurrage, and the daily rate after that. Import jobs use it to run the demurrage clock.',
                'singular' => 'Free-time rule', 'icon' => 'hourglass-split', 'model' => \App\Models\PortFreeTimeRule::class, 'group' => 'Rates',
                'search' => [], 'with' => ['vendor', 'port'],
                'columns' => ['vendor.name' => 'Shipping line', 'port.name' => 'Port', 'unit_type' => 'Container type', 'free_days' => 'Port free days', 'rate_per_day' => 'Demurrage / day', 'detention_free_days' => 'Detention free days', 'detention_rate_per_day' => 'Detention / day', 'effective_from' => 'From'],
                'fields' => [
                    'vendor_id' => ['label' => 'Shipping line', 'type' => 'select', 'options' => Vendor::class, 'rules' => 'required|exists:vendors,id'],
                    'port_id' => ['label' => 'Port (empty = any port)', 'type' => 'select', 'options' => Port::class, 'rules' => 'nullable|exists:ports,id'],
                    'unit_type' => ['label' => 'Container type (20GP, 40HC ...; empty = any)', 'rules' => 'nullable|string|max:30'],
                    'free_days' => ['label' => 'Free days from discharge', 'type' => 'number', 'rules' => 'required|integer|min:0|max:365'],
                    'rate_per_day' => ['label' => 'Rate per container per day after free time', 'type' => 'number', 'step' => '0.01', 'rules' => 'required|numeric|min:0'],
                    'detention_free_days' => ['label' => 'Container detention free days (after the container leaves the port; empty = not set)', 'type' => 'number', 'rules' => 'nullable|integer|min:0|max:365'],
                    'detention_rate_per_day' => ['label' => 'Container detention rate per container per day', 'type' => 'number', 'step' => '0.01', 'rules' => 'nullable|numeric|min:0'],
                    'currency_id' => ['label' => 'Currency', 'type' => 'select', 'options' => Currency::class, 'rules' => 'nullable|exists:currencies,id'],
                    'effective_from' => ['label' => 'Effective from', 'type' => 'date', 'rules' => 'required|date'],
                    'effective_to' => ['label' => 'Effective to', 'type' => 'date', 'rules' => 'nullable|date|after_or_equal:effective_from'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'duty-rates' => [
                'label' => 'Customs Duty Rates', 'description' => 'Basic customs duty, social welfare surcharge, other duty and IGST for each HS code. Import jobs use them for the duty estimate.',
                'singular' => 'Duty rate', 'icon' => 'percent', 'model' => \App\Models\DutyRate::class, 'group' => 'Rates',
                'search' => [], 'with' => ['hsnSacCode'],
                'columns' => ['hsnSacCode.code' => 'HS code', 'bcd_percent' => 'BCD %', 'sws_percent' => 'SWS % of BCD', 'cess_percent' => 'Other %', 'igst_percent' => 'IGST %', 'effective_from' => 'From'],
                'fields' => [
                    'hsn_sac_code_id' => ['label' => 'HS code', 'type' => 'select', 'options' => HsnSacCode::class, 'rules' => 'required|exists:hsn_sac_codes,id'],
                    'bcd_percent' => ['label' => 'Basic customs duty %', 'type' => 'number', 'step' => '0.001', 'rules' => 'required|numeric|min:0|max:500'],
                    'sws_percent' => ['label' => 'Social welfare surcharge (% of the basic duty)', 'type' => 'number', 'step' => '0.001', 'rules' => 'required|numeric|min:0|max:100'],
                    'cess_percent' => ['label' => 'Other duty or cess % on the assessable value', 'type' => 'number', 'step' => '0.001', 'rules' => 'required|numeric|min:0|max:500'],
                    'igst_percent' => ['label' => 'IGST %', 'type' => 'number', 'step' => '0.001', 'rules' => 'required|numeric|min:0|max:100'],
                    'effective_from' => ['label' => 'Effective from', 'type' => 'date', 'rules' => 'required|date'],
                    'effective_to' => ['label' => 'Effective to', 'type' => 'date', 'rules' => 'nullable|date|after_or_equal:effective_from'],
                    'notes' => ['label' => 'Notes (notification, exemption)', 'rules' => 'nullable|string|max:255'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'narrations' => [
                'label' => 'Narrations', 'description' => 'Standard invoice wording, linked to charge heads.', 'singular' => 'Narration', 'icon' => 'chat-left-text',
                'model' => Narration::class, 'group' => 'Finance',
                'search' => ['text'], 'with' => ['chargeHead'],
                'columns' => ['text' => 'Narration', 'chargeHead.name' => 'Charge head'],
                'fields' => [
                    'text' => ['label' => 'Narration text', 'rules' => 'required|string|max:191'],
                    'charge_head_id' => ['label' => 'Charge head', 'type' => 'select', 'options' => ChargeHead::class, 'rules' => 'nullable|exists:charge_heads,id'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'hsn-sac' => [
                'label' => 'HSN / SAC Codes', 'description' => 'Tax codes with their CGST, SGST, IGST and reverse-charge rates.', 'singular' => 'HSN/SAC code', 'icon' => 'upc-scan',
                'model' => HsnSacCode::class, 'group' => 'Finance',
                'search' => ['code', 'description'],
                'columns' => ['code' => 'Code', 'type' => 'Type', 'description' => 'Description', 'cgst_percent' => 'CGST %', 'sgst_percent' => 'SGST %', 'igst_percent' => 'IGST %'],
                'fields' => [
                    'code' => ['label' => 'Code', 'rules' => 'required|string|max:20'],
                    'type' => ['label' => 'Type', 'type' => 'enum', 'options' => ['hsn' => 'HSN (goods)', 'sac' => 'SAC (services)'], 'rules' => 'required|in:hsn,sac'],
                    'description' => ['label' => 'Description', 'rules' => 'required|string|max:191'],
                    'cgst_percent' => ['label' => 'CGST %', 'type' => 'number', 'step' => '0.001', 'rules' => 'nullable|numeric|min:0|max:100'],
                    'sgst_percent' => ['label' => 'SGST %', 'type' => 'number', 'step' => '0.001', 'rules' => 'nullable|numeric|min:0|max:100'],
                    'igst_percent' => ['label' => 'IGST %', 'type' => 'number', 'step' => '0.001', 'rules' => 'nullable|numeric|min:0|max:100'],
                    'rcm_percent' => ['label' => 'RCM %', 'type' => 'number', 'step' => '0.001', 'rules' => 'nullable|numeric|min:0|max:100'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'cargoes' => [
                'label' => 'Cargo', 'description' => 'Goods you move, with HSN code, ITC-HS policy and hazard flags.', 'singular' => 'Cargo', 'icon' => 'box-seam',
                'model' => Cargo::class, 'group' => 'Operations',
                'search' => ['name'], 'with' => ['hsnSacCode'],
                'columns' => ['name' => 'Cargo', 'hsnSacCode.code' => 'HSN', 'policy' => 'ITC-HS policy', 'is_hazardous' => 'Hazardous'],
                'fields' => [
                    'name' => ['label' => 'Cargo name', 'rules' => 'required|string|max:191'],
                    'hsn_sac_code_id' => ['label' => 'HSN code', 'type' => 'select', 'options' => HsnSacCode::class, 'rules' => 'nullable|exists:hsn_sac_codes,id'],
                    'default_packing_type' => ['label' => 'Default packing type', 'rules' => 'nullable|string|max:60'],
                    'policy' => ['label' => 'ITC-HS policy', 'type' => 'enum', 'options' => ['free' => 'Free', 'restricted' => 'Restricted', 'prohibited' => 'Prohibited', 'stc' => 'State trading'], 'rules' => 'required|in:free,restricted,prohibited,stc'],
                    'policy_note' => ['label' => 'Policy note', 'type' => 'textarea', 'rules' => 'nullable|string|max:500'],
                    'is_hazardous' => ['label' => 'Hazardous', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'imdg_class' => ['label' => 'IMDG class', 'rules' => 'nullable|string|max:20'],
                    'iata_dgr_class' => ['label' => 'IATA DGR class', 'rules' => 'nullable|string|max:20'],
                    'is_dual_use' => ['label' => 'Dual use', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'locations' => [
                'label' => 'Locations', 'description' => 'Loading, delivery and transhipment points used on jobs.', 'singular' => 'Location', 'icon' => 'pin-map',
                'model' => Location::class, 'group' => 'Operations',
                'search' => ['name', 'city'], 'with' => ['country'],
                'columns' => ['name' => 'Name', 'city' => 'City', 'country.name' => 'Country', 'is_loading_point' => 'Loading', 'is_delivery_point' => 'Delivery'],
                'fields' => [
                    'name' => ['label' => 'Location name', 'rules' => 'required|string|max:191'],
                    // Country first: the City type-ahead looks in the chosen country (a location has no state).
                    'country_id' => ['label' => 'Country', 'type' => 'select', 'options' => Country::class, 'rules' => 'nullable|exists:countries,id'],
                    'city' => ['label' => 'City', 'type' => 'geo-city', 'state_field' => null, 'rules' => 'nullable|string|max:120'],
                    'address' => ['label' => 'Address', 'type' => 'textarea', 'rules' => 'nullable|string|max:500'],
                    'pincode' => ['label' => 'PIN code', 'rules' => 'nullable|string|max:20'],
                    'is_loading_point' => ['label' => 'Usable as loading point', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'is_delivery_point' => ['label' => 'Usable as delivery point', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'is_transhipment_point' => ['label' => 'Usable as transhipment point', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'ports' => [
                'label' => 'Ports & Border Posts', 'description' => 'Sea ports, airports and land border posts, by UN/LOCODE.', 'singular' => 'Port', 'icon' => 'geo',
                'model' => Port::class, 'group' => 'Operations',
                'search' => ['name', 'code', 'iata_code'], 'with' => ['country'],
                'columns' => ['name' => 'Name', 'code' => 'UN/LOCODE', 'type' => 'Type', 'country.name' => 'Country'],
                'fields' => [
                    'name' => ['label' => 'Port name', 'rules' => 'required|string|max:191'],
                    'country_id' => ['label' => 'Country', 'type' => 'select', 'options' => Country::class, 'rules' => 'required|exists:countries,id'],
                    'code' => ['label' => 'UN/LOCODE', 'rules' => 'nullable|string|max:12'],
                    'iata_code' => ['label' => 'IATA code', 'rules' => 'nullable|string|max:3'],
                    'type' => ['label' => 'Type', 'type' => 'enum', 'options' => ['seaport' => 'Sea port', 'airport' => 'Airport', 'icd' => 'ICD', 'cfs' => 'CFS', 'rail_terminal' => 'Rail terminal', 'land_border' => 'Land border post', 'parking_yard' => 'Parking yard', 'other' => 'Other'], 'rules' => 'required|string'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'countries' => [
                'label' => 'Countries', 'description' => 'Countries you trade with, with default currency and compliance status.', 'singular' => 'Country', 'icon' => 'flag',
                'model' => Country::class, 'group' => 'Reference',
                'search' => ['name', 'iso2', 'iso3'], 'with' => ['defaultCurrency'],
                'columns' => ['iso2' => 'ISO-2', 'name' => 'Name', 'region' => 'Region', 'defaultCurrency.code' => 'Currency', 'sanction_status' => 'Compliance', 'is_active' => 'Active'],
                'fields' => [
                    'iso2' => ['label' => 'ISO-2 code', 'rules' => 'required|string|size:2'],
                    'iso3' => ['label' => 'ISO-3 code', 'rules' => 'required|string|size:3'],
                    'name' => ['label' => 'Country name', 'rules' => 'required|string|max:191'],
                    'region' => ['label' => 'Region', 'rules' => 'nullable|string|max:60'],
                    'dial_code' => ['label' => 'Dial code', 'rules' => 'nullable|string|max:10'],
                    'default_currency_id' => ['label' => 'Default currency', 'type' => 'select', 'options' => Currency::class, 'rules' => 'nullable|exists:currencies,id'],
                    'sanction_status' => ['label' => 'Compliance status', 'type' => 'enum', 'options' => ['clear' => 'Clear', 'restricted' => 'Restricted', 'blocked' => 'Blocked'], 'rules' => 'required|in:clear,restricted,blocked'],
                    'sanction_note' => ['label' => 'Compliance note', 'type' => 'textarea', 'rules' => 'nullable|string|max:500'],
                    'is_active' => ['label' => 'Active (available for trading)', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'currencies' => [
                'label' => 'Currencies', 'description' => 'ISO currencies and decimal places for multi-currency billing.', 'singular' => 'Currency', 'icon' => 'currency-exchange',
                'model' => Currency::class, 'group' => 'Reference',
                'search' => ['code', 'name'],
                'columns' => ['code' => 'Code', 'name' => 'Name', 'symbol' => 'Symbol', 'decimal_places' => 'Decimals', 'is_active' => 'Active'],
                'fields' => [
                    'code' => ['label' => 'ISO-4217 code', 'rules' => 'required|string|size:3'],
                    'name' => ['label' => 'Currency name', 'rules' => 'required|string|max:191'],
                    'symbol' => ['label' => 'Symbol', 'rules' => 'nullable|string|max:10'],
                    'decimal_places' => ['label' => 'Decimal places', 'type' => 'number', 'rules' => 'required|integer|min:0|max:6'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'incoterms' => [
                'label' => 'Incoterms', 'description' => 'Trade terms that decide who pays which cost.', 'singular' => 'Incoterm', 'icon' => 'file-earmark-check',
                'model' => Incoterm::class, 'group' => 'Reference',
                'search' => ['code', 'name'],
                'columns' => ['code' => 'Code', 'name' => 'Name'],
                'fields' => [
                    'code' => ['label' => 'Code', 'rules' => 'required|string|size:3'],
                    'name' => ['label' => 'Name', 'rules' => 'required|string|max:191'],
                    'description' => ['label' => 'Description', 'type' => 'textarea', 'rules' => 'nullable|string|max:500'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'document-types' => [
                'label' => 'Document Types', 'description' => 'Documents you store or generate, and which originals must arrive before billing. The same list also offers what can be uploaded against a customer or vendor record.', 'singular' => 'Document type', 'icon' => 'file-earmark',
                'model' => DocumentType::class, 'group' => 'Reference',
                'search' => ['name', 'category'],
                'columns' => ['name' => 'Name', 'category' => 'Category', 'for_jobs' => 'Jobs', 'for_parties' => 'Customers/Vendors'],
                'fields' => [
                    'name' => ['label' => 'Document name', 'rules' => 'required|string|max:191'],
                    'category' => ['label' => 'Category', 'rules' => 'nullable|string|max:60'],
                    'has_expiry' => ['label' => 'Has an expiry date', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'is_generatable' => ['label' => 'Generated by the system', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'required_for_billing' => ['label' => 'Original required before billing', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'applies_export' => ['label' => 'Applies to export jobs', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'applies_import' => ['label' => 'Applies to import jobs', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'applies_domestic' => ['label' => 'Applies to domestic jobs', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'for_jobs' => ['label' => 'Offered when uploading a job document', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'for_parties' => ['label' => 'Offered when uploading a customer or vendor document', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'banks' => [
                'label' => 'Banks', 'description' => 'Bank and branch details with IFSC and SWIFT codes.', 'singular' => 'Bank', 'icon' => 'bank',
                'model' => Bank::class, 'group' => 'Reference',
                'search' => ['name', 'ifsc', 'micr_code'],
                'columns' => ['name' => 'Bank', 'branch' => 'Branch', 'ifsc' => 'IFSC', 'micr_code' => 'MICR', 'account_number' => 'Account', 'is_default' => 'Default'],
                'fields' => [
                    'name' => ['label' => 'Bank name', 'rules' => 'required|string|max:191'],
                    'branch' => ['label' => 'Branch', 'rules' => 'nullable|string|max:191'],
                    'ifsc' => ['label' => 'IFSC', 'rules' => 'nullable|string|max:20'],
                    'micr_code' => ['label' => 'MICR code', 'rules' => 'nullable|string|max:20'],
                    'swift' => ['label' => 'SWIFT', 'rules' => 'nullable|string|max:20'],
                    'account_number' => ['label' => 'Account number', 'rules' => 'nullable|string|max:40'],
                    'account_name' => ['label' => 'Account name', 'rules' => 'nullable|string|max:191'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    // Ticking it on one account clears it on the others (Bank::booted).
                    'is_default' => ['label' => 'Default account (printed on invoices and bills)', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'notification-templates' => [
                'label' => 'Email Templates', 'description' => 'Every email the system sends, for customers, consignees, suppliers and staff: what it says, and whether it goes out on its own. Use only the {placeholders} listed for each; a wrong one is refused. Emails to customers and suppliers start switched off for automatic sending.',
                'singular' => 'Email template', 'icon' => 'envelope-paper', 'model' => \App\Models\NotificationTemplate::class, 'group' => 'Company',
                'search' => ['name', 'key', 'trigger'], 'with' => [], 'order' => ['audience', 'asc'],
                'columns' => ['name' => 'Email', 'audience_label' => 'For', 'trigger' => 'Sent when', 'is_active' => 'On', 'auto_send' => 'Automatic'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'rules' => 'required|string|max:191'],
                    'body' => ['label' => 'Message (blank line = new paragraph)', 'type' => 'textarea', 'rules' => 'required|string|max:5000'],
                    'is_active' => ['label' => 'This email can be sent (by hand or automatically)', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'auto_send' => ['label' => 'Send automatically when it applies (see "Sent when"). Off means it goes only when a person sends it from the screen.', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
                // The set of emails is fixed by the code that sends them; only their wording is edited.
                'allow' => ['edit'],
                'restricted_note' => 'The set of emails is fixed by the system. Edit the wording of the one you want.',
            ],

            'freight-rates' => [
                'label' => 'Freight Rate Cards', 'description' => 'What shipping lines, airlines and rail operators charge the company (buy) and what the company charges customers (sell), per lane and period. A draft quotation can pull a card in as freight and surcharge lines.',
                'singular' => 'Freight rate card', 'icon' => 'tags', 'model' => \App\Models\FreightRate::class, 'group' => 'Rates',
                'search' => [], 'with' => ['vendor', 'originPort', 'destinationPort', 'currency'], 'order' => ['valid_from', 'desc'],
                'columns' => ['operation_type' => 'Mode', 'vendor.name' => 'Carrier', 'originPort.name' => 'From', 'destinationPort.name' => 'To', 'basis_label' => 'Basis', 'buy_rate' => 'Buy', 'sell_rate' => 'Sell', 'margin_label' => 'Margin / unit', 'valid_to' => 'Valid to'],
                'fields' => [
                    'operation_type' => ['label' => 'Mode', 'type' => 'enum', 'options' => \App\Models\FreightRate::MODES, 'rules' => 'required|in:sea,air,rail'],
                    'vendor_id' => ['label' => 'Carrier (shipping line, airline, rail operator)', 'type' => 'select', 'options' => Vendor::class, 'rules' => 'required|exists:vendors,id'],
                    'trade_lane_id' => ['label' => 'Trade lane (optional)', 'type' => 'select', 'options' => \App\Models\TradeLane::class, 'rules' => 'nullable|exists:trade_lanes,id'],
                    'origin_port_id' => ['label' => 'From port (empty = any)', 'type' => 'select', 'options' => Port::class, 'rules' => 'nullable|exists:ports,id'],
                    'destination_port_id' => ['label' => 'To port (empty = any)', 'type' => 'select', 'options' => Port::class, 'rules' => 'nullable|exists:ports,id'],
                    'basis' => ['label' => 'Charged', 'type' => 'enum', 'options' => \App\Models\FreightRate::BASES, 'rules' => 'required|in:' . implode(',', array_keys(\App\Models\FreightRate::BASES))],
                    'currency_id' => ['label' => 'Currency', 'type' => 'select', 'options' => Currency::class, 'rules' => 'required|exists:currencies,id'],
                    'buy_rate' => ['label' => 'Buy rate (what the company pays) per unit', 'type' => 'number', 'step' => '0.01', 'rules' => 'required|numeric|min:0'],
                    'sell_rate' => ['label' => 'Sell rate (what the customer pays) per unit', 'type' => 'number', 'step' => '0.01', 'rules' => 'required|numeric|min:0'],
                    'surcharge_buy' => ['label' => 'Surcharges paid per unit (BAF, THC, fuel ...)', 'type' => 'number', 'step' => '0.01', 'rules' => 'nullable|numeric|min:0'],
                    'surcharge_sell' => ['label' => 'Surcharges charged per unit', 'type' => 'number', 'step' => '0.01', 'rules' => 'nullable|numeric|min:0'],
                    'surcharge_note' => ['label' => 'What the surcharges are', 'rules' => 'nullable|string|max:191'],
                    'min_charge' => ['label' => 'Minimum freight charged to the customer', 'type' => 'number', 'step' => '0.01', 'rules' => 'nullable|numeric|min:0'],
                    'transit_days' => ['label' => 'Transit days', 'type' => 'number', 'rules' => 'nullable|integer|min:0|max:365'],
                    'valid_from' => ['label' => 'Valid from', 'type' => 'date', 'rules' => 'required|date'],
                    'valid_to' => ['label' => 'Valid to (empty = open)', 'type' => 'date', 'rules' => 'nullable|date|after_or_equal:valid_from'],
                    'remarks' => ['label' => 'Remarks', 'type' => 'textarea', 'rules' => 'nullable|string|max:1000'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'itc-hs-codes' => [
                'label' => 'ITC-HS Policy', 'description' => 'Which HS codes are free, restricted, state-traded or prohibited. A job whose cargo falls under a restricted line is flagged for a licence; a prohibited one is stopped.',
                'singular' => 'ITC-HS line', 'icon' => 'shield-exclamation', 'model' => \App\Models\ItcHsCode::class, 'group' => 'Operations',
                'search' => ['hs_code', 'description'], 'with' => [], 'order' => ['hs_code', 'asc'],
                'columns' => ['hs_code' => 'HS code', 'description' => 'Description', 'policy' => 'Policy', 'authority' => 'Authority', 'effective_from' => 'From'],
                'fields' => [
                    'hs_code' => ['label' => 'HS code (2, 4, 6 or 8 digits)', 'rules' => 'required|string|max:12|regex:/^[0-9.]+$/|unique:itc_hs_codes,hs_code'],
                    'description' => ['label' => 'Description', 'rules' => 'required|string|max:191'],
                    'policy' => ['label' => 'Policy', 'type' => 'enum', 'options' => ['free' => 'Free', 'stc' => 'State trading', 'restricted' => 'Restricted', 'prohibited' => 'Prohibited'], 'rules' => 'required|in:free,stc,restricted,prohibited'],
                    'authority' => ['label' => 'Licensing authority', 'rules' => 'nullable|string|max:120'],
                    'policy_note' => ['label' => 'Note', 'type' => 'textarea', 'rules' => 'nullable|string|max:1000'],
                    'effective_from' => ['label' => 'Effective from', 'type' => 'date', 'rules' => 'nullable|date'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'parking-rates' => [
                'label' => 'Parking Rates', 'description' => 'Daily parking charges and free hours at Kalitala, CWC and the border yards.',
                'singular' => 'Parking rate', 'icon' => 'p-square', 'model' => \App\Models\ParkingRate::class, 'group' => 'Rates',
                'search' => [], 'with' => ['port', 'vendor', 'vehicleType'],
                'columns' => ['port.name' => 'Yard / port', 'vendor.name' => 'Vendor', 'vehicleType.name' => 'Vehicle type', 'rate_per_day' => 'Rate / day', 'free_hours' => 'Free hours', 'effective_from' => 'From'],
                'fields' => [
                    'port_id' => ['label' => 'Yard / port', 'type' => 'select', 'options' => Port::class, 'rules' => 'required|exists:ports,id'],
                    'vendor_id' => ['label' => 'Vendor (optional)', 'type' => 'select', 'options' => Vendor::class, 'rules' => 'nullable|exists:vendors,id'],
                    'vehicle_type_id' => ['label' => 'Vehicle type (optional)', 'type' => 'select', 'options' => VehicleType::class, 'rules' => 'nullable|exists:vehicle_types,id'],
                    'rate_per_day' => ['label' => 'Rate per day', 'type' => 'number', 'step' => '0.01', 'rules' => 'required|numeric|min:0'],
                    'free_hours' => ['label' => 'Free hours', 'type' => 'number', 'rules' => 'required|integer|min:0|max:720'],
                    'effective_from' => ['label' => 'Effective from', 'type' => 'date', 'rules' => 'required|date'],
                    'effective_to' => ['label' => 'Effective to', 'type' => 'date', 'rules' => 'nullable|date|after_or_equal:effective_from'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'exchange-rates' => [
                'label' => 'Exchange Rates', 'description' => 'The rate for each currency pair on each date. The rate on a job or invoice is copied from here and then fixed.',
                'singular' => 'Exchange rate', 'icon' => 'arrow-left-right', 'model' => \App\Models\ExchangeRate::class, 'group' => 'Rates',
                'search' => [], 'with' => ['fromCurrency', 'toCurrency'], 'order' => ['effective_date', 'desc'],
                'columns' => ['fromCurrency.code' => 'From', 'toCurrency.code' => 'To', 'rate' => 'Rate', 'effective_date' => 'Effective date', 'source' => 'Source'],
                'fields' => [
                    'from_currency_id' => ['label' => 'From currency', 'type' => 'select', 'options' => Currency::class, 'label_column' => 'code', 'rules' => 'required|exists:currencies,id'],
                    'to_currency_id' => ['label' => 'To currency', 'type' => 'select', 'options' => Currency::class, 'label_column' => 'code', 'rules' => 'required|exists:currencies,id|different:from_currency_id'],
                    'rate' => ['label' => 'Rate', 'type' => 'number', 'step' => '0.000001', 'rules' => 'required|numeric|gt:0'],
                    'effective_date' => ['label' => 'Effective date', 'type' => 'date', 'rules' => 'required|date'],
                    'source' => ['label' => 'Source', 'rules' => 'nullable|string|max:40'],
                ],
                'allow' => ['create', 'edit', 'delete'],
            ],

            'states' => [
                'label' => 'States & Provinces', 'description' => 'States by country, with the two-digit GST state code used for place of supply.',
                'singular' => 'State', 'icon' => 'map', 'model' => \App\Models\CountryState::class, 'group' => 'Reference',
                'search' => ['name', 'code', 'gst_state_code'], 'with' => ['country'],
                'columns' => ['country.name' => 'Country', 'name' => 'State', 'code' => 'Code', 'gst_state_code' => 'GST code'],
                'fields' => [
                    'country_id' => ['label' => 'Country', 'type' => 'select', 'options' => Country::class, 'rules' => 'required|exists:countries,id'],
                    'name' => ['label' => 'State name', 'rules' => 'required|string|max:191'],
                    'code' => ['label' => 'Short code', 'rules' => 'nullable|string|max:10'],
                    'gst_state_code' => ['label' => 'GST state code (2 digits)', 'rules' => 'nullable|string|size:2'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'designations' => [
                'label' => 'Designations', 'description' => 'Job titles for staff, shown on user accounts.',
                'singular' => 'Designation', 'icon' => 'person-workspace', 'model' => \App\Models\Designation::class, 'group' => 'Reference',
                'search' => ['name'], 'with' => [],
                'columns' => ['name' => 'Designation', 'description' => 'Description'],
                'fields' => [
                    'name' => ['label' => 'Designation', 'rules' => 'required|string|max:191'],
                    'description' => ['label' => 'Description', 'rules' => 'nullable|string|max:255'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
            ],

            'country-rules' => [
                'label' => 'Country Rules', 'description' => 'What each country requires: certificates, inspection, licences and packaging. Shown on a job\'s Documents screen, and its fumigation, phyto and certificate-of-origin needs are ticked on new jobs bound there.',
                'singular' => 'Country rule profile', 'icon' => 'clipboard2-check', 'model' => \App\Models\CountryRuleProfile::class, 'group' => 'Reference',
                'search' => [], 'with' => ['country'],
                'columns' => ['country.name' => 'Country', 'requires_certificate_of_origin' => 'Origin cert.', 'requires_fumigation' => 'Fumigation', 'requires_phyto' => 'Phyto', 'requires_preshipment_inspection' => 'Pre-shipment', 'requires_import_licence' => 'Import licence'],
                'fields' => [
                    'country_id' => ['label' => 'Country', 'type' => 'select', 'options' => Country::class, 'rules' => 'required|exists:countries,id|unique:country_rule_profiles,country_id'],
                    'requires_certificate_of_origin' => ['label' => 'Certificate of origin required', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'requires_fumigation' => ['label' => 'Fumigation required', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'requires_phyto' => ['label' => 'Phytosanitary certificate required', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'requires_preshipment_inspection' => ['label' => 'Pre-shipment inspection required', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'requires_import_licence' => ['label' => 'Import licence required', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'packaging_rules' => ['label' => 'Packaging rules', 'type' => 'textarea', 'rules' => 'nullable|string|max:2000'],
                    'notes' => ['label' => 'Notes', 'type' => 'textarea', 'rules' => 'nullable|string|max:2000'],
                ],
            ],

            'financial-years' => [
                'label' => 'Financial Years', 'description' => 'The accounting years. Job, invoice and quotation numbers restart from 1 in each new year.',
                'singular' => 'Financial year', 'icon' => 'calendar3', 'model' => \App\Models\FinancialYear::class, 'group' => 'Company',
                'search' => ['label'], 'with' => [], 'order' => ['starts_on', 'desc'],
                'columns' => ['label' => 'Year', 'short_label' => 'Short', 'starts_on' => 'Starts', 'ends_on' => 'Ends', 'is_current' => 'Current', 'is_closed' => 'Closed'],
                'fields' => [
                    'label' => ['label' => 'Year (e.g. 2027-2028)', 'rules' => 'required|string|max:20'],
                    'short_label' => ['label' => 'Short label (e.g. 27-28)', 'rules' => 'required|string|max:10'],
                    'starts_on' => ['label' => 'Starts on', 'type' => 'date', 'rules' => 'required|date'],
                    'ends_on' => ['label' => 'Ends on', 'type' => 'date', 'rules' => 'required|date|after:starts_on'],
                    'is_current' => ['label' => 'Current year (new jobs and invoices use it)', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                    'is_closed' => ['label' => 'Closed (no more bookings)', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
                // Every job and invoice points at a year, so a year is closed, never deleted.
                'allow' => ['create', 'edit'],
                'restricted_note' => 'A financial year is never deleted, because jobs and invoices belong to it. Tick Closed when it is finished.',
            ],

            'number-sequences' => [
                'label' => 'Numbering Rules', 'description' => 'How job, invoice and quotation numbers are built, and the next number in each series. A number can only be moved forward.',
                'singular' => 'Numbering rule', 'icon' => 'hash', 'model' => \App\Models\NumberSequence::class, 'group' => 'Company',
                'search' => ['document_type', 'prefix', 'segment'], 'with' => ['billingEntity', 'financialYear'], 'order' => ['document_type', 'asc'],
                'columns' => ['document_type' => 'Document', 'billingEntity.name' => 'Entity', 'financialYear.label' => 'Year', 'prefix' => 'Prefix', 'segment' => 'Segment', 'next_number' => 'Next no.', 'format' => 'Format'],
                'fields' => [
                    'prefix' => ['label' => 'Prefix (e.g. SL)', 'rules' => 'nullable|string|max:30'],
                    'segment' => ['label' => 'Segment (e.g. RE = road export, RAILI = rail import)', 'rules' => 'nullable|string|max:30'],
                    'padding' => ['label' => 'Digits to pad the number to (0 = none)', 'type' => 'number', 'rules' => 'required|integer|min:0|max:8'],
                    'format' => ['label' => 'Format — use {PREFIX} {SEGMENT} {FY} (26-27) {FYC} (2627) {SEQ}', 'rules' => 'required|string|max:120|regex:/\{SEQ\}/'],
                    'next_number' => ['label' => 'Next number (can only go up)', 'type' => 'number', 'rules' => 'required|integer|min:1'],
                ],
                // Series are created automatically when first used; an existing one is only tuned, never removed.
                'allow' => ['edit'],
                'restricted_note' => 'Numbering rules are created automatically the first time a document is numbered, and are never deleted. Edit the rule you want to change.',
            ],

            'billing-entities' => [
                'label' => 'Company Entities', 'description' => 'The companies that book jobs and raise invoices: legal name, GSTIN, address and invoice footer.',
                'singular' => 'Company entity', 'icon' => 'building-gear', 'model' => \App\Models\BillingEntity::class, 'group' => 'Company',
                'search' => ['name', 'legal_name', 'gstin'], 'with' => ['state'],
                'columns' => ['name' => 'Name', 'short_code' => 'Code', 'gstin' => 'GSTIN', 'city' => 'City', 'tax_regime' => 'Tax regime'],
                'fields' => [
                    'name' => ['label' => 'Display name', 'rules' => 'required|string|max:191'],
                    'short_code' => ['label' => 'Short code (e.g. SLPL)', 'rules' => 'required|string|max:10'],
                    'legal_name' => ['label' => 'Legal name', 'rules' => 'nullable|string|max:191'],
                    'address' => ['label' => 'Registered address', 'type' => 'textarea', 'rules' => 'nullable|string|max:500'],
                    'country_id' => ['label' => 'Country', 'type' => 'select', 'options' => Country::class, 'rules' => 'nullable|exists:countries,id'],
                    'country_state_id' => ['label' => 'State', 'type' => 'geo-state', 'rules' => 'nullable|string|max:191'],
                    'city' => ['label' => 'City', 'type' => 'geo-city', 'rules' => 'nullable|string|max:120'],
                    'pincode' => ['label' => 'PIN code', 'rules' => 'nullable|string|max:20'],
                    'gstin' => ['label' => 'GSTIN', 'rules' => 'nullable|string|max:20|gstin'],
                    'pan' => ['label' => 'PAN', 'rules' => 'nullable|string|max:20|pan'],
                    'cin' => ['label' => 'CIN', 'rules' => 'nullable|string|max:30'],
                    'iec' => ['label' => 'IEC', 'rules' => 'nullable|string|max:20'],
                    'udyam_no' => ['label' => 'UDYAM registration (printed on bills, e.g. UDYAM-WB-10-0039729 (Small/Services))', 'rules' => 'nullable|string|max:60'],
                    'lut_no' => ['label' => 'Letter of Undertaking (LUT) number, for exports without IGST', 'rules' => 'nullable|string|max:60'],
                    'lut_valid_from' => ['label' => 'LUT valid from', 'type' => 'date', 'rules' => 'nullable|date'],
                    'lut_valid_to' => ['label' => 'LUT valid to (renew every financial year)', 'type' => 'date', 'rules' => 'nullable|date|after_or_equal:lut_valid_from'],
                    'phone' => ['label' => 'Phone', 'rules' => 'nullable|string|max:40'],
                    'contact_numbers' => ['label' => 'Contact numbers printed on bills', 'rules' => 'nullable|string|max:191'],
                    'email' => ['label' => 'Email', 'type' => 'email', 'rules' => 'nullable|email|max:191'],
                    'website' => ['label' => 'Website', 'rules' => 'nullable|string|max:191'],
                    'bank_id' => ['label' => 'Different bank for this company (leave empty to use the default account)', 'type' => 'select', 'options' => Bank::class, 'rules' => 'nullable|exists:banks,id'],
                    'base_currency_id' => ['label' => 'Base currency', 'type' => 'select', 'options' => Currency::class, 'label_column' => 'code', 'rules' => 'nullable|exists:currencies,id'],
                    'tax_regime' => ['label' => 'Tax regime', 'type' => 'enum', 'options' => ['IndiaGST' => 'India GST'], 'rules' => 'required|in:IndiaGST'],
                    'invoice_footer' => ['label' => 'Invoice footer', 'type' => 'textarea', 'rules' => 'nullable|string|max:1000'],
                    'jurisdiction' => ['label' => 'Jurisdiction line on bills', 'rules' => 'nullable|string|max:120'],
                    'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'nullable|boolean'],
                ],
                // Deleting an entity would orphan whatever still points at it, so delete is only actually
                // offered once MasterDataController confirms nothing does - see 'delete_guard' below.
                'allow' => ['create', 'edit', 'delete'],
                'restricted_note' => 'A company entity is never deleted while something still depends on it. Untick Active instead.',
                // number_sequences is deliberately not checked here: a row is pre-warmed the moment the
                // "new job/invoice" form is opened, sitting at next_number 1 forever if nothing was ever
                // actually booked - that is not real use, and would block deleting an entity nobody used.
                'delete_guard' => [
                    ['table' => 'jobs', 'column' => 'billing_entity_id', 'label' => 'job'],
                    ['table' => 'invoices', 'column' => 'billing_entity_id', 'label' => 'invoice'],
                    ['table' => 'quotations', 'column' => 'billing_entity_id', 'label' => 'quotation'],
                    ['table' => 'receipts', 'column' => 'billing_entity_id', 'label' => 'receipt'],
                    ['table' => 'lr_register', 'column' => 'billing_entity_id', 'label' => 'LR register entry'],
                    // Str::plural() only inflects the label's last word, so this stays one word like the
                    // others above - "used by 4 customers" already reads fine without more detail.
                    ['table' => 'customers', 'column' => 'preferred_billing_entity_id', 'label' => 'customer'],
                ],
            ],
        ];

        foreach ($masters as &$master) {
            $master['permission'] = self::PERMISSION_GROUPS[$master['group']] ?? 'masters_reference';
        }

        return $masters;
    }

    /**
     * Validation rules for a master's fields, for a new record or (when `$record` is given) an edit of it.
     * The form and the spreadsheet importer both use this, so a row is judged the same either way.
     *
     * @return array<string, string>
     */
    public static function rules(array $config, ?\Illuminate\Database\Eloquent\Model $record = null): array
    {
        $rules = [];

        foreach ($config['fields'] as $field => $meta) {
            $rule = $meta['rules'];

            // A numbering series can only be moved forward, or two documents would share a number.
            if ($field === 'next_number' && $record) {
                $rule .= '|min:' . (int) $record->next_number;
            }

            // A field that declares its own uniqueness keeps the row being edited out of the check.
            if ($record) {
                $rule = preg_replace('/unique:([a-z_]+),([a-z_]+)(?=\||$)/', 'unique:$1,$2,' . $record->id, $rule);
            }

            // Unique columns must ignore the row being edited.
            if (in_array($field, ['code', 'iso2', 'iso3', 'vehicle_no'], true)) {
                $table = (new $config['model'])->getTable();
                $rule .= "|unique:{$table},{$field}" . ($record ? ",{$record->id}" : '');
            }

            $rules[$field] = $rule;
        }

        return $rules;
    }

    /**
     * The column a select shows for a related master. A field may name one (`label_column`); otherwise it is the
     * model's `name`, its vehicle number, or, for code tables such as HSN/SAC, its `code`.
     */
    public static function labelColumn(string $model, ?string $explicit = null): string
    {
        if ($explicit) {
            return $explicit;
        }

        $table = (new $model)->getTable();

        foreach (['name', 'vehicle_no', 'code', 'label'] as $column) {
            if (\Illuminate\Support\Facades\Schema::hasColumn($table, $column)) {
                return $column;
            }
        }

        return 'id';
    }

    /** Whether a master offers an action (create, edit, delete). Anything not restricted is open. */
    public static function allows(array $config, string $action): bool
    {
        return in_array($action, $config['allow'] ?? ['create', 'edit', 'delete'], true);
    }

    public static function find(string $key): ?array
    {
        return static::all()[$key] ?? null;
    }

    /** @return array<string, array<string, array>> grouped for the master index page */
    public static function grouped(): array
    {
        $grouped = [];

        foreach (static::all() as $key => $master) {
            $grouped[$master['group']][$key] = $master;
        }

        return $grouped;
    }
}
