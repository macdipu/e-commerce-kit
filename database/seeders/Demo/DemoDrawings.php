<?php

namespace Database\Seeders\Demo;

/**
 * Original drawings for the Toys and Clothing demo shops, made for HelloSquare from simple shapes.
 * Each method draws one thing in a 1000 × 1000 square in the given main and second colour.
 */
class DemoDrawings
{
    private const WHITE = '#ffffff';

    private const RED = '#ef4444';

    private const BLUE = '#3b82f6';

    private const YELLOW = '#facc15';

    private const GREEN = '#22c55e';

    private const WOOD = '#e9b872';

    public static function draw(DemoCanvas $c, string $shape, string $main, string $accent): void
    {
        self::{$shape}($c, $main, $accent);
    }

    private static function dark(string $colour, float $part = 0.16): string
    {
        return DemoCanvas::mix($colour, '#1c1410', $part);
    }

    private static function light(string $colour, float $part = 0.35): string
    {
        return DemoCanvas::mix($colour, self::WHITE, $part);
    }

    private static function floor(DemoCanvas $c, float $y = 870, float $half = 340): void
    {
        $c->ellipse(500, $y, $half, 34, '#00000020', null);
    }

    // ---- Toys ------------------------------------------------------------

    private static function car(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 800, 430);
        $c->path('M80 640 Q80 525 190 508 L290 490 L385 350 Q405 320 445 320 L640 320 Q680 320 705 350 L805 490 L865 505 Q930 520 930 600 L930 690 Q930 720 900 720 L110 720 Q80 720 80 690 Z', $main);
        $c->path('M80 640 L930 640 L930 690 Q930 720 900 720 L110 720 Q80 720 80 690 Z', self::dark($main));
        $c->path('M345 490 L425 380 Q433 368 448 368 L530 368 L530 490 Z', '#cfeafc');
        $c->path('M570 368 L636 368 Q652 368 662 382 L742 490 L570 490 Z', '#cfeafc');
        $c->path('M395 470 L455 390 M620 470 L668 410', null, self::WHITE, 14);
        $c->path('M550 500 L550 635', null, DemoCanvas::INK, 10);
        $c->rect(580, 530, 60, 18, 9, DemoCanvas::INK, null);
        $c->circle(440, 565, 52, self::WHITE, DemoCanvas::INK, 12);
        $c->star(440, 567, 36, $accent);
        $c->ellipse(885, 575, 24, 32, '#fde68a', DemoCanvas::INK, 12);
        $c->rect(84, 545, 38, 56, 12, self::RED, DemoCanvas::INK, 12);
        foreach ([270, 745] as $x) {
            $c->circle($x, 715, 104, '#374151');
            $c->circle($x, 715, 52, '#e5e7eb', DemoCanvas::INK, 12);
            $c->circle($x, 715, 18, $accent, null);
        }
    }

    private static function train(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 850, 420);
        foreach ([[300, 190, 48], [385, 125, 62], [500, 105, 46]] as [$x, $y, $r]) {
            $c->circle($x, $y, $r, '#ffffff', '#cbd5e1', 10);
        }
        $c->path('M280 470 L295 340 L255 265 L425 265 L385 340 L400 470 Z', $accent);
        $c->path('M445 450 Q445 360 510 360 Q575 360 575 450 Z', self::YELLOW);
        $c->rect(200, 430, 430, 290, 46, $main);
        $c->path('M330 440 L330 710 M480 440 L480 710', null, self::light($main, 0.55), 18);
        $c->rect(600, 300, 270, 420, 16, $main);
        $c->rect(650, 370, 170, 150, 16, '#cfeafc');
        $c->rect(565, 240, 340, 70, 26, $accent);
        $c->circle(203, 520, 42, '#fde68a');
        $c->rect(160, 690, 750, 66, 22, self::dark($main, 0.4));
        $c->path('M160 720 L95 800 L230 800 Z', $accent);
        foreach ([[320, 785, 78], [510, 785, 78], [745, 765, 100]] as [$x, $y, $r]) {
            $c->circle($x, $y, $r, self::YELLOW);
            $c->circle($x, $y, $r * 0.4, self::RED, DemoCanvas::INK, 12);
        }
        $c->path('M745 640 L745 575 L800 562 L800 627', null, self::WHITE, 14); // musical note
        $c->ellipse(730, 642, 18, 14, self::WHITE, null);
        $c->ellipse(785, 629, 18, 14, self::WHITE, null);
    }

    private static function ball(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 865, 260);
        [$px, $py, $cx, $cy, $r] = [410, 330, 500, 510, 330];
        $colours = [$main, self::WHITE, self::YELLOW, self::WHITE, $accent, self::WHITE];
        $curve = function (float $angle) use ($px, $py, $cx, $cy, $r): array {
            [$ex, $ey] = [$cx + $r * cos($angle), $cy + $r * sin($angle)];
            [$mx, $my] = [($px + $ex) / 2 - ($ey - $py) * 0.22, ($py + $ey) / 2 + ($ex - $px) * 0.22];
            $points = [];
            for ($i = 0; $i <= 16; $i++) {
                [$t, $u] = [$i / 16, 1 - $i / 16];
                $points[] = [$u * $u * $px + 2 * $u * $t * $mx + $t * $t * $ex, $u * $u * $py + 2 * $u * $t * $my + $t * $t * $ey];
            }

            return $points;
        };
        foreach ($colours as $i => $colour) {
            [$from, $to] = [$i * M_PI / 3 + 0.2, ($i + 1) * M_PI / 3 + 0.2];
            $arc = [];
            for ($k = 1; $k < 16; $k++) {
                $a = $from + ($to - $from) * $k / 16;
                $arc[] = [$cx + $r * cos($a), $cy + $r * sin($a)];
            }
            $c->polygon([...$curve($from), ...$arc, ...array_reverse($curve($to))], true, $colour, DemoCanvas::INK, 12);
        }
        $c->circle($cx, $cy, $r, null, DemoCanvas::INK, 18);
        $c->circle($px, $py, 40, self::WHITE, DemoCanvas::INK, 12);
    }

    /** One wooden toy block with a coloured face. */
    private static function cube(DemoCanvas $c, float $x, float $y, string $colour, string $sign): void
    {
        [$s, $d] = [230, 56];
        $c->path("M$x $y L".($x + $d).' '.($y - $d).' L'.($x + $s + $d).' '.($y - $d).' L'.($x + $s)." $y Z", self::light($colour, 0.45), DemoCanvas::INK, 14);
        $c->path('M'.($x + $s)." $y L".($x + $s + $d).' '.($y - $d).' L'.($x + $s + $d).' '.($y + $s - $d).' L'.($x + $s).' '.($y + $s).' Z', self::dark($colour, 0.25), DemoCanvas::INK, 14);
        $c->rect($x, $y, $s, $s, 8, $colour, DemoCanvas::INK, 14);
        $c->rect($x + 28, $y + 28, $s - 56, $s - 56, 14, '#fff7e6', null);
        [$mx, $my] = [$x + $s / 2, $y + $s / 2];
        match ($sign) {
            'star' => $c->star($mx, $my + 4, 66, $colour),
            'heart' => $c->heart($mx, $my, 62, $colour),
            'circle' => $c->circle($mx, $my, 52, $colour, null),
            default => $c->path('M'.$mx.' '.($my - 56).' L'.($mx + 62).' '.($my + 48).' L'.($mx - 62).' '.($my + 48).' Z', $colour, null),
        };
    }

    private static function blocks(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 862, 420);
        self::cube($c, 130, 625, $main, 'star');
        self::cube($c, 390, 625, self::YELLOW, 'circle');
        self::cube($c, 650, 625, self::GREEN, 'triangle');
        self::cube($c, 250, 392, self::BLUE, 'heart');
        self::cube($c, 510, 392, $accent, 'star');
        $c->path('M390 336 L510 130 L640 336 Z', $main);
        $c->path('M510 130 L575 105 L700 290 L640 336 Z', self::dark($main, 0.25));
    }

    private static function teddy(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 885, 300);
        $soft = self::light($main, 0.55);
        $c->both(function (DemoCanvas $c) use ($main, $soft) {
            $c->circle(330, 190, 82, $main);
            $c->circle(332, 194, 42, $soft, null);
            $c->path('M330 520 Q200 520 175 640 Q170 720 245 712 Q320 690 370 620 Z', $main); // arm
        });
        $c->ellipse(500, 665, 205, 205, $main);
        $c->ellipse(500, 680, 125, 135, $soft, null);
        $c->both(function (DemoCanvas $c) use ($main, $soft) {
            $c->ellipse(320, 815, 100, 88, $main);
            $c->ellipse(312, 822, 54, 48, $soft, null);
        });
        $c->ellipse(500, 325, 235, 205, $main);
        $c->ellipse(500, 395, 105, 80, $soft, DemoCanvas::INK, 10);
        $c->ellipse(500, 358, 36, 26, DemoCanvas::INK, null);
        $c->path('M500 380 L500 408 M455 410 Q475 442 500 410 Q525 442 545 410', null, DemoCanvas::INK, 11);
        $c->both(function (DemoCanvas $c) {
            $c->circle(410, 290, 25, DemoCanvas::INK, null);
            $c->circle(402, 281, 8, self::WHITE, null);
            $c->ellipse(345, 375, 34, 22, '#fb718566', null);
        });
        $c->both(fn (DemoCanvas $c) => $c->path('M500 540 L390 490 Q370 540 390 592 Z', $accent, DemoCanvas::INK, 13));
        $c->circle(500, 541, 30, self::dark($accent), DemoCanvas::INK, 13);
    }

    /** One jigsaw piece; each side is 0 (flat), 1 (knob) or -1 (hole). @param array{0: int, 1: int, 2: int, 3: int} $sides top, right, bottom, left */
    private static function piece(DemoCanvas $c, float $x, float $y, array $sides, string $colour): void
    {
        $s = 270;
        $corners = [[$x, $y, 1, 0], [$x + $s, $y, 0, 1], [$x + $s, $y + $s, -1, 0], [$x, $y + $s, 0, -1]];
        $d = "M$x $y";
        foreach ($corners as $i => [$px, $py, $ux, $uy]) {
            $p = fn (float $along, float $out) => ($px + $s * ($along * $ux + $out * $uy)).' '.($py + $s * ($along * $uy - $out * $ux));
            $k = 0.32 * $sides[$i];
            $d .= $k == 0 ? ' L'.$p(1, 0) : ' L'.$p(0.4, 0).' C'.$p(0.24, $k).' '.$p(0.76, $k).' '.$p(0.6, 0).' L'.$p(1, 0);
        }
        $c->path($d.' Z', $colour, DemoCanvas::INK, 14);
    }

    private static function puzzle(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 885, 340);
        self::piece($c, 190, 300, [0, 1, 1, 0], $main);
        self::piece($c, 190, 570, [-1, -1, 0, 0], self::YELLOW);
        self::piece($c, 460, 570, [1, 0, 0, 1], self::GREEN);
        $c->circle(310, 420, 24, DemoCanvas::INK, null); // a smile, and waves below it
        $c->path('M270 700 Q330 650 390 700 M560 740 Q620 690 680 740 M270 770 Q330 720 390 770', null, self::WHITE, 16);
        $c->path('M240 485 Q300 535 380 490', null, DemoCanvas::INK, 12);
        $c->at(95, -75, 1, fn (DemoCanvas $c) => self::piece($c, 460, 300, [0, 0, -1, -1], $accent), 14);
        $c->star(735, 330, 60, '#ffffffcc');
    }

    private static function rings(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 880, 330);
        $c->path('M465 190 L535 190 L560 820 L440 820 Z', self::WOOD);
        $c->rect(210, 800, 580, 66, 32, self::WOOD);
        foreach ([[270, 690, $main], [225, 580, '#fb923c'], [185, 470, self::YELLOW], [150, 360, self::GREEN], [115, 250, $accent]] as [$half, $y, $colour]) {
            $c->rect(500 - $half, $y, $half * 2, 112, 56, $colour);
            $c->path('M'.(500 - $half + 60).' '.($y + 34).' L'.(500 - $half * 0.35).' '.($y + 34), null, self::light($colour, 0.55), 16);
        }
        $c->circle(500, 185, 78, self::RED);
        $c->circle(475, 160, 16, self::light(self::RED, 0.6), null);
    }

    private static function rattle(DemoCanvas $c, string $main, string $accent): void
    {
        $c->at(0, 0, 1, function (DemoCanvas $c) use ($main, $accent) {
            $c->circle(500, 800, 100, null, DemoCanvas::INK, 76);
            $c->circle(500, 800, 100, null, $accent, 46);
            $c->rect(462, 480, 76, 230, 24, self::YELLOW);
            $c->circle(500, 325, 215, $main);
            $c->path('M290 285 Q500 385 710 285 L714 350 Q500 455 286 350 Z', self::WHITE, DemoCanvas::INK, 12);
            foreach ([350, 450, 550, 650] as $i => $x) {
                $c->circle($x, $i % 3 ? 377 : 352, 19, $i % 2 ? $accent : self::RED, null);
            }
            $c->path('M370 215 Q405 165 465 150', null, self::light($main, 0.7), 22);
        }, 32);
        $c->path('M150 270 Q110 330 125 400 M215 190 Q180 215 170 235 M800 640 Q850 600 860 540', null, self::dark($main, 0.1), 16);
    }

    private static function ludo(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 880, 380);
        $c->rect(130, 130, 700, 700, 40, $main);
        $c->rect(170, 170, 620, 620, 8, self::WHITE, DemoCanvas::INK, 12);
        $cell = 620 / 15;
        $homes = [[0, 0, self::RED], [9, 0, self::GREEN], [0, 9, self::BLUE], [9, 9, self::YELLOW]];
        foreach ($homes as [$col, $row, $colour]) {
            [$x, $y] = [170 + $col * $cell, 170 + $row * $cell];
            $c->rect($x, $y, $cell * 6, $cell * 6, 0, $colour, DemoCanvas::INK, 10);
            $c->rect($x + $cell, $y + $cell, $cell * 4, $cell * 4, 18, self::WHITE, null);
            foreach ([[2, 2], [4, 2], [2, 4], [4, 4]] as [$i, $j]) {
                $c->circle($x + $cell * $i, $y + $cell * $j, 26, $colour, DemoCanvas::INK, 7);
            }
        }
        $lanes = [[7, 1, 0, 1, self::GREEN], [1, 7, 1, 0, self::RED], [9, 7, 1, 0, self::YELLOW], [7, 9, 0, 1, self::BLUE]];
        foreach ($lanes as [$col, $row, $dx, $dy, $colour]) {
            for ($i = 0; $i < 5; $i++) {
                $c->rect(170 + ($col + $dx * $i) * $cell, 170 + ($row + $dy * $i) * $cell, $cell, $cell, 0, $colour, null);
            }
        }
        for ($i = 0; $i <= 15; $i++) {
            $at = 170 + $i * $cell;
            $lines = $i >= 6 && $i <= 9 ? [[170, 6 * $cell + 170], [9 * $cell + 170, 790]] : [[6 * $cell + 170, 9 * $cell + 170]];
            foreach ($lines as [$from, $to]) {
                $c->path("M$at $from L$at $to M$from $at L$to $at", null, DemoCanvas::INK, 5);
            }
        }
        [$a, $b, $m] = [170 + 6 * $cell, 170 + 9 * $cell, 480];
        foreach ([["M$a $a L$b $a L$m $m Z", self::GREEN], ["M$b $a L$b $b L$m $m Z", self::YELLOW], ["M$b $b L$a $b L$m $m Z", self::BLUE], ["M$a $b L$a $a L$m $m Z", self::RED]] as [$d, $colour]) {
            $c->path($d, $colour, DemoCanvas::INK, 7);
        }
        $c->at(0, 0, 1, function (DemoCanvas $c) {
            $c->rect(700, 690, 190, 190, 40, self::WHITE); // the dice
            foreach ([[748, 738], [842, 738], [795, 785], [748, 832], [842, 832]] as [$x, $y]) {
                $c->circle($x, $y, 17, DemoCanvas::INK, null);
            }
        }, 0);
        foreach ([[200, 760, self::RED], [330, 800, $accent]] as [$x, $y, $colour]) { // two pawns
            $c->path('M'.($x - 58).' '.($y + 90).' Q'.($x - 10).' '.($y + 30).' '.($x - 22).' '.($y - 40).' L'.($x + 22).' '.($y - 40).' Q'.($x + 10).' '.($y + 30).' '.($x + 58).' '.($y + 90).' Z', $colour, DemoCanvas::INK, 13);
            $c->circle($x, $y - 70, 44, $colour, DemoCanvas::INK, 13);
        }
    }

    private static function crayon(DemoCanvas $c, float $x, float $y, string $colour): void
    {
        $c->path('M'.($x + 18).' '.($y + 90).' L'.($x + 36)." $y L".($x + 54)." $y L".($x + 72).' '.($y + 90).' Z', $colour, DemoCanvas::INK, 13);
        $c->rect($x, $y + 88, 90, 330, 12, $colour, DemoCanvas::INK, 13);
        $c->rect($x, $y + 140, 90, 190, 0, self::light($colour, 0.6), DemoCanvas::INK, 9);
        $c->path('M'.($x + 22).' '.($y + 235).' Q'.($x + 45).' '.($y + 205).' '.($x + 68).' '.($y + 235), null, $colour, 12);
    }

    private static function crayons(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 885, 380);
        $c->at(-60, -30, 1, function (DemoCanvas $c) use ($main) {
            $c->rect(200, 170, 500, 620, 26, $main);
            $c->rect(245, 195, 440, 570, 12, self::WHITE, DemoCanvas::INK, 12);
            $c->circle(585, 300, 48, self::YELLOW, null); // a child's drawing: sun, house and grass
            $c->path('M585 225 L585 205 M585 375 L585 395 M510 300 L490 300 M640 245 L655 230 M530 245 L515 230', null, self::YELLOW, 12);
            $c->rect(330, 450, 190, 170, 0, '#fdba74', DemoCanvas::INK, 10);
            $c->path('M300 455 L425 340 L550 455 Z', self::RED, DemoCanvas::INK, 10);
            $c->rect(400, 530, 56, 90, 0, self::BLUE, DemoCanvas::INK, 8);
            $c->path('M265 625 L300 595 L335 625 L370 600 L405 625 L440 600 L475 625 L510 600 L545 625 L580 598 L615 625 L660 600', null, self::GREEN, 16);
            foreach ([240, 330, 420, 510, 600, 690] as $y) {
                $c->path("M180 $y L235 $y", null, '#6b7280', 18);
            }
        }, -7);
        foreach ([[560, 470, self::RED, -12], [650, 440, self::YELLOW, -2], [740, 455, $accent, 8]] as [$x, $y, $colour, $turn]) {
            $c->at(0, 0, 1, fn (DemoCanvas $c) => self::crayon($c, $x, $y, $colour), $turn * 0.6);
        }
    }

    private static function kite(DemoCanvas $c, string $main, string $accent): void
    {
        foreach ([[170, 230, 1], [760, 760, 0.8]] as [$x, $y, $s]) {
            $c->ellipse($x, $y, 100 * $s, 42 * $s, '#ffffffcc', null);
            $c->circle($x - 30 * $s, $y - 34 * $s, 48 * $s, '#ffffffcc', null);
            $c->circle($x + 34 * $s, $y - 26 * $s, 38 * $s, '#ffffffcc', null);
        }
        $c->path('M470 700 Q380 760 420 830 Q470 900 360 940', null, DemoCanvas::INK, 10); // tail
        foreach ([[408, 775, self::YELLOW], [430, 868, self::RED]] as [$x, $y, $colour]) {
            $c->path("M$x $y L".($x - 62).' '.($y - 34).' L'.($x - 62).' '.($y + 34)." Z M$x $y L".($x + 62).' '.($y - 34).' L'.($x + 62).' '.($y + 34).' Z', $colour, DemoCanvas::INK, 11);
        }
        $c->path('M560 380 L640 110 L280 260 Z', $main);
        $c->path('M560 380 L640 110 L830 470 Z', $accent);
        $c->path('M560 380 L830 470 L470 700 Z', $main);
        $c->path('M560 380 L470 700 L280 260 Z', self::YELLOW);
        $c->path('M560 380 Q760 640 700 760 Q650 860 800 960', null, DemoCanvas::INK, 7); // string
        $c->circle(560, 380, 16, DemoCanvas::INK, null);
    }

    private static function giftbox(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 885, 360);
        $c->at(110, 90, 0.9, fn (DemoCanvas $c) => self::crayon($c, 170, 190, self::RED), -10);
        $c->at(90, 60, 0.9, fn (DemoCanvas $c) => self::crayon($c, 300, 200, self::GREEN), -3);
        $c->at(150, -130, 1, fn (DemoCanvas $c) => self::cube($c, 280, 400, self::BLUE, 'star'), 6);
        $c->at(270, -20, 0.8, fn (DemoCanvas $c) => self::piece($c, 420, 330, [1, 0, -1, -1], self::YELLOW), 14);
        $c->rect(200, 520, 600, 350, 20, $main);
        $c->rect(160, 480, 680, 100, 20, self::light($main, 0.2));
        $c->rect(455, 480, 90, 390, 0, $accent, DemoCanvas::INK, 13);
        $c->path('M500 495 Q370 370 330 450 Q320 520 500 495 Z M500 495 Q630 370 670 450 Q680 520 500 495 Z', $accent, DemoCanvas::INK, 13);
        $c->circle(500, 492, 34, self::dark($accent), DemoCanvas::INK, 13);
    }

    // ---- Clothing ----------------------------------------------------------

    private static function tshirtBody(DemoCanvas $c, string $main): void
    {
        self::floor($c, 885, 270);
        $c->path('M395 190 Q500 285 605 190 L725 235 Q765 252 790 290 L905 465 L775 555 L712 470 L716 825 Q716 850 690 850 L310 850 Q284 850 284 825 L288 470 L225 555 L95 465 L210 290 Q235 252 275 235 Z', $main);
        $c->path('M395 190 Q500 222 605 190 Q500 285 395 190 Z', self::dark($main, 0.35), DemoCanvas::INK, 12);
        $c->path('M395 190 Q500 285 605 190 L638 203 Q500 340 362 203 Z', self::light($main, 0.2), DemoCanvas::INK, 12);
        $c->both(fn (DemoCanvas $c) => $c->path('M116 434 L246 524 M288 470 L292 380', null, self::dark($main, 0.4), 9));
        $c->path('M300 815 L700 815', null, self::dark($main, 0.4), 9);
    }

    private static function tshirt(DemoCanvas $c, string $main, string $accent): void
    {
        self::tshirtBody($c, $main);
        $c->path('M560 420 L660 420 L660 510 L610 540 L560 510 Z', self::light($main, 0.12), DemoCanvas::INK, 10); // pocket
        $c->path('M562 445 L658 445', null, $accent, 12);
    }

    private static function kidsTshirt(DemoCanvas $c, string $main, string $accent): void
    {
        self::tshirtBody($c, $main);
        $c->path('M286 600 L714 600 L715 680 L286 680 Z', self::WHITE, DemoCanvas::INK, 10);
        $c->star(500, 470, 105, $accent, DemoCanvas::INK, 12);
        foreach ([360, 500, 640] as $x) {
            $c->star($x, 641, 28, $accent);
        }
    }

    /** Long sleeves, shared by the shirt and the panjabi. */
    private static function sleeves(DemoCanvas $c, string $main, string $cuff): void
    {
        $c->both(function (DemoCanvas $c) use ($main, $cuff) {
            $c->path('M300 215 Q215 235 195 320 L105 715 L232 752 L330 430 Z', $main);
            $c->path('M118 662 L105 725 L230 760 L248 700 Z', $cuff, DemoCanvas::INK, 12);
        });
    }

    private static function collar(DemoCanvas $c, string $main, float $y = 0): void
    {
        $c->path('M395 '.(170 + $y).' Q500 '.(140 + $y).' 605 '.(170 + $y).' L500 '.(262 + $y).' Z', self::dark($main, 0.4), DemoCanvas::INK, 12);
        $c->both(fn (DemoCanvas $c) => $c->path('M397 '.(165 + $y).' L500 '.(262 + $y).' L418 '.(352 + $y).' L345 '.(208 + $y).' Z', self::light($main, 0.25), DemoCanvas::INK, 13));
    }

    private static function shirt(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 890, 270);
        self::sleeves($c, $main, self::dark($main, 0.12));
        $c->path('M390 170 L300 208 Q285 215 285 240 L300 470 L286 820 Q390 890 500 850 Q610 890 714 820 L700 470 L715 240 Q715 215 700 208 L610 170 Z', $main);
        $c->path('M468 262 L468 852 M532 262 L532 852', null, self::dark($main, 0.35), 9);
        self::collar($c, $main);
        foreach ([345, 450, 555, 660, 765] as $y) {
            $c->circle(500, $y, 15, $accent, DemoCanvas::INK, 7);
        }
        $c->path('M575 420 L672 420 L672 515 L623 542 L575 515 Z', self::light($main, 0.15), DemoCanvas::INK, 10);
        $c->path('M575 447 L672 447', null, DemoCanvas::INK, 7);
    }

    private static function panjabi(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 945, 270);
        $c->at(0, -60, 1, fn (DemoCanvas $c) => self::sleeves($c, $main, $accent));
        $c->path('M400 105 L300 148 Q285 155 285 180 L300 420 L262 925 L738 925 L700 420 L715 180 Q715 155 700 148 L600 105 Z', $main);
        $c->path('M400 105 Q500 80 600 105 Q570 165 500 175 Q430 165 400 105 Z', self::dark($main, 0.4), DemoCanvas::INK, 12);
        $c->path('M392 95 Q420 185 500 200 Q580 185 608 95 L632 112 Q600 235 500 245 Q400 235 368 112 Z', $accent, DemoCanvas::INK, 12); // band collar
        $c->rect(462, 215, 76, 330, 0, $accent, DemoCanvas::INK, 12);
        foreach ([275, 350, 425, 500] as $y) {
            $c->circle(500, $y, 14, self::WHITE, DemoCanvas::INK, 7);
        }
        $c->both(function (DemoCanvas $c) use ($accent, $main) {
            foreach ([290, 380, 470] as $y) {
                $c->path("M440 $y L418 ".($y + 22).' L440 '.($y + 44).' L462 '.($y + 22).' Z', $accent, null);
            }
            $c->path('M290 700 L276 910', null, self::dark($main, 0.4), 9);
        });
        $c->path('M266 885 L734 885', null, $accent, 14);
    }

    private static function trousers(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 900, 290);
        $c->path('M325 110 L675 110 L700 300 L745 890 L560 890 L506 420 L494 420 L440 890 L255 890 L300 300 Z', $main);
        $c->path('M322 105 L678 105 L686 180 L314 180 Z', self::dark($main, 0.12));
        $c->both(function (DemoCanvas $c) use ($main, $accent) {
            $c->path('M330 185 Q345 265 303 290', null, DemoCanvas::INK, 10);
            $c->path('M350 190 Q362 285 305 315', null, $accent, 7);
            $c->rect(375, 95, 26, 95, 6, self::dark($main, 0.2), DemoCanvas::INK, 8);
            $c->path('M263 845 L444 845', null, $accent, 9);
            $c->path('M395 330 L352 830', null, self::light($main, 0.18), 16);
        });
        $c->path('M500 185 L500 420', null, DemoCanvas::INK, 10);
        $c->path('M530 190 L530 300 Q525 340 503 355', null, $accent, 8);
        $c->circle(500, 143, 20, '#d6b36a', DemoCanvas::INK, 9);
    }

    private static function saree(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 915, 300);
        $form = '#ecd0ae'; // a shop's dress form, no person
        $c->path('M455 95 Q500 75 545 95 L550 190 L450 190 Z', $form);
        $c->path('M400 385 L600 385 L612 470 L388 470 Z', $form);
        $c->path('M372 200 L452 175 Q500 260 548 175 L628 200 Q676 215 690 262 L716 365 L632 392 L618 335 L608 405 L392 405 L382 335 L368 392 L284 365 L310 262 Q324 215 372 200 Z', $accent);
        $c->path('M386 450 L614 450 Q655 620 735 910 L265 910 Q345 620 386 450 Z', $main); // skirt with pleats
        $c->path('M283 845 Q500 875 717 845 L735 910 L265 910 Z', $accent, DemoCanvas::INK, 12);
        $c->path('M470 470 L440 842 M500 470 L490 848 M530 470 L540 848 M560 470 L592 844', null, self::dark($main, 0.35), 9);
        $c->path('M372 196 Q290 225 278 330 L215 745 L345 772 L400 420 Z', self::dark($main, 0.08)); // the end hanging behind
        $c->path('M226 672 L215 745 L345 772 L357 700 Z', $accent, DemoCanvas::INK, 12);
        foreach ([230, 257, 284, 311, 335] as $i => $x) {
            $c->path("M$x ".(752 + $i * 5).' L'.($x - 4).' '.(792 + $i * 5), null, $accent, 11);
        }
        $c->path('M368 198 L446 178 Q500 330 618 446 L640 555 Q480 505 392 415 Q345 320 368 198 Z', $main); // over the shoulder
        $c->path('M446 178 Q500 330 618 446', null, DemoCanvas::INK, 40);
        $c->path('M446 178 Q500 330 618 446', null, $accent, 20);
        foreach ([[420, 330], [490, 430], [420, 640], [330, 800], [640, 760], [350, 560], [625, 610]] as [$x, $y]) {
            $c->circle($x, $y, 13, self::light($accent, 0.2), null);
        }
    }

    private static function kurtiBody(DemoCanvas $c, string $main, string $accent): void
    {
        $c->both(function (DemoCanvas $c) use ($main, $accent) {
            $c->path('M310 165 Q250 185 232 260 L150 560 L262 592 L345 340 Z', $main);
            $c->path('M165 508 L150 565 L260 597 L278 540 Z', $accent, DemoCanvas::INK, 12);
        });
        $c->path('M400 130 L305 165 Q290 175 294 200 L318 400 Q325 470 306 540 L245 880 L755 880 L694 540 Q675 470 682 400 L706 200 Q710 175 695 165 L600 130 Q500 280 400 130 Z', $main);
        $c->path('M400 130 Q500 165 600 130 Q500 280 400 130 Z', self::dark($main, 0.4), DemoCanvas::INK, 12);
        $c->path('M400 130 Q500 280 600 130 L636 143 Q560 265 535 285 L535 440 L500 475 L465 440 L465 285 Q440 265 364 143 Z', $accent, DemoCanvas::INK, 12);
        foreach ([300, 355, 410] as $y) {
            $c->circle(500, $y, 11, self::WHITE, null);
        }
        $c->path('M257 815 L743 815 L755 880 L245 880 Z', $accent, DemoCanvas::INK, 12);
        foreach ([[390, 420], [610, 420], [400, 580], [500, 660], [600, 580], [370, 730], [630, 730], [500, 540]] as $i => [$x, $y]) {
            $c->flower($x, $y, 34, $i % 2 ? self::light($accent, 0.3) : self::WHITE, $i % 2 ? self::WHITE : $accent);
        }
    }

    private static function kurti(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 915, 280);
        self::kurtiBody($c, $main, $accent);
    }

    private static function salwar(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 945, 270);
        $c->both(function (DemoCanvas $c) use ($accent) {
            $c->path('M330 740 L495 740 L470 890 L345 890 Z', self::light($accent, 0.25)); // trousers
            $c->rect(338, 875, 140, 50, 12, $accent, DemoCanvas::INK, 12);
        });
        $c->at(60, 0, 0.88, fn (DemoCanvas $c) => self::kurtiBody($c, $main, $accent));
        $c->both(function (DemoCanvas $c) use ($accent) { // scarf
            $c->path('M412 105 Q330 130 322 230 L300 700 L392 712 L420 250 Q430 190 470 165 Z', self::light($accent, 0.45), DemoCanvas::INK, 13);
            $c->path('M303 640 L300 700 L392 712 L396 650 Z', $accent, DemoCanvas::INK, 11);
            foreach ([312, 336, 360, 382] as $x) {
                $c->path("M$x 712 L$x 745", null, $accent, 10);
            }
        });
        $c->path('M412 105 Q500 245 588 105 L540 170 Q500 215 460 170 Z', self::light($accent, 0.45), DemoCanvas::INK, 13);
    }

    private static function top(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 860, 290);
        $c->both(function (DemoCanvas $c) use ($main) {
            $c->path('M330 225 Q190 235 150 400 Q135 470 180 480 Q200 510 235 480 Q265 510 290 475 Q330 480 345 430 Z', $main); // frilled sleeve
            $c->path('M195 465 Q215 370 270 310 M250 470 Q265 400 300 350', null, self::dark($main, 0.35), 9);
        });
        $c->path('M390 200 L320 225 Q320 420 330 480 L225 790 Q255 830 295 800 Q335 835 375 805 Q415 838 458 808 Q500 838 542 808 Q585 838 625 805 Q665 835 705 800 Q745 830 775 790 L670 480 Q680 420 680 225 L610 200 Q500 330 390 200 Z', $main);
        $c->path('M390 200 Q500 235 610 200 Q500 330 390 200 Z', self::dark($main, 0.4), DemoCanvas::INK, 12);
        $c->path('M328 470 Q500 505 672 470 L678 510 Q500 545 322 510 Z', $accent, DemoCanvas::INK, 12);
        foreach ([[420, 380], [580, 380], [500, 430], [390, 620], [500, 700], [610, 620], [320, 740], [680, 740], [500, 590]] as $i => [$x, $y]) {
            $c->flower($x, $y, 38, $i % 2 ? self::WHITE : self::light($accent, 0.25), $i % 2 ? $accent : self::WHITE);
        }
    }

    private static function frock(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 900, 330);
        $c->both(function (DemoCanvas $c) use ($main) {
            $c->path('M345 190 Q215 180 205 300 Q205 375 285 385 L355 350 Z', $main); // puff sleeve
            $c->path('M222 355 L290 385 L345 352', null, DemoCanvas::INK, 12);
        });
        $c->path('M385 470 L615 470 Q730 600 855 800 Q820 870 760 835 Q715 895 650 850 Q575 905 500 858 Q425 905 350 850 Q285 895 240 835 Q180 870 145 800 Q270 600 385 470 Z', $main);
        $c->path('M430 520 L360 830 M500 520 L500 840 M570 520 L640 830 M390 520 L255 810 M610 520 L745 810', null, self::dark($main, 0.25), 9);
        $c->path('M405 175 L340 195 L372 470 L628 470 L660 195 L595 175 Q500 290 405 175 Z', self::light($main, 0.25));
        $c->path('M405 175 Q500 205 595 175 Q500 290 405 175 Z', self::dark($main, 0.4), DemoCanvas::INK, 12);
        $c->path('M370 445 L630 445 L640 512 L360 512 Z', $accent);
        $c->path('M500 478 L395 415 Q375 478 395 545 Z M500 478 L605 415 Q625 478 605 545 Z', $accent, DemoCanvas::INK, 13);
        $c->circle(500, 480, 28, self::dark($accent), DemoCanvas::INK, 13);
        foreach ([[300, 730], [430, 700], [570, 700], [700, 730], [430, 330], [570, 330]] as [$x, $y]) {
            $c->heart($x, $y, 24, self::WHITE);
        }
    }

    private static function sneaker(DemoCanvas $c, string $main, string $accent): void
    {
        $c->path('M390 420 L420 270 Q450 235 500 265 L560 480 Z', self::light($main, 0.3)); // tongue
        $c->path('M140 700 Q125 500 160 350 Q168 318 205 330 Q290 390 390 325 Q412 312 430 335 L600 510 Q660 555 770 565 Q900 585 905 700 Z', $main);
        $c->path('M725 562 Q895 575 905 700 L690 700 Q670 615 725 562 Z', self::light($main, 0.45), DemoCanvas::INK, 12);
        $c->path('M140 700 Q128 560 146 430 L215 440 Q200 570 225 700 Z', $accent, DemoCanvas::INK, 12);
        $c->path('M340 690 L430 470 L490 520 L425 690 Z M465 690 L535 555 L585 590 L540 690 Z', $accent, DemoCanvas::INK, 11);
        $c->path('M392 385 L475 335 M445 440 L530 392 M500 495 L585 450 M555 545 L635 510', null, DemoCanvas::INK, 34);
        $c->path('M392 385 L475 335 M445 440 L530 392 M500 495 L585 450 M555 545 L635 510', null, self::WHITE, 16);
        $c->path('M118 690 Q115 680 135 680 L905 680 Q932 682 928 720 Q920 785 850 785 L190 785 Q125 785 118 690 Z', self::WHITE);
        $c->path('M130 735 L920 735', null, $accent, 14);
    }

    private static function shoes(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 830, 430);
        $c->at(130, -30, 0.86, fn (DemoCanvas $c) => self::sneaker($c, self::dark($main, 0.12), $accent));
        $c->at(-5, 95, 0.9, fn (DemoCanvas $c) => self::sneaker($c, $main, $accent));
    }

    private static function handbag(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 870, 350);
        $c->path('M335 440 Q340 150 500 150 Q660 150 665 440', null, DemoCanvas::INK, 62);
        $c->path('M335 440 Q340 150 500 150 Q660 150 665 440', null, self::dark($main, 0.25), 34);
        $c->path('M230 400 L770 400 Q800 400 806 430 L860 800 Q864 850 815 850 L185 850 Q136 850 140 800 L194 430 Q200 400 230 400 Z', $main);
        $c->path('M212 400 L788 400 L800 520 Q700 640 500 640 Q300 640 200 520 Z', self::light($main, 0.18));
        $c->path('M222 500 Q310 605 500 605 Q690 605 778 500', null, self::light($accent, 0.3), 8);
        $c->rect(445, 575, 110, 120, 20, $accent);
        $c->rect(482, 612, 36, 46, 8, self::light($accent, 0.6), DemoCanvas::INK, 9);
        $c->both(fn (DemoCanvas $c) => $c->circle(335, 445, 26, $accent, DemoCanvas::INK, 11));
        $c->path('M172 805 L828 805', null, self::dark($main, 0.35), 9);
    }

    private static function backpack(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 895, 330);
        $c->path('M420 175 Q420 95 500 95 Q580 95 580 175', null, DemoCanvas::INK, 58);
        $c->path('M420 175 Q420 95 500 95 Q580 95 580 175', null, $accent, 28);
        $c->both(fn (DemoCanvas $c) => $c->path('M265 560 Q170 565 165 640 L165 780 Q170 830 270 830 Z', self::dark($main, 0.15)));
        $c->path('M250 400 Q250 150 500 150 Q750 150 750 400 L760 820 Q760 880 700 880 L300 880 Q240 880 240 820 Z', $main);
        $c->path('M295 470 L295 400 Q300 205 500 205 Q700 205 705 400 L705 470', null, self::dark($main, 0.4), 13); // zip
        $c->rect(690, 455, 30, 62, 12, $accent, DemoCanvas::INK, 9);
        $c->rect(320, 540, 360, 285, 46, self::light($main, 0.18));
        $c->path('M325 635 L675 635', null, DemoCanvas::INK, 12);
        $c->rect(585, 625, 26, 58, 10, $accent, DemoCanvas::INK, 9);
        $c->star(500, 375, 78, $accent, DemoCanvas::INK, 12);
        $c->path('M400 740 L600 740', null, self::light($main, 0.65), 14);
    }

    private static function outfit(DemoCanvas $c, string $main, string $accent): void
    {
        $c->at(400, 170, 0.68, fn (DemoCanvas $c) => self::trousers($c, $accent, '#fbbf24'), 4);
        $c->at(-15, 165, 0.7, fn (DemoCanvas $c) => self::tshirt($c, $main, self::WHITE), -4);
    }
}
