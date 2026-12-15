<?php

namespace App\Domain\Printing;

use Illuminate\Support\HtmlString;

/**
 * Code 128 barcodes drawn as SVG, so labels need no image files and no
 * barcode library. Any courier scanner reads them.
 *
 * Digits-only values with an even length use set C (two digits per symbol,
 * so long consignment numbers stay short). Everything else uses set B
 * (printable ASCII). Other characters are dropped.
 */
final class Code128
{
    /** Bar/space widths for symbol values 0–106 (106 is the stop symbol). */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    private const START_B = 104;

    private const START_C = 105;

    private const STOP = 106;

    /** Quiet zone each side, in modules (scanners need white space around the bars). */
    private const QUIET = 10;

    /**
     * Symbol values for the text, including start, checksum and stop.
     *
     * @return list<int>
     */
    public static function symbols(string $value): array
    {
        $value = self::clean($value);
        if ($value === '') {
            return [];
        }

        if (preg_match('/^\d+$/', $value) && strlen($value) % 2 === 0 && strlen($value) >= 4) {
            $codes = [self::START_C];
            foreach (str_split($value, 2) as $pair) {
                $codes[] = (int) $pair;
            }
        } else {
            $codes = [self::START_B];
            foreach (str_split($value) as $char) {
                $codes[] = ord($char) - 32;
            }
        }

        $sum = $codes[0];
        foreach (array_slice($codes, 1) as $i => $code) {
            $sum += $code * ($i + 1);
        }
        $codes[] = $sum % 103;
        $codes[] = self::STOP;

        return $codes;
    }

    /** Printable ASCII only, at most 48 characters. */
    public static function clean(string $value): string
    {
        return substr((string) preg_replace('/[^\x20-\x7E]/', '', trim($value)), 0, 48);
    }

    /**
     * The barcode as an inline SVG. It stretches to the width of its box;
     * the height comes from CSS (class "bc"). Empty when there is nothing to encode.
     */
    public static function svg(string $value, string $class = 'bc'): HtmlString
    {
        $codes = self::symbols($value);
        if ($codes === []) {
            return new HtmlString('');
        }

        $x = self::QUIET;
        $rects = '';
        foreach ($codes as $code) {
            $widths = self::PATTERNS[$code];
            foreach (str_split($widths) as $i => $w) {
                if ($i % 2 === 0) {
                    $rects .= 'M'.$x.' 0h'.$w.'v10h-'.$w.'z';
                }
                $x += (int) $w;
            }
        }
        $width = $x + self::QUIET;

        return new HtmlString(
            '<svg class="'.e($class).'" viewBox="0 0 '.$width.' 10" preserveAspectRatio="none" role="img" aria-label="Barcode '.e(self::clean($value)).'">'
            .'<path d="'.$rects.'" fill="#000" shape-rendering="crispEdges"/></svg>'
        );
    }
}
