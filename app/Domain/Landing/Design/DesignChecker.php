<?php

namespace App\Domain\Landing\Design;

use App\Domain\Support\Money;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Checks and cleans an HTML file the shop owner brings for a landing page (usually written
 * by their own AI assistant from our prompt). The file is only ever treated as text: it is
 * never saved as a file, never run and never read as a template.
 *
 * What a design may be: text, boxes, lists, tables, links to places on the same page, phone
 * and WhatsApp / Messenger links, photo places, and CSS that draws only with what is inside
 * the file. Everything else is taken out, by a list of what is allowed (not of what is
 * forbidden), so a new trick is refused by default:
 *  - no code of any kind (scripts, handlers, javascript: addresses);
 *  - nothing loaded from or sent to another website (pictures, fonts, frames, style sheets,
 *    links), in the HTML or in CSS (see DesignCss);
 *  - no forms or input boxes: orders go only through the shop's own form;
 *  - the order form, product name and price are markers the shop fills in, and the order form
 *    is lifted out of the design, so the design can never cover, restyle or read it.
 */
final class DesignChecker
{
    public const MAX_BYTES = 400_000;

    public const MAX_SLOTS = 40;

    public const MAX_ELEMENTS = 5000;

    public const MAX_DEPTH = 60;

    /** Markers the shop fills in when the page is shown. */
    public const MARKERS = ['order_form', 'price', 'old_price', 'product_name', 'shop_name', 'phone'];

    public const SHAPES = ['square', 'portrait', 'wide', 'natural'];

    public const ANIMATIONS = ['fade', 'up', 'zoom', 'left', 'right'];

    /** The only elements a design may contain. */
    private const ELEMENTS = [
        'div', 'section', 'article', 'header', 'footer', 'main', 'nav', 'aside', 'figure', 'figcaption',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'span', 'a', 'img', 'br', 'hr', 'blockquote', 'q', 'cite', 'pre', 'code',
        'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins', 'small', 'sub', 'sup', 'mark',
        'abbr', 'address', 'time', 'details', 'summary',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'colgroup', 'col',
    ];

    /** The only attributes, on any of them. Addresses exist only as href on a link, checked separately. */
    private const ATTRIBUTES = [
        'class', 'id', 'style', 'title', 'lang', 'dir', 'role', 'aria-label', 'aria-hidden',
        'data-photos', 'data-shape', 'data-show', 'data-note', 'data-video', 'data-animate',
    ];

    /** Links a design may contain besides #places on the page and phone links. */
    private const LINK_PREFIXES = ['https://wa.me/', 'https://api.whatsapp.com/send', 'https://m.me/'];

    public static function check(string $raw): DesignReport
    {
        if (strlen($raw) > self::MAX_BYTES) {
            return new DesignReport(['The file is too big (over 400 KB). Make the page simpler and do not put pictures inside the file.']);
        }
        if (! mb_check_encoding($raw, 'UTF-8')) {
            return new DesignReport(['The file is not saved as UTF-8 text. Save it again as UTF-8, or paste the code instead of uploading the file.']);
        }
        $raw = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $raw);
        // An answer copied whole from a chat: use the code between the ``` lines.
        if (($start = strpos($raw, '```')) !== false && ($end = strrpos($raw, '```')) > $start) {
            $inside = substr($raw, $start + 3, $end - $start - 3);
            $inside = (string) preg_replace('/^[a-zA-Z]*[ \t]*\n/', '', $inside);
            if (str_contains($inside, '<')) {
                $raw = $inside;
            }
        }
        if (! preg_match('/<(html|body|div|section|main|header|h1|h2|p)\b/i', $raw)) {
            return new DesignReport(['This is not an HTML page. Ask your AI to give the page as one complete HTML file, then upload or paste that.']);
        }
        // A real page has a few hundred tags. Far more is a mistake or an attempt to overload the shop.
        if (substr_count($raw, '<') > self::MAX_ELEMENTS * 3) {
            return new DesignReport(['The page has far too many parts. Ask your AI for a simpler page.']);
        }

        $errors = [];
        $notes = [];

        // CSS is lifted out of the page; it goes back inside the design's own box.
        [$raw, $css] = self::takeStyles($raw);
        $body = self::bodyOf($raw);

        foreach ([
            '/<script\b/i' => 'JavaScript was removed. Check in the preview that the page still works; ask your AI to do the same thing with CSS only.',
            '/<[a-z][^>]{0,2000}?\son[a-z]{2,20}\s*=/i' => 'Click handlers (onclick and similar) were removed.',
            '/<(form|input|select|textarea|button)\b/i' => 'The page had its own form, buttons or input boxes. They were removed: orders go only through the shop’s order form ({{order_form}}), and a button must be a link.',
            '/<(iframe|video|audio|object|embed)\b/i' => 'Embedded players were removed. For a video, the page should contain <div data-video></div> and you add the link here.',
            '/<(link|meta|base)\b/i' => 'Links to outside files and page settings (fonts, style sheets, redirects) were removed.',
            '/<(svg|math|canvas)\b/i' => 'Drawings made with code (SVG) were removed. Ask your AI to use emoji or plain shapes made with CSS for icons.',
        ] as $pattern => $note) {
            if (preg_match($pattern, $body)) {
                $notes[] = $note;
            }
        }

        // Markers: {{ Price }} and {{price}} are the same; unknown ones are a mistake.
        $unknown = [];
        $body = (string) preg_replace_callback('/\{\{\s*([A-Za-z_]{1,40})\s*\}\}/', function (array $m) use (&$unknown) {
            $name = strtolower($m[1]);
            if (! in_array($name, self::MARKERS, true)) {
                $unknown[$m[0]] = true;
            }

            return '{{'.$name.'}}';
        }, $body);
        if ($unknown !== []) {
            $errors[] = 'Unknown markers: '.implode(', ', array_slice(array_keys($unknown), 0, 10)).'. Only these exist: '.implode(', ', array_map(fn ($m) => '{{'.$m.'}}', self::MARKERS)).'.';
        }
        $forms = substr_count($body, '{{order_form}}');
        if ($forms === 0) {
            $errors[] = 'The order form marker is missing. Write {{order_form}} exactly once, at the place where the order form should appear. Do not build a form yourself.';
        } elseif ($forms > 1) {
            $errors[] = 'The marker {{order_form}} is written '.$forms.' times. It must be on the page exactly once; other order buttons should be links: <a href="#order">.';
        }
        $body = str_replace('{{order_form}}', '<div data-order-form="1"></div>', $body);

        $dom = new DesignDom(self::sanitizer()->sanitize($body));
        $dom->removeNonContent();

        [$count, $depth] = $dom->size();
        if ($count > self::MAX_ELEMENTS || $depth > self::MAX_DEPTH) {
            return new DesignReport(['The page is too complicated (too many parts, or boxes inside boxes too deep). Ask your AI for a simpler page.']);
        }

        // Attributes: a marker may stand only in the text of the page and in the phone link, and
        // every style="…" gets the same cleaning as the style sheet.
        $outsideCss = false;
        $markerInAttribute = false;
        foreach ($dom->find('.//*[@*]') as $el) {
            foreach (iterator_to_array($el->attributes) as $attribute) {
                $value = rawurldecode((string) $attribute->value);
                if (str_contains($value, '{{') && ! ($attribute->name === 'href' && $value === 'tel:{{phone}}')) {
                    $el->removeAttribute($attribute->name);
                    $markerInAttribute = true;
                } elseif ($attribute->name === 'style') {
                    [$style, $removed] = DesignCss::clean((string) $attribute->value, false);
                    $outsideCss = $outsideCss || $removed;
                    $style === '' ? $el->removeAttribute('style') : $el->setAttribute('style', $style);
                }
            }
        }
        if ($markerInAttribute) {
            $notes[] = 'A marker such as {{product_name}} was used inside a link or a style. Markers work only in the text of the page (and as tel:{{phone}}), so those were removed.';
        }

        // Pictures: only photo places. A picture with an address of its own is removed.
        $slots = [];
        $outside = 0;
        foreach ($dom->find('.//img') as $img) {
            if (! $img->hasAttribute('data-photo')) {
                $outside++;
                $img->parentNode?->removeChild($img);

                continue;
            }
            $name = self::slotName($img->getAttribute('data-photo'), count($slots));
            $shape = in_array($img->getAttribute('data-shape'), self::SHAPES, true) ? $img->getAttribute('data-shape') : 'natural';
            $img->setAttribute('data-photo', $name);
            $img->setAttribute('data-shape', $shape);
            $img->setAttribute('alt', self::label($img->getAttribute('alt')));
            $slots[$name] ??= ['name' => $name, 'kind' => 'photo', 'shape' => $shape, 'show' => '', 'note' => $img->getAttribute('alt')];
        }
        if ($outside > 0) {
            $notes[] = $outside.' picture(s) with their own address were removed. Pictures must be photo places: <img data-photo="name" data-shape="square" alt="what the photo shows">, which you fill here.';
        }
        foreach ($dom->find('.//*[@data-photos]') as $box) {
            $name = self::slotName($box->getAttribute('data-photos'), count($slots));
            $shape = in_array($box->getAttribute('data-shape'), self::SHAPES, true) ? $box->getAttribute('data-shape') : 'square';
            $show = $box->getAttribute('data-show') === 'grid' ? 'grid' : 'slider';
            $box->setAttribute('data-photos', $name);
            $box->setAttribute('data-shape', $shape);
            $box->setAttribute('data-show', $show);
            while ($box->firstChild) {
                $box->removeChild($box->firstChild);
            }
            $box->setAttribute('data-note', self::label($box->getAttribute('data-note')));
            $slots[$name] = ['name' => $name, 'kind' => 'photos', 'shape' => $shape, 'show' => $show, 'note' => $box->getAttribute('data-note')];
        }
        if (count($slots) > self::MAX_SLOTS) {
            $errors[] = 'The page has '.count($slots).' photo places. Use at most '.self::MAX_SLOTS.'; put groups of photos in one <div data-photos="name"></div>.';
        }

        // Links: places on this page, phone, WhatsApp and Messenger only. The owner is shown every
        // number and chat address, so a file from someone else cannot quietly send buyers elsewhere.
        $orderLinks = 0;
        $removedLinks = 0;
        $contacts = [];
        foreach ($dom->find('.//a[@href]') as $a) {
            $href = rawurldecode(trim($a->getAttribute('href')));
            if ($href === '#order') {
                $orderLinks++;
            }
            if (preg_match('/^#[A-Za-z0-9_-]{0,80}$/', $href) || $href === 'tel:{{phone}}') {
                continue;
            }
            $chat = collect(self::LINK_PREFIXES)->contains(fn ($p) => str_starts_with($href, $p));
            if (preg_match('/^tel:\+?[0-9 -]{5,20}$/', $href) || ($chat && preg_match('/^[A-Za-z0-9:\/.?=&%+_-]{1,300}$/', $href))) {
                $contacts[$href] = true;

                continue;
            }
            $a->removeAttribute('href');
            $removedLinks++;
        }
        if ($removedLinks > 0) {
            $notes[] = $removedLinks.' link(s) to other websites were switched off, so visitors stay on your page.';
        }
        if ($contacts !== []) {
            $notes[] = 'Check these: the page sends visitors to '.implode(', ', array_slice(array_keys($contacts), 0, 8)).'. Make sure every number and chat link is yours. For your shop phone, the page should use tel:{{phone}}.';
        }
        if ($orderLinks === 0) {
            $errors[] = 'There is no order button. Add at least one button that is a link to the order form: <a href="#order">অর্ডার করুন</a>.';
        }
        foreach ($dom->find('.//*[@data-animate]') as $el) {
            if (! in_array($el->getAttribute('data-animate'), self::ANIMATIONS, true)) {
                $el->removeAttribute('data-animate');
            }
        }
        $videos = $dom->find('.//*[@data-video]');
        foreach (array_slice($videos, 1) as $extra) {
            $extra->parentNode?->removeChild($extra);
        }

        // The order form is lifted out of every box of the design: it becomes a part of the page
        // between two pieces of the design, where the design cannot reach it.
        $places = $dom->find('.//div[@data-order-form]');
        foreach (array_slice($places, 1) as $extra) {
            $extra->parentNode?->removeChild($extra);
        }
        if ($places !== [] && $dom->hoist($places[0])) {
            $notes[] = 'The order form was inside a box of the design. It was moved out to stand on its own, so nothing in the design can cover it or change how it looks.';
        }

        if (trim($dom->text()) === '' && $slots === []) {
            $errors[] = 'The page is empty after cleaning. Ask your AI for the complete HTML file again.';
        }
        $codes = implode('|', array_keys(Money::SYMBOLS));
        if (preg_match('/('.Money::symbolPattern().'\s*[0-9০-৯]+|[0-9০-৯][0-9০-৯,]*\s*(টাকা|(taka|tk|'.$codes.')\b))/iu', $dom->text(), $m)) {
            $notes[] = 'An amount is typed by hand on the page (“'.trim($m[0]).'”). That is fine for a delivery charge, but the product price should be the marker {{price}} so it always matches your shop.';
        }
        if ($slots === [] && $errors === []) {
            $notes[] = 'The page has no photo places, so it will show no photos.';
        }

        [$css, $cssNotes] = self::cleanCss($css);
        if ($outsideCss && $cssNotes === []) {
            $cssNotes[] = self::OUTSIDE_CSS;
        }

        return new DesignReport($errors, [...$notes, ...$cssNotes], $errors === [] ? $dom->html() : '', $errors === [] ? $css : '', array_values($slots), $videos !== []);
    }

    private const OUTSIDE_CSS = 'Things the CSS loaded from other websites (fonts, background pictures, imported style sheets) were removed. Use the fonts listed in the prompt, and photo places for pictures.';

    /**
     * CSS for the design's own box. See DesignCss.
     *
     * @return array{0: string, 1: list<string>}
     */
    public static function cleanCss(string $css): array
    {
        [$css, $removed] = DesignCss::clean($css);

        return [$css, $removed ? [self::OUTSIDE_CSS] : []];
    }

    /**
     * Cut every <style>…</style> out of the page. Plain text search, so a file with thousands of
     * unclosed tags costs no more than a normal one.
     *
     * @return array{0: string, 1: string} the page without styles, and the CSS
     */
    private static function takeStyles(string $html): array
    {
        $css = '';
        $out = '';
        $at = 0;
        while (($open = stripos($html, '<style', $at)) !== false) {
            $start = strpos($html, '>', $open);
            $close = $start === false ? false : stripos($html, '</style', $start);
            if ($start === false || $close === false) {
                // Never closed: everything after it would be CSS, not page. Drop it.
                $out .= substr($html, $at, $open - $at);
                $at = strlen($html);

                break;
            }
            $out .= substr($html, $at, $open - $at);
            $css .= substr($html, $start + 1, $close - $start - 1)."\n";
            $end = strpos($html, '>', $close);
            $at = $end === false ? strlen($html) : $end + 1;
        }

        return [$out.substr($html, $at), $css];
    }

    /** What is between <body> and </body>, or the page without its <head>. */
    private static function bodyOf(string $html): string
    {
        $open = stripos($html, '<body');
        if ($open !== false && ($start = strpos($html, '>', $open)) !== false) {
            $close = strripos($html, '</body');
            $html = substr($html, $start + 1, ($close !== false && $close > $start ? $close : strlen($html)) - $start - 1);
        } elseif (($head = stripos($html, '<head')) !== false && ($close = stripos($html, '</head', $head)) !== false) {
            $end = strpos($html, '>', $close);
            $html = substr($html, 0, $head).($end === false ? '' : substr($html, $end + 1));
        }

        return (string) preg_replace('/<!DOCTYPE[^>]{0,200}>|<\/?(?:html|body|head)\b[^>]{0,2000}>/i', '', $html);
    }

    /** A short plain label for a photo place: no markup characters, one line. */
    private static function label(string $text): string
    {
        return mb_substr(trim((string) preg_replace('/[<>"\'`\\\\\s]+/u', ' ', $text)), 0, 200);
    }

    private static function slotName(string $name, int $n): string
    {
        $name = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');

        return $name === '' ? 'photo-'.($n + 1) : substr($name, 0, 40);
    }

    private static function sanitizer(): HtmlSanitizer
    {
        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['https', 'tel'])
            ->allowRelativeLinks()
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength(self::MAX_BYTES);
        foreach (self::ELEMENTS as $tag) {
            $config = $config->allowElement($tag, match ($tag) {
                'a' => [...self::ATTRIBUTES, 'href'],
                'img' => [...self::ATTRIBUTES, 'alt', 'data-photo'],
                'div' => [...self::ATTRIBUTES, 'data-order-form'],
                'td', 'th' => [...self::ATTRIBUTES, 'colspan', 'rowspan'],
                'details' => [...self::ATTRIBUTES, 'open'],
                default => self::ATTRIBUTES,
            });
        }

        return new HtmlSanitizer($config);
    }
}
