<?php

namespace App\Domain\Landing;

/**
 * Bangla fonts a landing block can use. The files live in public/fonts/landing and are
 * served by the shop itself; a page loads only the fonts its blocks actually use.
 */
final class LandingFonts
{
    /** key => [label, CSS family, file name stem, weights, generic fallback] */
    public const FONTS = [
        'noto_sans' => ['Noto Sans Bengali (clean)', 'Noto Sans Bengali', 'noto-sans-bengali', [400, 700], 'sans-serif'],
        'anek' => ['Anek Bangla (modern)', 'Anek Bangla', 'anek-bangla', [400, 700], 'sans-serif'],
        'baloo' => ['Baloo Da (round, friendly)', 'Baloo Da 2', 'baloo-da-2', [400, 700], 'sans-serif'],
        'noto_serif' => ['Noto Serif Bengali (classic)', 'Noto Serif Bengali', 'noto-serif-bengali', [400, 700], 'serif'],
        'tiro' => ['Tiro Bangla (book style)', 'Tiro Bangla', 'tiro-bangla', [400], 'serif'],
        'galada' => ['Galada (handwritten headline)', 'Galada', 'galada', [400], 'cursive'],
    ];

    private const RANGES = [
        'bengali' => 'U+0951-0952,U+0964-0965,U+0980-09FE,U+1CD0,U+1CD2,U+1CD5-1CD6,U+1CD8,U+1CE1,U+1CEA,U+1CED,U+1CF2,U+1CF5-1CF7,U+200C-200D,U+20B9,U+25CC,U+A8F1',
        'latin' => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD',
    ];

    /** @return array<string, string> choices for the builder, the shop font first */
    public static function options(): array
    {
        return ['default' => 'Shop font'] + array_map(fn (array $f) => $f[0], self::FONTS);
    }

    /** The font-family value of a font, or null for the shop font / an unknown key. */
    public static function family(string $key): ?string
    {
        $font = self::FONTS[$key] ?? null;

        return $font ? "'".$font[1]."', var(--font-hind, 'Hind Siliguri'), ".$font[4] : null;
    }

    /**
     * The @font-face rules for these fonts (unknown keys are skipped).
     *
     * @param  iterable<string>  $keys
     */
    public static function css(iterable $keys): string
    {
        $css = '';
        foreach (array_unique([...$keys]) as $key) {
            if (! $font = self::FONTS[$key] ?? null) {
                continue;
            }
            foreach ($font[3] as $weight) {
                foreach (self::RANGES as $subset => $range) {
                    $css .= "@font-face{font-family:'".$font[1]."';font-style:normal;font-weight:".$weight.';font-display:swap;'
                        ."src:url('".asset('fonts/landing/'.$font[2].'-'.$subset.'-'.$weight.'-normal.woff2')."') format('woff2');unicode-range:".$range.';}';
                }
            }
        }

        return $css;
    }
}
