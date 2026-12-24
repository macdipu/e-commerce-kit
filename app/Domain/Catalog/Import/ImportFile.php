<?php

namespace App\Domain\Catalog\Import;

use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Support\Money;

/**
 * Reads a product list saved as CSV. Columns are found by their heading, in any order, so the
 * sample file, the shop's own product export and most lists from elsewhere all work.
 */
class ImportFile
{
    public const MAX_ROWS = 2000;

    public const MAX_BYTES = 700_000;

    /** field => headings that mean it (lower case, only letters and digits, single spaces) */
    private const HEADINGS = [
        'name' => ['name', 'product name', 'product', 'title', 'নাম', 'পণ্যের নাম'],
        'sku' => ['sku', 'product code', 'code', 'কোড'],
        'price' => ['price', 'selling price', 'sale price', 'দাম', 'মূল্য'],
        'compare' => ['compare at price', 'regular price', 'old price', 'আগের দাম'],
        'cost' => ['cost price', 'cost', 'buying price', 'ক্রয়মূল্য'],
        'stock' => ['stock', 'quantity', 'qty', 'স্টক'],
        'low' => ['low stock alert', 'low stock alert at'],
        'categories' => ['categories', 'category', 'ক্যাটাগরি'],
        'brand' => ['brand', 'ব্র্যান্ড'],
        'status' => ['status'],
        'short' => ['short description'],
        'description' => ['description', 'বিবরণ'],
        'weight' => ['weight g', 'weight grams', 'weight'],
        'unit' => ['unit'],
        'warranty' => ['warranty months', 'warranty'],
        'tags' => ['tags'],
        'photos' => ['photos', 'photo', 'images', 'image'],
        'option1' => ['option 1', 'option1 name'], 'value1' => ['value 1', 'option1 value'],
        'option2' => ['option 2', 'option2 name'], 'value2' => ['value 2', 'option2 value'],
        'option3' => ['option 3', 'option3 name'], 'value3' => ['value 3', 'option3 value'],
    ];

    /** @param list<array<string, mixed>> $rows  @param list<string> $unused headings that mean nothing here */
    private function __construct(public array $rows, public array $unused) {}

    public static function read(string $raw): self
    {
        if (strlen($raw) > self::MAX_BYTES) {
            throw new ImportException('This file is too big (up to 700 KB). Split it into two files.');
        }
        if (! mb_check_encoding($raw, 'UTF-8')) {
            throw new ImportException('The letters in this file cannot be read. In Excel choose File, Save as, "CSV UTF-8 (Comma delimited)".');
        }
        $raw = (string) preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $first = strtok($raw, "\r\n") ?: '';
        $separator = collect([',', ';', "\t"])->sortByDesc(fn ($s) => substr_count($first, $s))->first();

        $lines = self::lines($raw, $separator);
        $headings = $lines === [] ? [] : $lines[array_key_first($lines)];
        unset($lines[array_key_first($lines) ?? 0]);
        [$columns, $unused] = self::columns($headings);
        if (! in_array('sku', $columns, true) && ! in_array('name', $columns, true)) {
            throw new ImportException('The first row must hold the column names, such as Name, SKU and Price. Download the sample file to see how.');
        }

        $rows = [];
        foreach ($lines as $number => $cells) {
            $row = ['line' => $number, 'details' => []];
            foreach ($columns as $i => $field) {
                $value = $cells[$i] ?? '';
                if ($value === '') {
                    continue;
                }
                if (is_int($field)) {
                    $row['details'][$field] = $value;
                } else {
                    $row[$field] = $value;
                }
            }
            if (count($row) > 2 || $row['details'] !== []) {
                $rows[] = $row;
            }
        }
        if ($rows === []) {
            throw new ImportException('There are no products in this file.');
        }

        return new self($rows, $unused);
    }

    /** @return array<int, list<string>> row number as in Excel => cells; empty rows are left out but counted */
    private static function lines(string $raw, string $separator): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $raw);
        rewind($stream);
        $lines = [];
        for ($number = 1; ($cells = fgetcsv($stream, null, $separator, '"', '')) !== false; $number++) {
            $cells = array_map(fn ($c) => self::cell((string) $c), $cells);
            if (implode('', $cells) !== '') {
                $lines[$number] = $cells;
            }
            if (count($lines) > self::MAX_ROWS + 1) {
                throw new ImportException('This file has more than '.number_format(self::MAX_ROWS).' rows. Split it into smaller files.');
            }
        }
        fclose($stream);

        return $lines;
    }

    /**
     * @param  list<string>  $headings
     * @return array{0: array<int, string|int>, 1: list<string>} column number => field name or product detail id; headings not used
     */
    private static function columns(array $headings): array
    {
        $fields = [];
        foreach (self::HEADINGS as $field => $names) {
            $fields += array_fill_keys($names, $field);
        }
        $details = ProductDetail::query()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [self::plain((string) $name) => (int) $id])->all();

        $columns = [];
        $unused = [];
        foreach ($headings as $i => $heading) {
            $name = self::plain($heading);
            // "Price (USD)", as the product export writes it, is the price in any shop currency.
            $name = (string) preg_replace('/^((?:compare at |cost )?price) (?:'.strtolower(implode('|', array_keys(Money::SYMBOLS))).')$/', '$1', $name);
            $detail = str_starts_with($name, 'detail ') ? substr($name, 7) : $name; // "Detail: Brand" when a detail has a column's name
            $field = $fields[$name] ?? $details[$detail] ?? null;
            if ($field !== null && in_array($field, $columns, true)) {
                throw new ImportException('The column “'.mb_substr($heading, 0, 40).'” is in the file twice.');
            }
            if ($field !== null) {
                $columns[$i] = $field;
            } elseif ($heading !== '') {
                $unused[] = mb_substr($heading, 0, 40);
            }
        }

        return [$columns, $unused];
    }

    private static function plain(string $heading): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower($heading)));
    }

    /** The export puts ' before = + - @ so Excel does not run it as a formula: taken off again here. */
    private static function cell(string $cell): string
    {
        $cell = trim((string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $cell));

        return preg_match("/^'[=+\-@]/", $cell) === 1 ? substr($cell, 1) : $cell;
    }
}
