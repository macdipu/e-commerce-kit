<?php

namespace Database\Seeders\Demo;

/**
 * Original drawings for the demo shop, made from simple shapes.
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
    private static function toyBlock(DemoCanvas $c, float $x, float $y, string $colour, string $sign): void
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
        self::toyBlock($c, 130, 625, $main, 'star');
        self::toyBlock($c, 390, 625, self::YELLOW, 'circle');
        self::toyBlock($c, 650, 625, self::GREEN, 'triangle');
        self::toyBlock($c, 250, 392, self::BLUE, 'heart');
        self::toyBlock($c, 510, 392, $accent, 'star');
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

    private static function giftbox(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 885, 360);
        $c->at(110, 90, 0.9, fn (DemoCanvas $c) => self::crayon($c, 170, 190, self::RED), -10);
        $c->at(90, 60, 0.9, fn (DemoCanvas $c) => self::crayon($c, 300, 200, self::GREEN), -3);
        $c->at(150, -130, 1, fn (DemoCanvas $c) => self::toyBlock($c, 280, 400, self::BLUE, 'star'), 6);
        $c->at(270, -20, 0.8, fn (DemoCanvas $c) => self::piece($c, 420, 330, [1, 0, -1, -1], self::YELLOW), 14);
        $c->rect(200, 520, 600, 350, 20, $main);
        $c->rect(160, 480, 680, 100, 20, self::light($main, 0.2));
        $c->rect(455, 480, 90, 390, 0, $accent, DemoCanvas::INK, 13);
        $c->path('M500 495 Q370 370 330 450 Q320 520 500 495 Z M500 495 Q630 370 670 450 Q680 520 500 495 Z', $accent, DemoCanvas::INK, 13);
        $c->circle(500, 492, 34, self::dark($accent), DemoCanvas::INK, 13);
    }

    private static function doll(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 900, 280);
        $skin = '#f6c9a0';
        $hair = '#5b3a24';
        $c->path('M300 300 Q290 110 500 105 Q710 110 700 300 L715 520 Q640 560 600 480 L400 480 Q360 560 285 520 Z', $hair);
        $c->both(function (DemoCanvas $c) use ($skin) {
            $c->rect(420, 790, 56, 95, 20, $skin);
            $c->path('M405 520 Q300 560 270 665 Q275 705 318 690 Q350 620 430 600 Z', $skin); // arm
        });
        $c->path('M415 500 L585 500 L730 815 Q500 880 270 815 Z', $main);
        $c->path('M292 768 Q500 830 708 768 L730 815 Q500 880 270 815 Z', $accent, DemoCanvas::INK, 12);
        $c->rect(415, 555, 170, 34, 10, $accent, DemoCanvas::INK, 10);
        $c->circle(500, 325, 172, $skin);
        $c->path('M330 320 Q335 150 500 148 Q665 150 670 320 Q590 290 555 215 Q490 300 330 320 Z', $hair, DemoCanvas::INK, 12);
        $c->both(function (DemoCanvas $c) {
            $c->circle(435, 350, 20, DemoCanvas::INK, null);
            $c->ellipse(398, 400, 28, 18, '#fb718566', null);
        });
        $c->path('M458 408 Q500 448 542 408', null, DemoCanvas::INK, 11);
        $c->heart(500, 690, 40, self::light($main, 0.7));
        $c->path('M400 130 L430 45 L470 95 L500 30 L530 95 L570 45 L600 130 Z', self::YELLOW, DemoCanvas::INK, 12); // crown
    }

    private static function book(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 850, 400);
        $c->path('M95 300 Q300 230 500 320 Q700 230 905 300 L905 800 Q700 740 500 820 Q300 740 95 800 Z', $main);
        $c->path('M135 270 Q320 200 500 295 L500 775 Q320 690 135 755 Z', self::WHITE, DemoCanvas::INK, 13);
        $c->path('M865 270 Q680 200 500 295 L500 775 Q680 690 865 755 Z', self::WHITE, DemoCanvas::INK, 13);
        $c->circle(315, 400, 72, self::YELLOW, DemoCanvas::INK, 11); // sun over a hill
        $c->path('M170 690 Q300 520 465 700 Q320 650 170 690 Z', self::GREEN, DemoCanvas::INK, 11);
        $c->star(685, 400, 80, $accent, DemoCanvas::INK, 11);
        $c->path('M570 540 Q690 495 800 520 M570 605 Q690 560 800 585 M570 670 Q660 632 730 638', null, self::light($main, 0.4), 20);
        $c->path('M640 215 L715 205 L715 330 L678 295 L640 335 Z', self::RED, DemoCanvas::INK, 10); // bookmark
    }

    private static function robot(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 900, 300);
        $c->path('M500 150 L500 85', null, DemoCanvas::INK, 16);
        $c->circle(500, 75, 34, self::RED, DemoCanvas::INK, 13);
        $c->both(function (DemoCanvas $c) use ($main, $accent) {
            $c->rect(258, 245, 50, 105, 16, $accent, DemoCanvas::INK, 13); // ear
            $c->rect(190, 510, 95, 235, 44, self::light($main, 0.3));
            $c->circle(237, 760, 48, $accent, DemoCanvas::INK, 13);
            $c->rect(375, 780, 85, 80, 12, self::dark($main, 0.2));
            $c->rect(335, 840, 140, 60, 26, $accent);
        });
        $c->rect(300, 150, 400, 300, 60, $main);
        $c->rect(350, 205, 300, 160, 44, '#1f2937', DemoCanvas::INK, 12);
        $c->both(function (DemoCanvas $c) {
            $c->circle(430, 285, 36, '#a5f3fc', null);
            $c->circle(430, 285, 15, self::WHITE, null);
        });
        $c->path('M430 402 L570 402', null, DemoCanvas::INK, 14);
        $c->rect(290, 480, 420, 310, 46, $main);
        $c->rect(355, 530, 290, 130, 22, self::WHITE, DemoCanvas::INK, 12);
        $c->path('M380 600 L430 600 L460 555 L500 640 L535 600 L620 600', null, self::GREEN, 14);
        foreach ([[400, self::RED], [500, self::YELLOW], [600, self::GREEN]] as [$x, $colour]) {
            $c->circle($x, 722, 27, $colour, DemoCanvas::INK, 10);
        }
    }

    private static function guitar(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 905, 260);
        $c->at(0, 0, 1, function (DemoCanvas $c) use ($main, $accent) {
            $c->path('M500 415 Q640 400 655 500 Q655 560 625 590 Q720 630 715 740 Q700 880 500 885 Q300 880 285 740 Q280 630 375 590 Q345 560 345 500 Q360 400 500 415 Z', $main);
            $c->circle(500, 610, 82, self::dark($main, 0.6));
            $c->circle(500, 610, 104, null, $accent, 14);
            $c->rect(458, 150, 84, 400, 10, self::WOOD);
            foreach ([225, 300, 375, 450] as $y) {
                $c->path("M462 $y L538 $y", null, self::dark(self::WOOD, 0.4), 8);
            }
            $c->path('M440 160 L450 40 Q500 15 550 40 L560 160 Z', $accent);
            foreach ([[432, 75], [432, 125], [568, 75], [568, 125]] as [$x, $y]) {
                $c->circle($x, $y, 18, self::WHITE, DemoCanvas::INK, 9);
            }
            $c->rect(405, 755, 190, 40, 14, self::dark(self::WOOD, 0.4), DemoCanvas::INK, 11);
            foreach ([476, 492, 508, 524] as $x) {
                $c->path("M$x 60 L$x 770", null, '#f8fafc', 5);
            }
        }, 18);
        foreach ([[170, 330], [830, 250]] as [$x, $y]) { // notes
            $c->path("M$x $y L$x ".($y - 130).' L'.($x + 70).' '.($y - 150), null, DemoCanvas::INK, 14);
            $c->ellipse($x - 24, $y, 34, 26, $accent, DemoCanvas::INK, 10);
        }
    }

    private static function teapot(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 850, 400);
        $c->path('M640 430 Q860 380 830 560 Q800 690 640 680', null, DemoCanvas::INK, 76); // handle
        $c->path('M640 430 Q860 380 830 560 Q800 690 640 680', null, $accent, 44);
        $c->path('M250 640 Q130 600 110 400 L60 370 L175 330 Q200 480 300 500 Z', $accent);
        $c->path('M250 560 Q250 330 460 330 Q670 330 670 560 Q670 790 460 800 Q250 790 250 560 Z', $main);
        $c->path('M300 350 Q460 235 620 350 Q460 400 300 350 Z', self::light($main, 0.35));
        $c->circle(460, 245, 38, $accent, DemoCanvas::INK, 13);
        $c->flower(460, 565, 88, self::WHITE, self::YELLOW);
        $c->path('M320 470 Q335 420 380 395', null, self::light($main, 0.7), 20);
        $c->path('M650 690 L900 690 Q895 835 775 840 Q655 835 650 690 Z', self::WHITE); // cup
        $c->ellipse(775, 690, 125, 30, '#d97706', DemoCanvas::INK, 12);
        $c->heart(775, 768, 34, $main);
        $c->path('M740 630 Q715 595 745 565 M805 630 Q780 595 810 565', null, '#94a3b8', 12);
    }

    /** A 3 × 3 puzzle cube seen from a corner. */
    private static function cube(DemoCanvas $c, string $main, string $accent): void
    {
        self::floor($c, 900, 330);
        $colours = [$main, self::YELLOW, $accent, self::GREEN, self::WHITE, '#fb923c'];
        // Each face: its first corner and the steps along its two sides.
        $faces = [[[500, 90], [120, 67], [-120, 67], 0], [[140, 291], [120, 67], [0, 133], 2], [[500, 492], [120, -67], [0, 133], 4]];
        foreach ($faces as [[$x, $y], [$ax, $ay], [$bx, $by], $shift]) {
            for ($i = 0; $i < 3; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    [$px, $py] = [$x + $ax * $i + $bx * $j, $y + $ay * $i + $by * $j];
                    $c->polygon([[$px, $py], [$px + $ax, $py + $ay], [$px + $ax + $bx, $py + $ay + $by], [$px + $bx, $py + $by]], true, $colours[($i * 2 + $j * 5 + $shift) % 6], DemoCanvas::INK, 17);
                }
            }
        }
    }
}
