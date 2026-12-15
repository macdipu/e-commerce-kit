<?php

namespace App\Domain\Printing;

use App\Addons\Hooks;

/**
 * Every invoice and sticker design the shop can print. Each one has a fixed
 * paper size (millimetres; a null height grows with the content, for label
 * rolls), how many product rows fit on one sheet before the order continues
 * on the next, and its Blade view under resources/views/print/designs.
 *
 * Numbers follow the common Bangladeshi order-panel numbering, so a merchant
 * moving from another panel finds "their" layout under the same number.
 */
final class PrintDesigns
{
    public const DEFAULT_INVOICE = 'invoice-5';

    public const DEFAULT_STICKER = 'sticker-2';

    private const IN = 25.4;

    /**
     * @return array<string, array{key: string, kind: string, name: string, about: string, w: float, h: float|null, rows: int|null, perUnit: bool, size: string, view: string}>
     */
    public static function all(): array
    {
        $in = self::IN;
        $list = [
            // key, name, about, width, height, rows per sheet, one row per unit
            ['invoice-1', 'Invoice 1', 'Product photos, coloured bands and a signature line', 210, 297, 12],
            ['invoice-2', 'Invoice 2', 'Bold black and white with a dark footer bar', 210, 297, 14],
            ['invoice-5', 'Invoice 5', 'Half page in three columns: customer, shop, invoice', 200, 148, 6],
            ['invoice-13', 'Invoice 13', 'A5 landscape with weight column and ruled totals', 210, 148, 5],

            ['sticker-2', 'Sticker 2', 'Full address with a ruled product table and totals', 3 * $in, 4 * $in, 6],
            ['sticker-pos', 'POS receipt', '80 mm receipt roll with a dark total bar', 80, null, null],
            ['sticker-7', 'Sticker 7', 'Courier label: customer beside barcode, courier barcode below', 50, 75, null],
            ['sticker-10', 'Sticker 10', '2-inch roll, grows with the order', 2 * $in, null, null],
            ['sticker-14', 'Sticker 14', 'Picking label: one row per unit, big phone number', 3 * $in, 4 * $in, 8, true],
        ];

        // Add-ons add designs with their own views (Hooks::printDesign).
        $all = [...array_map(fn (array $row) => ['row' => $row, 'view' => 'print.designs.'.$row[0]], $list), ...app(Hooks::class)->printDesigns()];

        $out = [];
        foreach ($all as ['row' => $row, 'view' => $view]) {
            [$key, $name, $about, $w, $h, $rows] = $row;
            $w = round((float) $w, 1);
            $h = $h === null ? null : round((float) $h, 1);
            $out[$key] = [
                'key' => $key,
                'kind' => str_starts_with($key, 'invoice') ? 'invoice' : 'sticker',
                'name' => $name,
                'about' => $about,
                'w' => $w,
                'h' => $h,
                'rows' => $rows,
                'perUnit' => (bool) ($row[6] ?? false),
                'size' => self::sizeLabel($w, $h),
                'view' => $view,
            ];
        }

        return $out;
    }

    /** @return array<string, array{key: string, kind: string, name: string, about: string, w: float, h: float|null, rows: int|null, perUnit: bool, size: string, view: string}> */
    public static function ofKind(string $kind): array
    {
        return array_filter(self::all(), fn ($d) => $d['kind'] === $kind);
    }

    /** @return array{key: string, kind: string, name: string, about: string, w: float, h: float|null, rows: int|null, perUnit: bool, size: string, view: string}|null */
    public static function find(?string $key): ?array
    {
        return self::all()[(string) $key] ?? null;
    }

    public static function exists(?string $key, ?string $kind = null): bool
    {
        $d = self::find($key);

        return $d !== null && ($kind === null || $d['kind'] === $kind);
    }

    /** "A4", "A5 landscape", "3 × 4 in", "80 mm roll", "200 × 148 mm". */
    private static function sizeLabel(float $w, ?float $h): string
    {
        $inch = fn (float $mm) => abs($mm / self::IN - round($mm / self::IN, 1)) < 0.01 && fmod(round($mm / self::IN, 1), 0.5) == 0;

        return match (true) {
            $w == 210.0 && $h == 297.0 => 'A4',
            $w == 210.0 && $h == 148.0 => 'A5 landscape',
            $h === null => ($inch($w) ? rtrim(rtrim(number_format($w / self::IN, 1), '0'), '.').'-inch' : (int) $w.' mm').' roll',
            $inch($w) && $inch($h) => rtrim(rtrim(number_format($w / self::IN, 1), '0'), '.').' × '.rtrim(rtrim(number_format($h / self::IN, 1), '0'), '.').' in',
            default => rtrim(rtrim(number_format($w, 1), '0'), '.').' × '.rtrim(rtrim(number_format($h, 1), '0'), '.').' mm',
        };
    }
}
