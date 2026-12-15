<?php

namespace App\Domain\Support;

/**
 * Bangladeshi mobile numbers.
 * Canonical storage format: 11 digits "01XXXXXXXXX".
 */
final class Phone
{
    /** Valid operator prefixes: 013–019. */
    public const PATTERN = '/^01[3-9]\d{8}$/';

    /** Normalise "+880 1712-345678", "8801712345678", "০১৭১২৩৪৫৬৭৮" → "01712345678"; null if invalid. */
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }
        $digits = preg_replace('/\D/', '', Money::normaliseDigits($input)) ?? '';

        if (str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '88') && strlen($digits) === 13) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            $digits = '0'.$digits;
        }

        return preg_match(self::PATTERN, $digits) ? $digits : null;
    }

    /**
     * Find every mobile number in free text, such as a pasted address or chat message:
     * "01 67622-5090", "+880 1712-345678", "8801712345678", Bangla digits. Other numbers
     * (house numbers, postcodes, amounts) are skipped. Each number once, in the order found.
     *
     * @return list<string>
     */
    public static function extractAll(?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }
        // Runs of digits that may be split by spaces, dashes, dots or brackets on one line.
        preg_match_all('/\d(?:[ \t.\-()\x{00A0}]*\d)*/u', Money::normaliseDigits($text), $runs);

        $found = [];
        foreach ($runs[0] as $run) {
            $digits = preg_replace('/\D/', '', $run) ?? '';
            if (preg_match_all('/(?:88)?(01[3-9]\d{8})/', $digits, $m)) {
                array_push($found, ...$m[1]);
            } elseif (strlen($digits) === 10 && preg_match('/^1[3-9]/', $digits)) {
                $found[] = '0'.$digits; // typed without the leading 0
            }
        }

        return array_values(array_unique($found));
    }

    public static function isValid(?string $input): bool
    {
        return self::normalize($input) !== null;
    }

    /** "01712345678" → "8801712345678" (E.164 without "+", as Meta CAPI expects). */
    public static function toE164Digits(string $normalized): string
    {
        return '88'.$normalized;
    }

    /** Mask for staff without "view phone" permission: 01712345678 → "017•••••678". */
    public static function mask(?string $phone): string
    {
        if (! $phone || strlen($phone) < 6) {
            return '•••';
        }

        return substr($phone, 0, 3).str_repeat('•', strlen($phone) - 6).substr($phone, -3);
    }
}
