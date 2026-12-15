<?php

namespace App\Domain\Printing;

use App\Domain\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\HtmlString;

/** Small helpers the print designs share (passed to every design view as $k). */
final class PrintKit
{
    private string $symbol;

    public function __construct()
    {
        $this->symbol = (string) settings('business.currency_symbol', '৳');
    }

    /** "৳1,850" */
    public function money(int $poisha): string
    {
        return Money::format($poisha, $this->symbol);
    }

    /** "1,850.00" (for tables whose header already says the currency) */
    public function amount(int $poisha): string
    {
        return Money::groupBangladeshi(intdiv(abs($poisha), 100)).sprintf('.%02d', abs($poisha) % 100);
    }

    public function bc(?string $value, string $class = 'bc'): HtmlString
    {
        return Code128::svg((string) $value, $class);
    }

    public function qr(?string $value, string $class = 'qr'): HtmlString
    {
        return Qr::svg((string) $value, $class);
    }

    public function date(CarbonInterface $date, bool $time = false): string
    {
        return $date->format($time ? 'd M Y, h:i A' : 'd M Y');
    }

    /** 1250 → "1.25 kg", 350 → "350 g" */
    public function weight(?int $grams): string
    {
        if ($grams === null) {
            return '—';
        }

        return $grams >= 1000 ? rtrim(rtrim(number_format($grams / 1000, 2), '0'), '.').' kg' : $grams.' g';
    }

    /** Line items with one row per unit (for picking labels). */
    public function perUnit(array $items): array
    {
        $out = [];
        foreach ($items as $i) {
            for ($n = 0; $n < max(1, $i['qty']); $n++) {
                $out[] = ['qty' => 1, 'total' => $i['unit']] + $i;
            }
        }

        return $out;
    }
}
