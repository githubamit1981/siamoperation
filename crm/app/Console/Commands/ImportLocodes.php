<?php

namespace App\Console\Commands;

use App\Models\Country;
use App\Models\Port;
use App\Models\TradeLane;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Loads seaports, airports and border crossings from the UN/LOCODE list.
 *
 * It is scoped to countries because every port picker in the app lists all ports:
 * by default only countries that have a trade lane are loaded, so the pickers stay usable
 * (the full list runs to tens of thousands of ports; open a new country by passing --countries). Existing ports are matched by LOCODE (or IATA code for
 * airports) and left alone; the command only adds what is missing.
 */
class ImportLocodes extends Command
{
    private const SOURCE = 'https://raw.githubusercontent.com/datasets/un-locode/main/data/code-list.csv';

    protected $signature = 'siam:import-locodes
        {--file= : A UN/LOCODE code-list CSV on disk (downloaded from the public datasets mirror when omitted)}
        {--countries= : Comma-separated ISO-2 codes; defaults to every country on a trade lane}
        {--dry-run : Show how many ports would be added without saving}';

    protected $description = 'Add seaports, airports and border crossings from UN/LOCODE for the trade-lane countries';

    public function handle(): int
    {
        $csv = $this->source();

        if ($csv === null) {
            return self::FAILURE;
        }

        $wanted = $this->option('countries')
            ? array_map('strtoupper', array_map('trim', explode(',', $this->option('countries'))))
            : Country::whereIn('id', TradeLane::pluck('origin_country_id')->merge(TradeLane::pluck('destination_country_id'))->filter()->unique())->pluck('iso2')->all();

        $countryIds = Country::whereIn('iso2', $wanted)->pluck('id', 'iso2');
        $known = Port::withTrashed()->whereNotNull('code')->pluck('id', 'code')->all();
        $knownIata = Port::withTrashed()->whereNotNull('iata_code')->pluck('id', 'iata_code')->all();

        $handle = fopen($csv, 'r');
        $header = fgetcsv($handle);
        $col = array_flip($header);
        $added = ['seaport' => 0, 'airport' => 0, 'land_border' => 0];

        while (($row = fgetcsv($handle)) !== false) {
            $iso2 = $row[$col['Country']] ?? '';
            $location = $row[$col['Location']] ?? '';

            if ($location === '' || ! isset($countryIds[$iso2]) || ($row[$col['Status']] ?? '') === 'XX') {
                continue;
            }

            $functions = $row[$col['Function']] ?? '';
            $type = match (true) {
                str_contains($functions, '1') => 'seaport',
                str_contains($functions, '4') && ($row[$col['IATA']] ?? '') !== '' => 'airport',
                str_contains($functions, 'B') => 'land_border',
                default => null,
            };

            $code = $iso2 . $location;
            $iata = ($row[$col['IATA']] ?? '') ?: null;

            if ($type === null || isset($known[$code]) || ($type === 'airport' && $iata && isset($knownIata[$iata]))) {
                continue;
            }

            $added[$type]++;
            $known[$code] = true;

            if (! $this->option('dry-run')) {
                Port::create([
                    'country_id' => $countryIds[$iso2],
                    'code' => $code,
                    'iata_code' => $type === 'airport' ? $iata : null,
                    'name' => $row[$col['Name']] ?: $row[$col['NameWoDiacritics']],
                    'type' => $type,
                    'is_active' => true,
                ]);
            }
        }

        fclose($handle);

        $this->info(($this->option('dry-run') ? 'Would add ' : 'Added ') . array_sum($added) . ' ports for ' . count($countryIds) . ' countries: '
            . "{$added['seaport']} seaports, {$added['airport']} airports, {$added['land_border']} border crossings.");

        return self::SUCCESS;
    }

    private function source(): ?string
    {
        if ($file = $this->option('file')) {
            if (! is_readable($file)) {
                $this->error("Cannot read {$file}.");

                return null;
            }

            return $file;
        }

        $this->line('Downloading the UN/LOCODE list...');
        $response = Http::timeout(120)->get(self::SOURCE);

        if (! $response->successful()) {
            $this->error('Could not download the list (HTTP ' . $response->status() . '). Pass --file= with a copy instead.');

            return null;
        }

        $path = tempnam(sys_get_temp_dir(), 'locode');
        file_put_contents($path, $response->body());

        return $path;
    }
}
