<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\CountryState;
use App\Models\Currency;
use App\Models\Incoterm;
use App\Models\Port;
use Illuminate\Database\Seeder;

class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedCurrencies();
        $this->seedCountries();
        $this->seedIndianStates();
        $this->seedPorts();
        $this->seedIncoterms();

        // Then the rest of ISO 3166 / 4217, added inactive so staff activate a country when a lane opens.
        // The same command can be run at any time on a live system: php artisan siam:refresh-reference
        $this->command?->callSilent('siam:refresh-reference');
    }

    /**
     * ISO-4217. The currencies the company actually trades in are activated; the rest
     * ship inactive so staff pick from a short list until a new lane opens.
     */
    protected function seedCurrencies(): void
    {
        $active = ['INR', 'USD', 'BDT', 'EUR', 'RUB', 'CNY', 'SGD', 'NPR', 'BTN', 'LKR', 'GBP', 'AED', 'JPY'];

        $currencies = [
            ['INR', '356', 'Indian Rupee', 'Rs', 2], ['USD', '840', 'US Dollar', '$', 2],
            ['EUR', '978', 'Euro', 'EUR', 2], ['GBP', '826', 'Pound Sterling', 'GBP', 2],
            ['BDT', '050', 'Bangladeshi Taka', 'Tk', 2], ['NPR', '524', 'Nepalese Rupee', 'NPR', 2],
            ['BTN', '064', 'Bhutanese Ngultrum', 'Nu', 2], ['LKR', '144', 'Sri Lankan Rupee', 'LKR', 2],
            ['CNY', '156', 'Chinese Yuan', 'CNY', 2], ['RUB', '643', 'Russian Ruble', 'RUB', 2],
            ['SGD', '702', 'Singapore Dollar', 'S$', 2], ['AED', '784', 'UAE Dirham', 'AED', 2],
            ['JPY', '392', 'Japanese Yen', 'JPY', 0], ['AUD', '036', 'Australian Dollar', 'A$', 2],
            ['CAD', '124', 'Canadian Dollar', 'C$', 2], ['CHF', '756', 'Swiss Franc', 'CHF', 2],
            ['HKD', '344', 'Hong Kong Dollar', 'HK$', 2], ['KRW', '410', 'South Korean Won', 'KRW', 0],
            ['MYR', '458', 'Malaysian Ringgit', 'RM', 2], ['THB', '764', 'Thai Baht', 'THB', 2],
            ['VND', '704', 'Vietnamese Dong', 'VND', 0], ['IDR', '360', 'Indonesian Rupiah', 'Rp', 2],
            ['SAR', '682', 'Saudi Riyal', 'SAR', 2], ['ZAR', '710', 'South African Rand', 'R', 2],
            ['BRL', '986', 'Brazilian Real', 'R$', 2], ['TRY', '949', 'Turkish Lira', 'TRY', 2],
            ['PKR', '586', 'Pakistani Rupee', 'PKR', 2], ['MMK', '104', 'Myanmar Kyat', 'K', 2],
            ['SEK', '752', 'Swedish Krona', 'kr', 2], ['NOK', '578', 'Norwegian Krone', 'kr', 2],
            ['PLN', '985', 'Polish Zloty', 'zl', 2], ['NZD', '554', 'New Zealand Dollar', 'NZ$', 2],
        ];

        foreach ($currencies as [$code, $numeric, $name, $symbol, $decimals]) {
            Currency::updateOrCreate(['code' => $code], [
                'numeric_code' => $numeric,
                'name' => $name,
                'symbol' => $symbol,
                'decimal_places' => $decimals,
                'is_base' => $code === 'INR',
                'is_active' => in_array($code, $active, true),
            ]);
        }
    }

    /**
     * ISO-3166. A trading set is activated up front; the remainder of the world
     * is added by staff through the country master as lanes open.
     */
    protected function seedCountries(): void
    {
        $countries = [
            ['IN', 'IND', 'India', 'Asia', 'Southern Asia', '+91', 'INR', true],
            ['BD', 'BGD', 'Bangladesh', 'Asia', 'Southern Asia', '+880', 'BDT', true],
            ['NP', 'NPL', 'Nepal', 'Asia', 'Southern Asia', '+977', 'NPR', true],
            ['BT', 'BTN', 'Bhutan', 'Asia', 'Southern Asia', '+975', 'BTN', true],
            ['LK', 'LKA', 'Sri Lanka', 'Asia', 'Southern Asia', '+94', 'LKR', true],
            ['SG', 'SGP', 'Singapore', 'Asia', 'South-Eastern Asia', '+65', 'SGD', true],
            ['CN', 'CHN', 'China', 'Asia', 'Eastern Asia', '+86', 'CNY', true],
            ['RU', 'RUS', 'Russian Federation', 'Europe', 'Eastern Europe', '+7', 'RUB', true],
            ['DE', 'DEU', 'Germany', 'Europe', 'Western Europe', '+49', 'EUR', true],
            ['NL', 'NLD', 'Netherlands', 'Europe', 'Western Europe', '+31', 'EUR', true],
            ['FR', 'FRA', 'France', 'Europe', 'Western Europe', '+33', 'EUR', true],
            ['IT', 'ITA', 'Italy', 'Europe', 'Southern Europe', '+39', 'EUR', true],
            ['ES', 'ESP', 'Spain', 'Europe', 'Southern Europe', '+34', 'EUR', true],
            ['BE', 'BEL', 'Belgium', 'Europe', 'Western Europe', '+32', 'EUR', true],
            ['GB', 'GBR', 'United Kingdom', 'Europe', 'Northern Europe', '+44', 'GBP', true],
            ['AE', 'ARE', 'United Arab Emirates', 'Asia', 'Western Asia', '+971', 'AED', true],
            ['US', 'USA', 'United States', 'Americas', 'Northern America', '+1', 'USD', true],
            ['MM', 'MMR', 'Myanmar', 'Asia', 'South-Eastern Asia', '+95', 'MMK', false],
            ['TH', 'THA', 'Thailand', 'Asia', 'South-Eastern Asia', '+66', 'THB', false],
            ['MY', 'MYS', 'Malaysia', 'Asia', 'South-Eastern Asia', '+60', 'MYR', false],
            ['VN', 'VNM', 'Viet Nam', 'Asia', 'South-Eastern Asia', '+84', 'VND', false],
            ['ID', 'IDN', 'Indonesia', 'Asia', 'South-Eastern Asia', '+62', 'IDR', false],
            ['JP', 'JPN', 'Japan', 'Asia', 'Eastern Asia', '+81', 'JPY', false],
            ['KR', 'KOR', 'South Korea', 'Asia', 'Eastern Asia', '+82', 'KRW', false],
            ['HK', 'HKG', 'Hong Kong', 'Asia', 'Eastern Asia', '+852', 'HKD', false],
            ['SA', 'SAU', 'Saudi Arabia', 'Asia', 'Western Asia', '+966', 'SAR', false],
            ['TR', 'TUR', 'Turkey', 'Asia', 'Western Asia', '+90', 'TRY', false],
            ['PK', 'PAK', 'Pakistan', 'Asia', 'Southern Asia', '+92', 'PKR', false],
            ['AU', 'AUS', 'Australia', 'Oceania', 'Australia and New Zealand', '+61', 'AUD', false],
            ['CA', 'CAN', 'Canada', 'Americas', 'Northern America', '+1', 'CAD', false],
            ['BR', 'BRA', 'Brazil', 'Americas', 'South America', '+55', 'BRL', false],
            ['ZA', 'ZAF', 'South Africa', 'Africa', 'Southern Africa', '+27', 'ZAR', false],
        ];

        foreach ($countries as [$iso2, $iso3, $name, $region, $subregion, $dial, $currency, $active]) {
            Country::updateOrCreate(['iso2' => $iso2], [
                'iso3' => $iso3,
                'name' => $name,
                'region' => $region,
                'subregion' => $subregion,
                'dial_code' => $dial,
                'default_currency_id' => Currency::where('code', $currency)->value('id'),
                'is_active' => $active,
            ]);
        }
    }

    /** Indian states with their GST state codes - needed for place-of-supply. */
    protected function seedIndianStates(): void
    {
        $india = Country::where('iso2', 'IN')->first();

        if (! $india) {
            return;
        }

        $states = [
            ['01', 'Jammu and Kashmir'], ['02', 'Himachal Pradesh'], ['03', 'Punjab'],
            ['04', 'Chandigarh'], ['05', 'Uttarakhand'], ['06', 'Haryana'], ['07', 'Delhi'],
            ['08', 'Rajasthan'], ['09', 'Uttar Pradesh'], ['10', 'Bihar'], ['11', 'Sikkim'],
            ['12', 'Arunachal Pradesh'], ['13', 'Nagaland'], ['14', 'Manipur'], ['15', 'Mizoram'],
            ['16', 'Tripura'], ['17', 'Meghalaya'], ['18', 'Assam'], ['19', 'West Bengal'],
            ['20', 'Jharkhand'], ['21', 'Odisha'], ['22', 'Chhattisgarh'], ['23', 'Madhya Pradesh'],
            ['24', 'Gujarat'], ['26', 'Dadra and Nagar Haveli and Daman and Diu'],
            ['27', 'Maharashtra'], ['29', 'Karnataka'], ['30', 'Goa'], ['31', 'Lakshadweep'],
            ['32', 'Kerala'], ['33', 'Tamil Nadu'], ['34', 'Puducherry'],
            ['35', 'Andaman and Nicobar Islands'], ['36', 'Telangana'], ['37', 'Andhra Pradesh'],
            ['38', 'Ladakh'],
        ];

        foreach ($states as [$code, $name]) {
            CountryState::updateOrCreate(
                ['country_id' => $india->id, 'name' => $name],
                ['gst_state_code' => $code, 'code' => $code, 'is_active' => true]
            );
        }
    }

    /** the company's known border posts and parking yards, plus the main gateway ports. */
    protected function seedPorts(): void
    {
        $ports = [
            ['IN', 'INCCU', null, 'Kolkata Port', 'seaport'],
            ['IN', 'INHAL', null, 'Haldia Port', 'seaport'],
            ['IN', null, 'CCU', 'Kolkata (Netaji Subhas Chandra Bose) Airport', 'airport'],
            ['IN', null, 'DEL', 'Delhi (Indira Gandhi) Airport', 'airport'],
            ['IN', null, 'BOM', 'Mumbai (Chhatrapati Shivaji) Airport', 'airport'],
            ['IN', 'INPTP', null, 'Petrapole Land Customs Station', 'land_border'],
            ['IN', 'INKLT', null, 'Kalitala Parking Yard, Bongaon', 'parking_yard'],
            ['IN', 'INCWC', null, 'CWC Central Warehouse, Bongaon', 'parking_yard'],
            ['IN', 'INRXL', null, 'Raxaul Land Customs Station', 'land_border'],
            ['IN', 'INJGN', null, 'Jaigaon Land Customs Station', 'land_border'],
            ['IN', 'INCHG', null, 'Changrabandha Land Customs Station', 'land_border'],
            ['IN', 'INHIL', null, 'Hilli Land Customs Station', 'land_border'],
            ['IN', 'INMHD', null, 'Mahadipur Land Customs Station', 'land_border'],
            ['IN', 'INNSA', null, 'Nhava Sheva (JNPT)', 'seaport'],
            ['IN', 'INMAA', null, 'Chennai Port', 'seaport'],
            ['IN', 'INTKD', null, 'Tughlakabad ICD', 'icd'],
            ['BD', 'BDBNP', null, 'Benapole Land Port', 'land_border'],
            ['BD', 'BDCGP', null, 'Chattogram Port', 'seaport'],
            ['BD', 'BDMGL', null, 'Mongla Port', 'seaport'],
            ['BD', null, 'DAC', 'Dhaka (Hazrat Shahjalal) Airport', 'airport'],
            ['BD', 'BDBRP', null, 'Burimari Land Port', 'land_border'],
            ['BD', 'BDAKH', null, 'Akhaura Land Port', 'land_border'],
            ['NP', 'NPBRG', null, 'Birgunj Dry Port', 'land_border'],
            ['NP', null, 'KTM', 'Kathmandu (Tribhuvan) Airport', 'airport'],
            ['BT', 'BTPHU', null, 'Phuentsholing Land Port', 'land_border'],
            ['LK', 'LKCMB', null, 'Colombo Port', 'seaport'],
            ['SG', 'SGSIN', null, 'Port of Singapore', 'seaport'],
            ['CN', 'CNSHA', null, 'Shanghai Port', 'seaport'],
            ['CN', 'CNNGB', null, 'Ningbo Port', 'seaport'],
            ['RU', 'RULED', null, 'St Petersburg Port', 'seaport'],
            ['NL', 'NLRTM', null, 'Port of Rotterdam', 'seaport'],
            ['DE', 'DEHAM', null, 'Port of Hamburg', 'seaport'],
            ['BE', 'BEANR', null, 'Port of Antwerp', 'seaport'],
            ['AE', 'AEJEA', null, 'Jebel Ali Port', 'seaport'],
        ];

        foreach ($ports as [$iso2, $code, $iata, $name, $type]) {
            $country = Country::where('iso2', $iso2)->first();

            if (! $country) {
                continue;
            }

            Port::updateOrCreate(
                ['name' => $name, 'country_id' => $country->id],
                ['code' => $code, 'iata_code' => $iata, 'type' => $type, 'is_active' => true]
            );
        }
    }

    protected function seedIncoterms(): void
    {
        $terms = [
            ['EXW', 'Ex Works', 'buyer'], ['FCA', 'Free Carrier', 'split'],
            ['FAS', 'Free Alongside Ship', 'split'], ['FOB', 'Free On Board', 'split'],
            ['CFR', 'Cost and Freight', 'seller'], ['CIF', 'Cost, Insurance and Freight', 'seller'],
            ['CPT', 'Carriage Paid To', 'seller'], ['CIP', 'Carriage and Insurance Paid To', 'seller'],
            ['DAP', 'Delivered At Place', 'seller'], ['DPU', 'Delivered At Place Unloaded', 'seller'],
            ['DDP', 'Delivered Duty Paid', 'seller'],
        ];

        foreach ($terms as [$code, $name, $freightBy]) {
            Incoterm::updateOrCreate(['code' => $code], [
                'name' => $name,
                'cost_responsibility' => ['main_carriage' => $freightBy],
                'is_active' => true,
            ]);
        }
    }
}
