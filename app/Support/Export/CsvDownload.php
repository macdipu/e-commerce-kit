<?php

namespace App\Support\Export;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a list as a CSV file (opens in Excel / Google Sheets).
 *
 * Rows are read in chunks so a big shop never loads everything into memory.
 * Every cell is protected against spreadsheet formula injection: a value that
 * starts with = + - @ (or a tab/CR) gets a leading apostrophe, so a customer
 * named "=HYPERLINK(...)" stays plain text. A UTF-8 BOM keeps Bangla readable
 * in Excel. Callers must check the matching Export permission first and write
 * an audit log entry (exports contain phone numbers).
 *
 * Usage (from a Livewire action or controller):
 *   return CsvDownload::make('orders', ['Order', 'Phone'], $query, fn (Order $o) => [$o->order_number, $o->phone]);
 */
class CsvDownload
{
    /**
     * @param  list<string>  $headings
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|iterable<mixed>  $rows
     * @param  Closure(mixed): list<scalar|null>  $map
     */
    public static function make(string $name, array $headings, Builder|iterable $rows, Closure $map): StreamedResponse
    {
        $file = preg_replace('/[^a-z0-9-]+/i', '-', $name).'-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($headings, $rows, $map) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headings, escape: '');
            $write = function ($row) use ($out, $map) {
                fputcsv($out, array_map([self::class, 'cell'], $map($row)), escape: '');
            };
            if ($rows instanceof Builder) {
                $rows->lazyById(500)->each($write);
            } else {
                foreach ($rows as $row) {
                    $write($row);
                }
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** One safe cell value. */
    public static function cell(mixed $value): string
    {
        $value = $value === null ? '' : (is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value);
        if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value) === 1 && ! is_numeric($value)) {
            return "'".$value;
        }

        return $value;
    }

    /** Money from integer poisha to a plain taka figure for spreadsheets (e.g. 125050 -> "1250.50"). */
    public static function taka(?int $poisha): string
    {
        return $poisha === null ? '' : number_format($poisha / 100, 2, '.', '');
    }
}
