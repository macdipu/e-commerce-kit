<?php

namespace App\Domain\Support;

use InvalidArgumentException;

/**
 * Money helpers. All amounts are stored as integers in minor units (100 per currency unit).
 * Never use floats for prices.
 */
final class Money
{
    /** Currencies a shop can use (all with 100 minor units) and their usual symbol. */
    public const SYMBOLS = [
        'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'BDT' => '৳', 'INR' => '₹', 'PKR' => '₨', 'NGN' => '₦',
        'KES' => 'KSh', 'ZAR' => 'R', 'AED' => 'AED', 'SAR' => 'SAR', 'CAD' => 'C$', 'AUD' => 'A$',
    ];

    /** Configured shop currency code, e.g. "USD". */
    public static function currency(): string
    {
        return (string) (settings('business.currency', config('ecom.business.currency', 'BDT')) ?: 'BDT');
    }

    /** Configured shop currency symbol, e.g. "$". */
    public static function symbol(): string
    {
        return (string) (settings('business.currency_symbol', config('ecom.business.currency_symbol', '৳')) ?: '৳');
    }

    /** Convert user input such as "1,250", "1250.50", "$99" or "১২৫০" to minor units. */
    public static function toPoisha(string|int|float|null $taka): int
    {
        if ($taka === null || $taka === '') {
            return 0;
        }
        if (is_int($taka)) {
            return $taka * 100;
        }

        $value = self::normaliseDigits((string) $taka);
        $value = preg_replace('/[^\d.]/', '', $value) ?? '';

        if (! preg_match('/^\d+(\.\d{1,2})?$/', $value)) {
            throw new InvalidArgumentException("\"{$taka}\" is not a valid amount.");
        }

        [$whole, $fraction] = array_pad(explode('.', $value), 2, '0');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    /**
     * Amount reported by a payment gateway ("1270", "1270.5", "1270.00", 1270.5)
     * → minor units, using string maths (no float rounding). Null if unparseable.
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

    /** Minor units → "1270.00" for gateway APIs. */
    public static function toDecimal(int $poisha): string
    {
        return sprintf('%d.%02d', intdiv($poisha, 100), $poisha % 100);
    }

    /** Minor units → plain number string for form inputs, e.g. 125050 → "1250.50", 125000 → "1250". */
    public static function toInput(?int $poisha): string
    {
        if ($poisha === null) {
            return '';
        }
        $taka = intdiv($poisha, 100);
        $rest = $poisha % 100;

        return $rest === 0 ? (string) $taka : sprintf('%d.%02d', $taka, $rest);
    }

    /** Minor units → display string, e.g. 12500000 → "৳1,25,000". */
    public static function format(?int $poisha, ?string $symbol = null): string
    {
        $poisha ??= 0;
        $symbol ??= self::symbol();
        $negative = $poisha < 0;
        $poisha = abs($poisha);
        $whole = intdiv($poisha, 100);
        $rest = $poisha % 100;
        $out = $symbol.self::group($whole).($rest ? sprintf('.%02d', $rest) : '');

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

    /** Remove the configured symbol, common currency symbols and currency codes from input text. */
    public static function stripCurrency(string $value): string
    {
        // "1250Tk" and "Tk1250" count too, so letters (not digits) end a code.
        $codes = implode('|', array_map(strtolower(...), ['tk', 'taka', ...array_keys(self::SYMBOLS)]));

        return (string) preg_replace(['/'.self::symbolPattern().'/u', '/(?<!\p{L})(?:'.$codes.')(?!\p{L})\.?/iu'], '', $value);
    }

    /** Regex (without delimiters) for one currency symbol: the shop's own or a common one, longest first ("C$" before "$"). */
    public static function symbolPattern(): string
    {
        $symbols = array_unique([self::symbol(), ...array_values(self::SYMBOLS), 'R$', '¥', '₩', '₺', '₽']);
        usort($symbols, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        // Symbols made of letters (R, KSh) must not be cut out of a word.
        return '(?:'.implode('|', array_map(fn (string $s) => preg_match('/^\p{L}+$/u', $s) === 1
            ? '(?<!\p{L})'.preg_quote($s, '/').'(?!\p{L})' : preg_quote($s, '/'), $symbols)).')';
    }

    /** Bangladeshi grouping (thousand, lakh, crore): 1250000 → "12,50,000". */
    public static function group(int $number): string
    {
        $digits = (string) abs($number);
        if (strlen($digits) > 3) {
            $digits = preg_replace('/\B(?=(\d{2})+$)/', ',', substr($digits, 0, -3)).','.substr($digits, -3);
        }

        return ($number < 0 ? '-' : '').$digits;
    }

    /** Convert Bangla digits (০-৯) to ASCII. */
    public static function normaliseDigits(string $value): string
    {
        return strtr($value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }
}
