<?php

namespace App\Domain\Support;

use InvalidArgumentException;

/**
 * Money helpers. All amounts are stored as integers in minor units (100 per currency unit).
 * Never use floats for prices.
 */
final class Money
{
    /** Configured shop currency code, e.g. "USD". */
    public static function currency(): string
    {
        return (string) (settings('business.currency', config('ecom.business.currency', 'USD')) ?: 'USD');
    }

    /** Configured shop currency symbol, e.g. "$". */
    public static function symbol(): string
    {
        return (string) (settings('business.currency_symbol', config('ecom.business.currency_symbol', '$')) ?: '$');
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

    /** Minor units → display string, e.g. 125000 → "$1,250". */
    public static function format(?int $poisha, ?string $symbol = null): string
    {
        $poisha ??= 0;
        $symbol ??= self::symbol();
        $negative = $poisha < 0;
        $poisha = abs($poisha);
        $whole = intdiv($poisha, 100);
        $rest = $poisha % 100;
        $out = $symbol.number_format($whole).($rest ? sprintf('.%02d', $rest) : '');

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
        $symbols = array_values(array_unique(array_filter([
            self::symbol(), '৳', '$', '€', '£', '₹', '₨', '₦', '¥', '₩', '₺', '₽', 'C$', 'A$', 'R$',
        ], fn ($s) => $s !== '')));
        $value = str_replace($symbols, '', $value);

        return (string) (preg_replace('/\b(?:tk|taka|bdt|usd|eur|gbp|inr|pkr|ngn|kes|zar|aed|sar|cad|aud|jpy|cny)\b\.?/iu', '', $value) ?? $value);
    }

    /** Standard thousands grouping: 1250000 → "1,250,000". */
    public static function group(int $number): string
    {
        return number_format($number);
    }

    /** @deprecated Use group() for the general template; kept as a compatibility alias. */
    public static function groupBangladeshi(int $number): string
    {
        return self::group($number);
    }

    /** Convert Bangla digits (০-৯) to ASCII. */
    public static function normaliseDigits(string $value): string
    {
        return strtr($value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }
}
