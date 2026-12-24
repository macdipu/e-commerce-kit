<?php

namespace App\Domain\Content;

/**
 * Keeps text readable on any colour a shop owner picks (Settings → Business).
 * Contrast is worked out the WCAG way; 4.5 is the usual minimum for normal text.
 */
class ReadableColour
{
    public const INK = '#16181d';

    /** Text colour for a button filled with $hex: white when it can be read (large, bold text: 3:1), else dark ink. */
    public static function on(string $hex): string
    {
        return self::contrast($hex, '#ffffff') >= 3 ? '#ffffff' : self::INK;
    }

    /** The same colour, darkened only as much as needed to be read as text on white. */
    public static function asText(string $hex): string
    {
        $rgb = self::rgb($hex);
        for ($i = 0; $i < 40 && self::contrast(self::hex($rgb), '#ffffff') < 4.5; $i++) {
            $rgb = array_map(fn (int $c) => (int) floor($c * 0.95), $rgb);
        }

        return self::hex($rgb);
    }

    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function (int $c) {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /** @return array{int, int, int} */
    private static function rgb(string $hex): array
    {
        $n = (int) hexdec(ltrim($hex, '#'));

        return [($n >> 16) & 255, ($n >> 8) & 255, $n & 255];
    }

    /** @param  array<int, int>  $rgb */
    private static function hex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', ...$rgb);
    }
}
