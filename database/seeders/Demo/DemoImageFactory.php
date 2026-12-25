<?php

namespace Database\Seeders\Demo;

/**
 * Draws simple, original product illustrations with GD for the demo store,
 * so the repository ships no copyrighted photos. Images are rendered large and
 * scaled down by ImageProcessor, which smooths the edges.
 */
class DemoImageFactory
{
    /**
     * A drawing from DemoDrawings, larger than any size shown: scaling down smooths the edges.
     *
     * @param  array{0: string, 1: string}|null  $background  two hex colours; null = see-through (category pictures)
     */
    public static function illustration(string $shape, ?array $background, string $main, string $accent, string $path): string
    {
        $size = $background ? 1800 : 960;
        $canvas = new DemoCanvas($size, $size, $background);
        if ($background) {
            $canvas->circle(500, 500, 430, '#ffffff66', null);
        }
        $canvas->at(50, 50, 0.9, fn (DemoCanvas $c) => DemoDrawings::draw($c, $shape, $main, $accent));

        return $canvas->save($path);
    }

    /**
     * A home page banner: several drawings on a coloured background, with room for text on the left.
     *
     * @param  array{0: string, 1: string}  $background
     * @param  list<array{0: string, 1: string, 2: string, 3: float, 4: float, 5: float, 6?: float}>  $items  shape, main, second colour, x, y, scale, turn (the banner is 1000 high)
     */
    public static function banner(int $width, int $height, array $background, array $items, string $path): string
    {
        $canvas = new DemoCanvas($width, $height, $background);
        $right = 1000 * $width / $height;
        $canvas->circle($right * 0.72, 560, 620, '#ffffff2e', null);
        $canvas->circle($right * 0.72, 560, 450, '#ffffff2e', null);
        foreach ($items as $item) {
            [$shape, $main, $accent, $x, $y, $scale] = $item;
            $canvas->at($x, $y, $scale, fn (DemoCanvas $c) => DemoDrawings::draw($c, $shape, $main, $accent), $item[6] ?? 0);
        }

        return $canvas->save($path);
    }
}
