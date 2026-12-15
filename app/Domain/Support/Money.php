<?php

namespace App\Domain\Support;

use InvalidArgumentException;

/**
 * Money helpers. All amounts are integers in poisha (1 BDT = 100 poisha).
 * Never use floats for prices.
 */
final class Money
{
    /** Convert user input such as "1,250", "1250.50" or "১২৫০" to poisha. */
    public static function toPoisha(string|int|float|null $taka): int
    {
        if ($taka === null || $taka === '') {
            return 0;
        }
        if (is_int($taka)) {
            return $taka * 100;
        }

        $value = self::normaliseDigits((string) $taka);
        $value = str_replace([',', ' ', '৳'], '', $value);

        if (! preg_match('/^\d+(\.\d{1,2})?$/', $value)) {
            throw new InvalidArgumentException("\"{$taka}\" is not a valid amount.");
        }

        [$whole, $fraction] = array_pad(explode('.', $value), 2, '0');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    /**
     * Amount reported by a payment gateway ("1270", "1270.5", "1270.00", 1270.5)
     * → poisha, using string maths (no float rounding). Null if unparseable.
     */
    public static function fromGateway(string|int|float|null $amount): ?int
    {
        if ($amount === null || $amount === '') {
            return null;
        }
        $s = is_float($amount) ? number_format($amount, 2, '.', '') : str_replace([',', ' '], '', (string) $amount);
        if (! preg_match('/^(\d+)(?:\.(\d+))?$/', $s, $m)) {
            return null;
        }
        $fraction = str_pad(substr($m[2] ?? '', 0, 2), 2, '0');

        return (int) $m[1] * 100 + (int) $fraction;
    }

    /** Poisha → "1270.00" for gateway APIs. */
    public static function toDecimal(int $poisha): string
    {
        return sprintf('%d.%02d', intdiv($poisha, 100), $poisha % 100);
    }

    /** Poisha → plain number string for form inputs, e.g. 125050 → "1250.50", 125000 → "1250". */
    public static function toInput(?int $poisha): string
    {
        if ($poisha === null) {
            return '';
        }
        $taka = intdiv($poisha, 100);
        $rest = $poisha % 100;

        return $rest === 0 ? (string) $taka : sprintf('%d.%02d', $taka, $rest);
    }

    /** Poisha → display string, e.g. 125000 → "৳1,250". */
    public static function format(?int $poisha, ?string $symbol = null): string
    {
        $poisha ??= 0;
        $symbol ??= (string) settings('business.currency_symbol', '৳');
        $negative = $poisha < 0;
        $poisha = abs($poisha);
        $taka = intdiv($poisha, 100);
        $rest = $poisha % 100;
        $out = $symbol.self::groupBangladeshi($taka).($rest ? sprintf('.%02d', $rest) : '');

        return $negative ? '-'.$out : $out;
    }

    /** Percentage saved, rounded down, e.g. price 900 vs compare 1000 → 10. */
    public static function discountPercent(int $price, ?int $compareAt): int
    {
        if (! $compareAt || $compareAt <= $price) {
            return 0;
        }

        return (int) floor(($compareAt - $price) * 100 / $compareAt);
    }

    /** Lakh/crore style grouping used in Bangladesh: 1250000 → "12,50,000". */
    public static function groupBangladeshi(int $number): string
    {
        $s = (string) $number;
        if (strlen($s) <= 3) {
            return $s;
        }
        $last3 = substr($s, -3);
        $rest = substr($s, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);

        return $rest.','.$last3;
    }

    /** Convert Bangla digits (০-৯) to ASCII. */
    public static function normaliseDigits(string $value): string
    {
        return strtr($value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }
}
