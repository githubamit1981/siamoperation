<?php

namespace App\Console\Commands;

use App\Models\Country;
use App\Models\Currency;
use Illuminate\Console\Command;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Currencies;

/**
 * Tops the country and currency masters up to the full ISO-3166 and ISO-4217
 * lists. Safe to run on a live system at any time: it only adds what is missing
 * and fills blank codes; a name, a flag or an activation someone set is left alone.
 */
class RefreshReference extends Command
{
    /** ISO 4217 codes in circulation. Fund, metal and withdrawn codes are left out on purpose. */
    private const CIRCULATING = 'AED AFN ALL AMD ANG AOA ARS AUD AWG AZN BAM BBD BDT BGN BHD BIF BMD BND BOB BRL BSD BTN BWP BYN BZD CAD CDF CHF CLP CNY COP CRC CUP CVE CZK DJF DKK DOP DZD EGP ERN ETB EUR FJD FKP GBP GEL GHS GIP GMD GNF GTQ GYD HKD HNL HTG HUF IDR ILS INR IQD IRR ISK JMD JOD JPY KES KGS KHR KMF KPW KRW KWD KYD KZT LAK LBP LKR LRD LSL LYD MAD MDL MGA MKD MMK MNT MOP MRU MUR MVR MWK MXN MYR MZN NAD NGN NIO NOK NPR NZD OMR PAB PEN PGK PHP PKR PLN PYG QAR RON RSD RUB RWF SAR SBD SCR SDG SEK SGD SHP SLE SOS SRD SSP STN SVC SYP SZL THB TJS TMT TND TOP TRY TTD TWD TZS UAH UGX USD UYU UZS VES VND VUV WST XAF XCD XOF XPF YER ZAR ZMW ZWG';

    protected $signature = 'siam:refresh-reference {--dry-run : Show what would be added without saving}';

    protected $description = 'Add any missing ISO countries and currencies to the masters';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        $currencies = $this->currencies($dry);
        $countries = $this->countries($dry);

        $this->info(($dry ? 'Would add' : 'Added') . " {$countries['added']} countries and {$currencies['added']} currencies; "
            . "filled blank codes on {$countries['filled']} countries and {$currencies['filled']} currencies.");
        $this->line('Countries now: ' . Country::count() . ' | Currencies now: ' . Currency::count());

        return self::SUCCESS;
    }

    private function currencies(bool $dry): array
    {
        $added = $filled = 0;

        foreach (explode(' ', self::CIRCULATING) as $code) {
            if (! Currencies::exists($code)) {
                continue;
            }

            try {
                $numeric = str_pad((string) Currencies::getNumericCode($code), 3, '0', STR_PAD_LEFT);
            } catch (\Throwable) {
                continue;   // withdrawn or non-ISO codes carry no numeric code
            }

            $existing = Currency::withTrashed()->where('code', $code)->first();

            if (! $existing) {
                $added++;
                if (! $dry) {
                    Currency::create([
                        'code' => $code,
                        'numeric_code' => $numeric,
                        'name' => Currencies::getName($code),
                        'symbol' => Currencies::getSymbol($code),
                        'decimal_places' => Currencies::getFractionDigits($code),
                        'is_active' => false,
                    ]);
                }

                continue;
            }

            $blank = array_filter([
                'numeric_code' => blank($existing->numeric_code) ? $numeric : null,
                'symbol' => blank($existing->symbol) ? Currencies::getSymbol($code) : null,
            ]);

            if ($blank) {
                $filled++;
                if (! $dry) {
                    $existing->update($blank);
                }
            }
        }

        return compact('added', 'filled');
    }

    private function countries(bool $dry): array
    {
        $added = $filled = 0;

        foreach (Countries::getCountryCodes() as $iso2) {
            $iso3 = Countries::getAlpha3Code($iso2);
            $existing = Country::withTrashed()->where('iso2', $iso2)->first();

            if (! $existing) {
                $added++;
                if (! $dry) {
                    Country::create(['iso2' => $iso2, 'iso3' => $iso3, 'name' => Countries::getName($iso2), 'is_active' => false]);
                }

                continue;
            }

            if (blank($existing->iso3)) {
                $filled++;
                if (! $dry) {
                    $existing->update(['iso3' => $iso3]);
                }
            }
        }

        return compact('added', 'filled');
    }
}
