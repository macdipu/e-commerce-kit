<?php

namespace Database\Seeders\Demo;

use GdImage;

/**
 * A small drawing board on GD for the demo illustrations: outlined shapes written as SVG-style paths
 * (absolute M L Q C Z only) in a 1000 × 1000 square, which can be moved, scaled, turned and mirrored.
 */
class DemoCanvas
{
    public const INK = '#3b2a20';

    private GdImage $img;

    /** Current place on the picture: [a, b, c, d, e, f] as in SVG matrix(). @var array<int, float> */
    private array $matrix;

    /** @param array{0: string, 1: string}|null $background top and bottom colour; null = see-through */
    public function __construct(private int $width, private int $height, ?array $background)
    {
        $this->img = imagecreatetruecolor($width, $height);
        $scale = $height / 1000;
        $this->matrix = [$scale, 0, 0, $scale, 0, 0];

        if ($background === null) {
            imagealphablending($this->img, false);
            imagefill($this->img, 0, 0, imagecolorallocatealpha($this->img, 255, 255, 255, 127));
            imagesavealpha($this->img, true);
            imagealphablending($this->img, true);

            return;
        }
        for ($y = 0; $y < $height; $y++) {
            imageline($this->img, 0, $y, $width, $y, $this->colour(self::mix($background[0], $background[1], $y / $height)));
        }
    }

    public function save(string $path): string
    {
        imagepng($this->img, $path, 1); // temporary file: fast matters more than small

        return $path;
    }

    /** Draw something moved to ($x, $y), scaled, turned (degrees, around 500,500) and optionally mirrored. */
    public function at(float $x, float $y, float $scale, callable $draw, float $turn = 0, bool $mirror = false): void
    {
        $before = $this->matrix;
        [$cos, $sin] = [cos(deg2rad($turn)) * $scale, sin(deg2rad($turn)) * $scale];
        $flip = $mirror ? -1 : 1;
        $this->matrix = $this->times($before, [
            $cos * $flip, $sin * $flip, -$sin, $cos,
            $x + 500 * $scale - ($cos * $flip * 500 - $sin * 500),
            $y + 500 * $scale - ($sin * $flip * 500 + $cos * 500),
        ]);
        $draw($this);
        $this->matrix = $before;
    }

    /** The same drawing on the left and, mirrored, on the right (sleeves, eyes, wheels…). */
    public function both(callable $draw): void
    {
        $draw($this);
        $this->at(0, 0, 1, $draw, 0, true);
    }

    public function path(string $d, ?string $fill = null, ?string $stroke = self::INK, float $line = 16): void
    {
        foreach ($this->flatten($d) as [$points, $closed]) {
            $this->polygon($points, $closed, $fill, $stroke, $line);
        }
    }

    public function ellipse(float $cx, float $cy, float $rx, float $ry, ?string $fill = null, ?string $stroke = self::INK, float $line = 16): void
    {
        $points = [];
        for ($i = 0; $i < 72; $i++) {
            $points[] = [$cx + $rx * cos($i * M_PI / 36), $cy + $ry * sin($i * M_PI / 36)];
        }
        $this->polygon($points, true, $fill, $stroke, $line);
    }

    public function circle(float $cx, float $cy, float $r, ?string $fill = null, ?string $stroke = self::INK, float $line = 16): void
    {
        $this->ellipse($cx, $cy, $r, $r, $fill, $stroke, $line);
    }

    public function rect(float $x, float $y, float $w, float $h, float $r = 0, ?string $fill = null, ?string $stroke = self::INK, float $line = 16): void
    {
        [$x2, $y2] = [$x + $w, $y + $h];
        $this->path($r > 0
            ? 'M'.($x + $r)." $y L".($x2 - $r)." $y Q$x2 $y $x2 ".($y + $r)." L$x2 ".($y2 - $r)." Q$x2 $y2 ".($x2 - $r)." $y2 L".($x + $r)." $y2 Q$x $y2 $x ".($y2 - $r)." L$x ".($y + $r)." Q$x $y ".($x + $r)." $y Z"
            : "M$x $y L$x2 $y L$x2 $y2 L$x $y2 Z", $fill, $stroke, $line);
    }

    public function star(float $cx, float $cy, float $r, string $fill, ?string $stroke = null, float $line = 10): void
    {
        $points = [];
        for ($i = 0; $i < 10; $i++) {
            $d = $i % 2 ? $r * 0.48 : $r;
            $points[] = [$cx + $d * sin($i * M_PI / 5), $cy - $d * cos($i * M_PI / 5)];
        }
        $this->polygon($points, true, $fill, $stroke, $line);
    }

    public function heart(float $cx, float $cy, float $r, string $fill, ?string $stroke = null, float $line = 10): void
    {
        $this->at($cx - $r, $cy - $r, $r / 500, fn () => $this->path(
            'M500 900 C100 620 40 400 90 260 C150 100 400 80 500 300 C600 80 850 100 910 260 C960 400 900 620 500 900 Z', $fill, $stroke, $line * 500 / $r));
    }

    public function flower(float $cx, float $cy, float $r, string $petal, string $middle): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->circle($cx + $r * 0.55 * sin($i * M_PI * 0.4), $cy - $r * 0.55 * cos($i * M_PI * 0.4), $r * 0.42, $petal, null);
        }
        $this->circle($cx, $cy, $r * 0.32, $middle, null);
    }

    /** @param list<array{0: float, 1: float}> $points */
    public function polygon(array $points, bool $closed, ?string $fill, ?string $stroke, float $line = 16): void
    {
        [$a, $b, $c, $d, $e, $f] = $this->matrix;
        $xy = array_map(fn ($p) => [$a * $p[0] + $c * $p[1] + $e, $b * $p[0] + $d * $p[1] + $f], $points);

        if ($fill !== null && count($xy) > 2) {
            imagefilledpolygon($this->img, array_map(fn ($v) => (int) round($v), array_merge(...$xy)), $this->colour($fill));
        }
        if ($stroke === null) {
            return;
        }
        $colour = $this->colour($stroke);
        $half = $line * sqrt(abs($a * $d - $b * $c)) / 2;
        $last = count($xy) - 1;
        foreach ($xy as $i => [$x, $y]) {
            imagefilledellipse($this->img, (int) round($x), (int) round($y), (int) round($half * 2), (int) round($half * 2), $colour); // round joins
            [$nx, $ny] = $i < $last ? $xy[$i + 1] : ($closed ? $xy[0] : [$x, $y]);
            $length = hypot($nx - $x, $ny - $y);
            if ($length < 0.5) {
                continue;
            }
            [$ox, $oy] = [($y - $ny) / $length * $half, ($nx - $x) / $length * $half];
            imagefilledpolygon($this->img, array_map(fn ($v) => (int) round($v),
                [$x + $ox, $y + $oy, $nx + $ox, $ny + $oy, $nx - $ox, $ny - $oy, $x - $ox, $y - $oy]), $colour);
        }
    }

    /** Between two colours: 0 = the first, 1 = the second. */
    public static function mix(string $from, string $to, float $part): string
    {
        [$a, $b] = [self::rgb($from), self::rgb($to)];

        return sprintf('#%02x%02x%02x', ...array_map(fn ($i) => (int) round($a[$i] + ($b[$i] - $a[$i]) * $part), [0, 1, 2]));
    }

    /** "#rrggbb", or "#rrggbbaa" for a see-through colour. */
    private function colour(string $hex): int
    {
        $alpha = strlen($hex) === 9 ? 127 - intdiv((int) hexdec(substr($hex, 7, 2)), 2) : 0;

        return imagecolorallocatealpha($this->img, ...[...self::rgb($hex), $alpha]);
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }

    /**
     * @param  array<int, float>  $m
     * @param  array<int, float>  $n
     * @return array<int, float>
     */
    private function times(array $m, array $n): array
    {
        return [
            $m[0] * $n[0] + $m[2] * $n[1], $m[1] * $n[0] + $m[3] * $n[1],
            $m[0] * $n[2] + $m[2] * $n[3], $m[1] * $n[2] + $m[3] * $n[3],
            $m[0] * $n[4] + $m[2] * $n[5] + $m[4], $m[1] * $n[4] + $m[3] * $n[5] + $m[5],
        ];
    }

    /**
     * Curves become short straight lines.
     *
     * @return list<array{0: list<array{0: float, 1: float}>, 1: bool}>
     */
    private function flatten(string $d): array
    {
        preg_match_all('/([MLQCZ])([^MLQCZ]*)/', $d, $commands, PREG_SET_ORDER);
        $parts = [];
        $points = [];
        foreach ($commands as [, $command, $numbers]) {
            preg_match_all('/-?\d+(?:\.\d+)?/', $numbers, $found);
            $n = array_map('floatval', $found[0]);
            if ($command === 'Z') {
                $parts[] = [$points, true];
                $points = [];

                continue;
            }
            if ($command === 'M') {
                if ($points !== []) {
                    $parts[] = [$points, false];
                }
                $points = [[$n[0], $n[1]]];

                continue;
            }
            $size = ['L' => 2, 'Q' => 4, 'C' => 6][$command];
            foreach (array_chunk($n, $size) as $p) {
                [$x, $y] = $points[count($points) - 1];
                if ($command === 'L') {
                    $points[] = [$p[0], $p[1]];

                    continue;
                }
                if ($command === 'Q') { // the same curve as a cubic
                    $p = [$x + ($p[0] - $x) * 2 / 3, $y + ($p[1] - $y) * 2 / 3, $p[2] + ($p[0] - $p[2]) * 2 / 3, $p[3] + ($p[1] - $p[3]) * 2 / 3, $p[2], $p[3]];
                }
                for ($i = 1; $i <= 14; $i++) {
                    [$t, $u] = [$i / 14, 1 - $i / 14];
                    $points[] = [
                        $u ** 3 * $x + 3 * $u * $u * $t * $p[0] + 3 * $u * $t * $t * $p[2] + $t ** 3 * $p[4],
                        $u ** 3 * $y + 3 * $u * $u * $t * $p[1] + 3 * $u * $t * $t * $p[3] + $t ** 3 * $p[5],
                    ];
                }
            }
        }
        if ($points !== []) {
            $parts[] = [$points, false];
        }

        return $parts;
    }
}
