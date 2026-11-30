<?php

namespace App\Support;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A one-sheet Excel download of a list screen, written row by row so a long list never sits in memory.
 * Amounts go in as plain numbers so they add up in Excel; dates as d-m-Y text, like the screens.
 */
class Spreadsheet
{
    /**
     * @param  string[]  $headers
     * @param  iterable<mixed>  $rows  the records; $mapper turns each into one row of cells
     */
    public static function download(string $filename, array $headers, iterable $rows, callable $mapper): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows, $mapper) {
            $writer = new Writer();
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues($headers));

            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues(array_map(self::cell(...), $mapper($row))));
            }

            $writer->close();
        }, $filename . '.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Whether a list request asked for its Excel copy (`?export=xlsx`). */
    public static function wanted(\Illuminate\Http\Request $request): bool
    {
        return $request->input('export') === 'xlsx';
    }

    private static function cell(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format('d-m-Y'),
            is_bool($value) => $value ? 'Yes' : 'No',
            is_int($value), is_float($value), is_string($value), $value === null => $value,
            default => (string) $value,
        };
    }
}
