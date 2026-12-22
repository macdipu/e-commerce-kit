<?php

namespace Database\Seeders\Demo;

/**
 * Draws simple, original product illustrations with GD for the demo store,
 * so the repository ships no copyrighted photos. Images are rendered large and
 * scaled down by ImageProcessor, which smooths the edges.
 */
class DemoImageFactory
{
    private const SIZE = 1600;

    /** @param array{0: string, 1: string} $background two hex colours */
    public static function make(string $shape, array $background, string $body, string $accent, string $path): string
    {
        $s = self::SIZE;
        $img = imagecreatetruecolor($s, $s);

        // Vertical gradient background
        [$r1, $g1, $b1] = self::rgb($background[0]);
        [$r2, $g2, $b2] = self::rgb($background[1]);
        for ($y = 0; $y < $s; $y++) {
            $t = $y / $s;
            $c = imagecolorallocate($img, (int) ($r1 + ($r2 - $r1) * $t), (int) ($g1 + ($g2 - $g1) * $t), (int) ($b1 + ($b2 - $b1) * $t));
            imageline($img, 0, $y, $s, $y, $c);
        }

        $bodyC = self::color($img, $body);
        $accentC = self::color($img, $accent);
        $white = imagecolorallocatealpha($img, 255, 255, 255, 30);
        $shadow = imagecolorallocatealpha($img, 0, 0, 0, 100);

        // Soft floor shadow
        imagefilledellipse($img, (int) ($s / 2), (int) ($s * 0.86), (int) ($s * 0.55), (int) ($s * 0.07), $shadow);

        match ($shape) {
            'bottle' => self::bottle($img, $bodyC, $accentC, $white),
            'jar' => self::jar($img, $bodyC, $accentC, $white),
            'sack' => self::sack($img, $bodyC, $accentC, $white),
            'pouch' => self::pouch($img, $bodyC, $accentC, $white),
            'block' => self::block($img, $bodyC, $accentC, $white),
            'combo' => self::combo($img, $bodyC, $accentC, $white),
            default => null,
        };

        imagepng($img, $path);
        imagedestroy($img);

        return $path;
    }

    /**
     * A drawing from DemoDrawings (toys and clothing shops). Drawn at twice the largest size shown.
     *
     * @param  array{0: string, 1: string}|null  $background  two hex colours; null = see-through (category pictures)
     */
    public static function illustration(string $shape, ?array $background, string $main, string $accent, string $path): string
    {
        $size = $background ? 2400 : 960;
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

    private static function bottle(\GdImage $img, int $body, int $accent, int $white): void
    {
        $s = self::SIZE;
        $cx = (int) ($s / 2);
        self::roundRect($img, $cx - 230, 560, $cx + 230, 1370, 110, $body);       // body
        self::roundRect($img, $cx - 95, 330, $cx + 95, 600, 40, $body);           // neck
        self::roundRect($img, $cx - 115, 250, $cx + 115, 360, 30, $accent);       // cap
        self::roundRect($img, $cx - 200, 820, $cx + 200, 1160, 30, $white);       // label
        imagefilledrectangle($img, $cx - 200, 940, $cx + 200, 1000, $accent);
        imagefilledrectangle($img, $cx - 170, 620, $cx - 120, 1300, imagecolorallocatealpha($img, 255, 255, 255, 95)); // shine
    }

    private static function jar(\GdImage $img, int $body, int $accent, int $white): void
    {
        $s = self::SIZE;
        $cx = (int) ($s / 2);
        self::roundRect($img, $cx - 330, 600, $cx + 330, 1370, 120, $body);
        self::roundRect($img, $cx - 300, 450, $cx + 300, 620, 40, $accent);       // lid
        self::roundRect($img, $cx - 270, 800, $cx + 270, 1150, 30, $white);       // label
        imagefilledellipse($img, $cx, 975, 220, 220, $accent);
        imagefilledrectangle($img, $cx - 280, 660, $cx - 220, 1300, imagecolorallocatealpha($img, 255, 255, 255, 95));
    }

    private static function sack(\GdImage $img, int $body, int $accent, int $white): void
    {
        $s = self::SIZE;
        $cx = (int) ($s / 2);
        imagefilledpolygon($img, [$cx - 260, 520, $cx + 260, 520, $cx + 360, 1370, $cx - 360, 1370], $body);
        imagefilledellipse($img, $cx, 1370, 720, 90, $body);
        imagefilledpolygon($img, [$cx - 150, 520, $cx + 150, 520, $cx + 90, 380, $cx - 90, 380], $body);
        imagefilledrectangle($img, $cx - 170, 500, $cx + 170, 545, $accent);      // tie
        self::roundRect($img, $cx - 230, 820, $cx + 230, 1180, 30, $white);
        imagefilledrectangle($img, $cx - 230, 960, $cx + 230, 1030, $accent);
    }

    private static function pouch(\GdImage $img, int $body, int $accent, int $white): void
    {
        $s = self::SIZE;
        $cx = (int) ($s / 2);
        self::roundRect($img, $cx - 330, 380, $cx + 330, 1370, 70, $body);
        imagefilledrectangle($img, $cx - 330, 470, $cx + 330, 495, $accent);      // zip
        self::roundRect($img, $cx - 250, 760, $cx + 250, 1170, 40, $white);       // window
        imagefilledellipse($img, $cx - 80, 960, 150, 150, $accent);
        imagefilledellipse($img, $cx + 90, 920, 120, 120, $accent);
        imagefilledellipse($img, $cx + 40, 1060, 130, 130, $accent);
    }

    private static function block(\GdImage $img, int $body, int $accent, int $white): void
    {
        $s = self::SIZE;
        $cx = (int) ($s / 2);
        self::roundRect($img, $cx - 380, 1010, $cx + 380, 1370, 60, $body);
        self::roundRect($img, $cx - 300, 690, $cx + 300, 1030, 60, $accent);
        self::roundRect($img, $cx - 210, 420, $cx + 210, 710, 60, $body);
        imagefilledrectangle($img, $cx - 300, 1170, $cx + 300, 1210, $white);
    }

    private static function combo(\GdImage $img, int $body, int $accent, int $white): void
    {
        $s = self::SIZE;
        // Small bottle, jar and pouch side by side.
        self::roundRect($img, 230, 760, 560, 1370, 90, $body);
        self::roundRect($img, 330, 560, 460, 790, 30, $body);
        self::roundRect($img, 315, 500, 475, 580, 24, $accent);
        self::roundRect($img, 620, 820, 1040, 1370, 90, $accent);
        self::roundRect($img, 645, 720, 1015, 840, 30, $body);
        self::roundRect($img, 1090, 700, 1390, 1370, 60, $body);
        imagefilledrectangle($img, 1090, 770, 1390, 790, $accent);
        self::roundRect($img, 650, 980, 1010, 1180, 24, $white);
    }

    private static function roundRect(\GdImage $img, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$x, $y]) {
            imagefilledellipse($img, $x, $y, $r * 2, $r * 2, $color);
        }
    }

    private static function color(\GdImage $img, string $hex): int
    {
        [$r, $g, $b] = self::rgb($hex);

        return imagecolorallocate($img, $r, $g, $b);
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
