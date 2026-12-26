<?php

namespace App\Domain\Support;

/**
 * Phone numbers of a shop in Bangladesh. Mobile numbers are kept as 01XXXXXXXXX; numbers from abroad
 * (+1 415 555 2671, family who order from there) as digits with the country code.
 */
final class Phone
{
    /** Valid Bangladeshi operator prefixes: 013-019. */
    public const PATTERN = '/^01[3-9]\d{8}$/';

    /** International / general E.164-like digits: 7 to 15 digits, no leading zero. */
    public const GENERIC_PATTERN = '/^[1-9]\d{6,14}$/';

    /** Normalise a Bangladeshi number to 01XXXXXXXXX, or one from abroad to digits with its country code; null if invalid. */
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }
        $digits = preg_replace('/\D/', '', Money::normaliseDigits($input)) ?? '';

        // 880…, 88… or a missing leading 0.
        $bd = $digits;
        if (str_starts_with($bd, '880')) {
            $bd = substr($bd, 2);
        } elseif (str_starts_with($bd, '88') && strlen($bd) === 13) {
            $bd = substr($bd, 2);
        } elseif (strlen($bd) === 10 && str_starts_with($bd, '1')) {
            $bd = '0'.$bd;
        }
        if (preg_match(self::PATTERN, $bd)) {
            return $bd;
        }

        // Text with words in it (a pasted address) is not a number, and 880 is only ever Bangladesh.
        if (preg_match('/\p{L}/u', $input) || str_starts_with($digits, '880')) {
            return null;
        }

        return preg_match(self::GENERIC_PATTERN, $digits) ? $digits : null;
    }

    /**
     * Find every phone number in free text, such as a pasted address or chat message.
     * Other numbers (house numbers, postcodes, amounts) are skipped. Each number once.
     *
     * @return list<string>
     */
    public static function extractAll(?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }
        // Runs of digits that may be split by spaces, dashes, dots or brackets on one line.
        preg_match_all('/\+?\d(?:[ \t.\-()\x{00A0}]*\d)*/u', Money::normaliseDigits($text), $runs);

        $found = [];
        foreach ($runs[0] as $run) {
            $digits = preg_replace('/\D/', '', $run) ?? '';
            if (preg_match_all('/(?:88)?(01[3-9]\d{8})/', $digits, $m)) {
                array_push($found, ...$m[1]);
            } elseif (strlen($digits) === 10 && preg_match('/^1[3-9]/', $digits)) {
                $found[] = '0'.$digits; // typed without the leading 0
            } elseif ((str_starts_with($run, '+') || strlen($digits) >= 10) && ($normalized = self::normalize($run)) !== null) {
                $found[] = $normalized; // from abroad; shorter runs may be dates or postcodes
            }
        }

        return array_values(array_unique($found));
    }

    public static function isValid(?string $input): bool
    {
        return self::normalize($input) !== null;
    }

    /** Digits for Meta CAPI: country code + number, no "+". */
    public static function toE164Digits(string $normalized): string
    {
        return str_starts_with($normalized, '01') && strlen($normalized) === 11
            ? '88'.$normalized
            : $normalized;
    }

    /** Mask for staff without "view phone" permission: 01XXXXXX123 → "01X•••••123". */
    public static function mask(?string $phone): string
    {
        if (! $phone || strlen($phone) < 6) {
            return '•••';
        }

        return substr($phone, 0, 3).str_repeat('•', strlen($phone) - 6).substr($phone, -3);
    }
}
