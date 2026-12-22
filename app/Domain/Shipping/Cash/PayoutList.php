<?php

namespace App\Domain\Shipping\Cash;

use App\Domain\Support\Money;
use InvalidArgumentException;

/**
 * Reads a courier's payout list: typed lines, cells pasted from Excel, or a CSV file.
 * Couriers all use their own columns, so the columns are guessed from the headings and
 * staff can change the guess. Only the parcel number and the amounts are kept.
 */
class PayoutList
{
    public const MAX_ROWS = 1000;

    /** Heading words, best match first. Spaces stand for any separator. */
    private const WORDS = [
        'fee2' => ['cod charge', 'cod fee', 'collection charge'],
        'fee' => ['delivery charge', 'delivery fee', 'shipping charge', 'total charge', 'total fee', 'charge', 'fee'],
        'collected' => ['collected amount', 'cash collected', 'collected', 'cash collection', 'collection', 'cod amount', 'cod', 'cash'],
        'parcel' => ['consignment id', 'consignment', 'tracking', 'parcel id', 'parcel', 'cid', 'invoice', 'order'],
    ];

    /** @param list<list<string>> $rows  @param list<string> $headings */
    private function __construct(public array $rows, public array $headings) {}

    public static function read(string $raw): self
    {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', mb_scrub($raw, 'UTF-8')) ?? '';

        $written = array_filter(array_map('trim', preg_split('/\R/', $raw) ?: []), fn ($l) => $l !== '');
        // "DD123 1,200 60": typed with spaces, and the comma belongs to the amount.
        $typed = collect($written)->every(fn ($l) => preg_match('/^[^\s,;"]+( +[\d০-৯]+(,[\d০-৯]+)*(\.[\d০-৯]+)?)+$/u', $l) === 1);
        $separator = $typed ? null : collect(["\t", ';', ','])->first(fn ($s) => collect($written)->filter(fn ($l) => str_contains($l, $s))->count() * 2 >= max(1, count($written)));

        $rows = [];
        if ($separator === null) { // typed by hand: "DD123 1200 60"
            foreach (preg_split('/\R/', $raw) ?: [] as $line) {
                $rows[] = preg_split('/\s+/', trim($line)) ?: [];
            }
        } else {
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, $raw);
            rewind($stream);
            while (($row = fgetcsv($stream, null, $separator, '"', '')) !== false && count($rows) <= self::MAX_ROWS + 20) {
                $rows[] = array_map(fn ($c) => trim((string) $c), $row);
            }
            fclose($stream);
        }
        $rows = array_values(array_filter($rows, fn (array $r) => implode('', $r) !== ''));

        // The headings may stand below a title ("Payment invoice 123").
        foreach (array_slice($rows, 0, 10) as $i => $row) {
            $guess = self::guess($row);
            if ($guess['parcel'] !== null && $guess['collected'] !== null) {
                return new self(array_slice($rows, $i + 1), $row);
            }
        }
        if ($rows !== [] && preg_match('/[0-9০-৯]/u', implode('', $rows[0])) !== 1) {
            return new self(array_slice($rows, 1), $rows[0]);
        }

        return new self($rows, []);
    }

    /** @return array<int, string> column number => name, for the dropdowns */
    public function columns(): array
    {
        $count = max([0, count($this->headings), ...array_map('count', array_slice($this->rows, 0, 50))]);
        $names = [];
        for ($i = 0; $i < min($count, 40); $i++) {
            $names[$i] = ($this->headings[$i] ?? '') !== '' ? mb_substr($this->headings[$i], 0, 40) : 'Column '.($i + 1);
        }

        return $names;
    }

    /** @return array{parcel: ?int, collected: ?int, fee: ?int, fee2: ?int} */
    public function suggestedColumns(): array
    {
        if ($this->headings !== []) {
            return self::guess($this->headings);
        }
        $count = count($this->columns());

        return ['parcel' => $count > 0 ? 0 : null, 'collected' => $count > 1 ? 1 : null, 'fee' => $count > 2 ? 2 : null, 'fee2' => null];
    }

    /**
     * @param  list<string>  $headings
     * @return array{parcel: ?int, collected: ?int, fee: ?int, fee2: ?int}
     */
    private static function guess(array $headings): array
    {
        $names = array_map(fn ($h) => ' '.trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($h))).' ', $headings);
        $found = [];
        foreach (self::WORDS as $what => $words) {
            $found[$what] = null;
            foreach ($words as $word) {
                foreach ($names as $i => $name) {
                    // A date or status is never the parcel number or an amount ("Collection date").
                    if (str_contains($name, ' '.$word.' ') && ! in_array($i, $found, true) && preg_match('/ (date|time|status|type) /', $name) !== 1) {
                        $found[$what] = $i;
                        break 2;
                    }
                }
            }
        }

        return ['parcel' => $found['parcel'], 'collected' => $found['collected'], 'fee' => $found['fee'], 'fee2' => $found['fee2']];
    }

    /**
     * The list as parcel lines, in poisha.
     *
     * @param  array{parcel: int, collected: int, fee: ?int, fee2: ?int}  $columns
     * @return list<array{ref: string, collected: int, fee: int}>
     *
     * @throws PayoutException when a row cannot be read: nothing is guessed about money
     */
    public function lines(array $columns): array
    {
        $lines = [];
        $offset = $this->headings !== [] ? 2 : 1;
        foreach ($this->rows as $i => $row) {
            $ref = ltrim(trim(Money::normaliseDigits($row[$columns['parcel']] ?? ''), " \t'\""), '#');
            if ($ref === '' || preg_match('/^(grand |sub ?)?total\b|^মোট/iu', $ref) === 1) {
                continue; // the sum at the end of the list
            }
            $where = 'Row '.($i + $offset)." ({$ref}): ";
            if (preg_match('/^\d(\.\d+)?E\+\d+$/i', $ref) === 1) {
                throw new PayoutException($where.'Excel shortened the parcel number. Make that column a plain number in Excel, then copy it again.');
            }
            if (mb_strlen($ref) > 64) {
                throw new PayoutException($where.'the parcel number is too long. Is the right column chosen?');
            }
            $key = mb_strtolower($ref);
            if (isset($lines[$key])) {
                throw new PayoutException($where.'this parcel is in the list twice.');
            }
            $collected = self::amount($row[$columns['collected']] ?? '');
            if ($collected === null || $collected < 0) {
                throw new PayoutException($where.'“'.mb_substr($row[$columns['collected']] ?? '', 0, 30).'” is not an amount of cash.');
            }
            $fee = 0;
            foreach (array_unique(array_filter([$columns['fee'], $columns['fee2']], fn ($c) => $c !== null)) as $column) {
                $part = self::amount($row[$column] ?? '');
                if ($part === null) {
                    throw new PayoutException($where.'“'.mb_substr($row[$column] ?? '', 0, 30).'” is not a charge.');
                }
                $fee += abs($part); // some lists write charges as "-60"
            }
            $lines[$key] = ['ref' => $ref, 'collected' => $collected, 'fee' => $fee];
            if (count($lines) > self::MAX_ROWS) {
                throw new PayoutException('A payout can have up to '.self::MAX_ROWS.' parcels. Split the list into two payouts.');
            }
        }
        if ($lines === []) {
            throw new PayoutException('There are no parcels in this list.');
        }

        return array_values($lines);
    }

    /** "৳1,250.50", "1250 Tk", "-60" or "" (nothing) → poisha; null when it is not an amount. */
    private static function amount(string $text): ?int
    {
        $text = trim((string) preg_replace('/৳|(?<![a-z])(tk|bdt|taka)\b\.?/iu', '', str_replace('−', '-', Money::normaliseDigits($text))));
        if ($text === '' || $text === '-') {
            return 0;
        }
        $sign = 1;
        if (preg_match('/^\((.+)\)$/', $text, $m) === 1 || preg_match('/^-(.+)$/', $text, $m) === 1) {
            [$sign, $text] = [-1, $m[1]];
        }
        if (preg_match('/^[\d,]{1,12}(\.\d{1,2}0*)?$/', $text) !== 1) {
            return null;
        }
        try {
            return $sign * Money::toPoisha((string) preg_replace('/(\.\d{2})0+$/', '$1', $text));
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
