<?php

namespace App\Domain\Printing;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\HtmlString;
use Throwable;

/** QR codes as inline SVG (for the order-tracking link on labels and invoices). */
final class Qr
{
    public static function svg(string $text, string $class = 'qr'): HtmlString
    {
        if (trim($text) === '') {
            return new HtmlString('');
        }

        try {
            $svg = (new Writer(new ImageRenderer(new RendererStyle(160, 0), new SvgImageBackEnd)))->writeString($text);
        } catch (Throwable) {
            return new HtmlString('');
        }

        $svg = (string) preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
        $svg = (string) preg_replace('/<svg /', '<svg class="'.e($class).'" role="img" aria-label="QR code" ', $svg, 1);

        return new HtmlString($svg);
    }
}
