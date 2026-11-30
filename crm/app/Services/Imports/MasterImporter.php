<?php

namespace App\Services\Imports;

use App\Models\ImportBatch;
use App\Support\MasterRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer;
use OpenSpout\Common\Entity\Row;

/**
 * Loads a master (customers, vendors, vehicles, rates, ...) from an Excel or CSV sheet (`F-SYS-04`).
 *
 * The sheet's first row names the columns, using the same labels the master's form shows (or the field keys).
 * Each row is judged with the very rules the form uses, so a bad row is reported with its line number and the
 * reason, and never half-saved. Lookups (a customer's state, a rate's vendor) are matched by name, case-insensitively.
 * "Check only" runs every rule and saves nothing, so a sheet can be cleaned before it is loaded.
 */
class MasterImporter
{
    /** Rows read from one sheet, so a wrong file cannot exhaust memory. */
    public const MAX_ROWS = 5000;

    public function __construct(private ?array $lookupCache = null)
    {
        $this->lookupCache ??= [];
    }

    /** Which masters can be loaded from a sheet: those that allow creating records. */
    public static function importable(): array
    {
        return collect(MasterRegistry::all())
            ->filter(fn ($config) => MasterRegistry::allows($config, 'create'))
            ->all();
    }

    /** An empty workbook with just the right column headings, for staff to fill in. */
    public function templateTo(string $master, string $path): void
    {
        $config = $this->configFor($master);

        $writer = new Writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Data');
        $writer->addRow(Row::fromValues(array_map(fn ($meta) => $meta['label'], $config['fields'])));

        // Hints live on a second sheet so they can never be mistaken for a row of data.
        $guide = $writer->addNewSheetAndMakeItCurrent();
        $guide->setName('Guide');
        $writer->addRow(Row::fromValues(['Column', 'Required', 'What to enter']));

        foreach ($config['fields'] as $meta) {
            $writer->addRow(Row::fromValues([$meta['label'], in_array('required', explode('|', $meta['rules']), true) ? 'Yes' : 'No', $this->hint($meta)]));
        }

        $writer->close();
    }

    public function import(string $master, string $path, string $originalName, bool $checkOnly, ?int $userId): ImportBatch
    {
        $config = $this->configFor($master);
        $rows = $this->readRows($path, $originalName);

        $header = array_shift($rows) ?? [];
        [$columns, $notes] = $this->mapColumns($header, $config);

        $missing = collect($config['fields'])
            // Only a field that is always required needs its column; required_with, required_if and the like do not.
            ->filter(fn ($meta, $field) => in_array('required', explode('|', $meta['rules']), true) && ! isset($columns[$field]))
            ->map(fn ($meta) => $meta['label'])->values()->all();

        if ($missing) {
            return ImportBatch::create([
                'master' => $master, 'file_name' => $originalName, 'user_id' => $userId, 'check_only' => $checkOnly,
                'total_rows' => 0, 'imported_rows' => 0, 'failed_rows' => 0,
                'errors' => [['row' => 1, 'messages' => ['The sheet has no column for: ' . implode(', ', $missing) . '.']]],
                'notes' => $notes,
            ]);
        }

        $errors = [];
        $good = [];
        $seen = [];
        $total = 0;

        foreach ($rows as $index => $cells) {
            if ($this->isBlank($cells)) {
                continue;
            }

            $total++;
            $line = $index + 2;   // the header is line 1
            $result = $this->prepare($cells, $columns, $config);

            if ($result['errors']) {
                $errors[] = ['row' => $line, 'messages' => $result['errors']];

                continue;
            }

            $validator = Validator::make($result['data'], MasterRegistry::rules($config));

            if ($validator->fails()) {
                $errors[] = ['row' => $line, 'messages' => $validator->errors()->all()];

                continue;
            }

            // A row repeated inside the sheet would pass the database check twice, so it is caught here.
            $key = $this->duplicateKey($result['data'], $config);
            if ($key !== null && isset($seen[$key])) {
                $errors[] = ['row' => $line, 'messages' => ['Repeats line ' . $seen[$key] . ' of this sheet.']];

                continue;
            }
            $seen[$key ?? $line] = $line;

            $good[] = $validator->validated() + $result['checkboxes'];
        }

        $imported = 0;

        // A state name resolved to a new States & Provinces row, and a blank code drawing the next number
        // from its series, both change something outside this batch - so, unlike the checks above, they
        // only happen for a real import, never for "check only", which must leave nothing behind.
        if (! $checkOnly && $good !== []) {
            DB::transaction(function () use ($good, $config, $userId, &$imported) {
                $createdBy = in_array('created_by', (new $config['model'])->getFillable(), true);

                foreach ($good as $data) {
                    $data = $this->resolveAutoCodes($this->resolveGeoStates($data, $config), $config);
                    $config['model']::create($data + ($createdBy ? ['created_by' => $userId] : []));
                    $imported++;
                }
            });
        }

        return ImportBatch::create([
            'master' => $master, 'file_name' => $originalName, 'user_id' => $userId, 'check_only' => $checkOnly,
            'total_rows' => $total, 'imported_rows' => $imported, 'failed_rows' => count($errors),
            'errors' => array_slice($errors, 0, 500), 'notes' => $notes,
        ]);
    }

    /**
     * A "geo-state" column holds a typed state name, but the column behind it is a foreign key - same
     * resolution as the master-data form (MasterDataController::validated()), so an imported sheet cannot
     * put a name where a state id belongs.
     */
    private function resolveGeoStates(array $data, array $config): array
    {
        foreach ($config['fields'] as $field => $meta) {
            if (($meta['type'] ?? null) === 'geo-state' && array_key_exists($field, $data)) {
                $countryField = $meta['country_field'] ?? 'country_id';
                $data[$field] = \App\Models\CountryState::resolveByName($data[$field], $data[$countryField] ?? null);
            }
        }

        return $data;
    }

    /** A row's own code (Customer, Vendor, Agent) is kept if the sheet gave one (e.g. from a legacy system); a blank cell draws the next number from that master's own series. */
    private function resolveAutoCodes(array $data, array $config): array
    {
        foreach ($config['fields'] as $field => $meta) {
            if (($meta['type'] ?? null) === 'auto-code' && blank($data[$field] ?? null)) {
                $sequence = $meta['sequence'];
                $data[$field] = \App\Models\NumberSequence::nextFor($sequence['type'], null, null, null, [
                    'prefix' => $sequence['prefix'], 'format' => $sequence['format'], 'padding' => $sequence['padding'],
                ]);
            }
        }

        return $data;
    }

    private function configFor(string $master): array
    {
        $config = MasterRegistry::find($master);
        abort_unless($config && MasterRegistry::allows($config, 'create'), 404);

        return $config;
    }

    /** @return array<int, array<int, mixed>> */
    private function readRows(string $path, string $originalName): array
    {
        $reader = str_ends_with(strtolower($originalName), '.csv') ? new CsvReader() : new XlsxReader();
        $reader->open($path);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(fn (Cell $cell) => $cell->getValue(), $row->getCells());

                if (count($rows) > self::MAX_ROWS + 1) {
                    $reader->close();
                    abort(422, 'The sheet has more than ' . self::MAX_ROWS . ' rows. Split it and load it in parts.');
                }
            }

            break;   // only the first sheet
        }

        $reader->close();

        return $rows;
    }

    /** @return array{0: array<string,int>, 1: array<int,string>} field => column index, and notes about unused columns */
    private function mapColumns(array $header, array $config): array
    {
        $byName = [];
        foreach ($config['fields'] as $field => $meta) {
            $byName[$this->normalise($meta['label'])] = $field;
            $byName[$this->normalise($field)] = $field;
        }

        $columns = [];
        $notes = [];

        foreach ($header as $index => $title) {
            $key = $this->normalise((string) $title);

            if ($key === '') {
                continue;
            }

            if (isset($byName[$key])) {
                $columns[$byName[$key]] ??= $index;
            } else {
                $notes[] = "Column \"{$title}\" was not recognised and was ignored.";
            }
        }

        return [$columns, $notes];
    }

    /** @return array{data: array<string,mixed>, errors: array<int,string>, checkboxes: array<string,bool>} */
    private function prepare(array $cells, array $columns, array $config): array
    {
        $data = [];
        $errors = [];
        $checkboxes = [];

        foreach ($config['fields'] as $field => $meta) {
            $raw = isset($columns[$field]) ? ($cells[$columns[$field]] ?? null) : null;
            $value = $raw instanceof \DateTimeInterface ? $raw : (is_string($raw) ? trim($raw) : $raw);
            $type = $meta['type'] ?? 'text';

            if ($type === 'checkbox') {
                // A blank tick means "no", except when the column is missing altogether and the default should stand.
                $checkboxes[$field] = isset($columns[$field]) ? $this->truthy($value) : ($field === 'is_active');
                $data[$field] = $checkboxes[$field];

                continue;
            }

            if ($value === null || $value === '') {
                continue;
            }

            if ($type === 'date') {
                $date = $this->date($value);

                if (! $date) {
                    $errors[] = "{$meta['label']}: \"{$value}\" is not a date.";
                } else {
                    $data[$field] = $date;
                }

                continue;
            }

            if ($type === 'select' && isset($meta['options'])) {
                $id = $this->lookup($meta['options'], $meta['label_column'] ?? null, (string) $value);

                if ($id === null) {
                    $errors[] = "{$meta['label']}: \"{$value}\" was not found.";
                } else {
                    $data[$field] = $id;
                }

                continue;
            }

            if ($type === 'enum') {
                $options = $meta['options'] ?? [];
                $match = collect($options)->search(fn ($label, $key) => $this->normalise((string) $key) === $this->normalise((string) $value)
                    || $this->normalise((string) $label) === $this->normalise((string) $value));

                if ($match === false) {
                    $errors[] = "{$meta['label']}: \"{$value}\" is not one of " . implode(', ', array_values($options)) . '.';
                } else {
                    $data[$field] = $match;
                }

                continue;
            }

            // Excel hands back phone numbers, PINs and codes as numbers; text fields want text.
            if ($type !== 'number' && (is_int($value) || is_float($value))) {
                $value = floor($value) == $value ? (string) (int) $value : (string) $value;
            }

            // A party's Udyam number is stored in one form (UDYAM-WB-10-0039729), however it was typed in the sheet.
            if ($field === 'udyam_no' && str_contains($meta['rules'] ?? '', 'udyam')) {
                $value = \App\Support\TaxIds::normaliseUdyam((string) $value);
            }

            $data[$field] = $value;
        }

        return compact('data', 'errors', 'checkboxes');
    }

    private function lookup(string $model, ?string $labelColumn, string $value): ?int
    {
        $key = $model . '|' . $labelColumn;

        if (! isset($this->lookupCache[$key])) {
            $labelColumn = MasterRegistry::labelColumn($model, $labelColumn);
            $this->lookupCache[$key] = $model::query()->pluck($labelColumn, 'id')
                ->mapWithKeys(fn ($label, $id) => [$this->normalise((string) $label) => (int) $id])->all();
        }

        return $this->lookupCache[$key][$this->normalise($value)] ?? null;
    }

    private function date(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        try {
            return \Illuminate\Support\Carbon::createFromFormat('d/m/Y', (string) $value)->toDateString();
        } catch (\Throwable) {
        }

        try {
            return \Illuminate\Support\Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function truthy(mixed $value): bool
    {
        return in_array($this->normalise((string) $value), ['1', 'yes', 'y', 'true', 'active', 'x'], true);
    }

    private function isBlank(array $cells): bool
    {
        return collect($cells)->every(fn ($c) => $c === null || trim((string) $c) === '');
    }

    private function normalise(string $value): string
    {
        return strtolower(trim(preg_replace('/[\s_]+/', ' ', $value)));
    }

    /** The value that must be unique among the rows of a sheet, when the master declares one. */
    private function duplicateKey(array $data, array $config): ?string
    {
        foreach (['code', 'iso2', 'vehicle_no', 'hs_code'] as $field) {
            if (isset($config['fields'][$field]) && isset($data[$field])) {
                return $field . '|' . strtolower((string) $data[$field]);
            }
        }

        return null;
    }

    private function hint(array $meta): string
    {
        return match ($meta['type'] ?? 'text') {
            'date' => 'e.g. 31/03/2027',
            'checkbox' => 'Yes or No',
            'number' => 'a number',
            'enum' => implode(' / ', array_values($meta['options'] ?? [])),
            'select' => 'a name that exists in the master',
            'geo-state' => 'a state name - matched to an existing one, or added if it is new',
            'auto-code' => 'leave blank to generate one automatically, or give an existing code (e.g. from an old system)',
            default => in_array('required', explode('|', $meta['rules']), true) ? 'required' : '',
        };
    }
}
