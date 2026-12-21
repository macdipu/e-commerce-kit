<?php

namespace App\Domain\Landing\Design;

use App\Domain\Landing\Models\LandingPage;
use App\Domain\Landing\Models\LandingPageDesign;
use App\Domain\Landing\SectionTypes;
use App\Domain\Support\Money;
use Illuminate\Support\Facades\Storage;

/**
 * Turns a saved design into the HTML shown to shoppers: photo places get the owner's
 * photos and the markers get the shop's real product name, price and phone. The page comes
 * back as two pieces, the design before the order form and the design after it; the shop's
 * own form is put between them as an ordinary part of the page, outside the design.
 */
final class DesignRenderer
{
    private const SHAPE_STYLE = [
        'square' => 'aspect-ratio:1/1;object-fit:cover;',
        'portrait' => 'aspect-ratio:4/5;object-fit:cover;',
        'wide' => 'aspect-ratio:16/9;object-fit:cover;',
        'natural' => 'height:auto;',
    ];

    /**
     * @param  bool  $placeholders  show empty photo places as labelled boxes (staff preview) instead of hiding them
     * @return array{0: string, 1: string} the design before the order form, and after it
     */
    public static function parts(LandingPageDesign $design, LandingPage $page, bool $placeholders = false): array
    {
        $dom = new DesignDom((string) $design->html);

        foreach ($dom->find('.//img[@data-photo]') as $img) {
            $shape = $img->getAttribute('data-shape');
            $url = self::urls($design->photosFor($img->getAttribute('data-photo')), $page)[0] ?? null;
            $style = rtrim($img->getAttribute('style'), '; ');
            $style = $style !== '' ? $style.';' : '';
            if ($url !== null) {
                $img->setAttribute('src', $url);
                $img->setAttribute('loading', 'lazy');
                $img->setAttribute('decoding', 'async');
                $img->setAttribute('style', $style.(self::SHAPE_STYLE[$shape] ?? ''));
            } elseif ($placeholders) {
                $label = 'Photo: '.$img->getAttribute('data-photo').($img->getAttribute('alt') !== '' ? ' — '.$img->getAttribute('alt') : '');
                $box = $dom->element('div', ['class' => trim($img->getAttribute('class').' hs-slot-empty'), 'style' => $style.self::emptyStyle($shape)], $label);
                $img->parentNode?->replaceChild($box, $img);
            } else {
                $img->parentNode?->removeChild($img);
            }
        }

        foreach ($dom->find('.//*[@data-photos]') as $box) {
            $shape = $box->getAttribute('data-shape');
            $urls = self::urls($design->photosFor($box->getAttribute('data-photos')), $page);
            if ($urls === [] && ! $placeholders) {
                self::removeWithLonelyHeading($box);

                continue;
            }
            $box->setAttribute('class', trim($box->getAttribute('class').' '.($box->getAttribute('data-show') === 'grid' ? 'hs-grid' : 'hs-slider')));
            foreach ($urls as $url) {
                $box->appendChild($dom->element('img', ['src' => $url, 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async', 'style' => self::SHAPE_STYLE[$shape] ?? '']));
            }
            if ($urls === []) {
                $label = 'Photos: '.$box->getAttribute('data-photos').($box->getAttribute('data-note') !== '' ? ' — '.$box->getAttribute('data-note') : '');
                $box->appendChild($dom->element('div', ['class' => 'hs-slot-empty', 'style' => self::emptyStyle($shape)], $label));
            }
        }

        foreach ($dom->find('.//*[@data-video]') as $box) {
            $id = self::youtubeId((string) $design->video_url);
            if ($id !== null) {
                $box->setAttribute('class', trim($box->getAttribute('class').' hs-video'));
                $box->appendChild($dom->element('iframe', [
                    'src' => 'https://www.youtube-nocookie.com/embed/'.$id, 'title' => 'Video', 'loading' => 'lazy',
                    'allow' => 'encrypted-media; picture-in-picture', 'allowfullscreen' => 'allowfullscreen', 'referrerpolicy' => 'strict-origin-when-cross-origin',
                ]));
            } elseif ($placeholders) {
                $box->appendChild($dom->element('div', ['class' => 'hs-slot-empty', 'style' => self::emptyStyle('wide')], 'Video: add the YouTube link'));
            } else {
                $box->parentNode?->removeChild($box);
            }
        }

        // The place of the order form splits the page. Anywhere but the top level (a row changed by
        // hand), the form simply follows the whole design.
        $place = $dom->find('.//div[@data-order-form]')[0] ?? null;
        $parts = $place && $dom->isTopLevel($place) ? $dom->around($place) : [$dom->html(), ''];

        $values = self::values($page);

        return array_map(function (string $html) use ($values) {
            $html = (string) preg_replace('/<div data-order-form[^>]*><\/div>/', '', $html);
            foreach ($values as $marker => $value) {
                // Inside the phone link the braces come back percent-encoded.
                $html = str_replace(['{{'.$marker.'}}', '%7B%7B'.$marker.'%7D%7D'], e($value), $html);
            }

            return $html;
        }, $parts);
    }

    /**
     * Take an empty photo group off the page. When all that would be left of its section is a
     * heading ("More photos" with nothing under it), the section goes too.
     */
    private static function removeWithLonelyHeading(\DOMElement $box): void
    {
        $parent = $box->parentNode;
        $parent?->removeChild($box);
        if (! $parent instanceof \DOMElement || $parent->getAttribute('id') === 'hs-design-root' || trim(preg_replace('/\s+/u', '', (string) $parent->textContent)) === '') {
            return;
        }
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && ! in_array(strtolower($child->tagName), ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
                return;
            }
            if ($child instanceof \DOMText && trim($child->textContent) !== '') {
                return;
            }
        }
        $parent->parentNode?->removeChild($parent);
    }

    /** What the markers stand for on this page. @return array<string, string> */
    public static function values(LandingPage $page): array
    {
        $first = $page->products->first(fn ($lp) => $lp->product !== null);
        $regular = $first ? (int) ($first->variant->price ?? $first->product->price) : null;
        $price = $first ? (int) ($first->offer_price ?? $regular) : null;

        return [
            'product_name' => (string) ($first?->product->name ?? ''),
            'price' => $price !== null ? Money::format($price) : '',
            'old_price' => $price !== null && $regular !== null && $price < $regular ? Money::format($regular) : '',
            'shop_name' => (string) settings('business.site_name', config('app.name')),
            'phone' => (string) settings('business.phone', ''),
        ];
    }

    /**
     * Addresses of chosen photos: an uploaded landing photo, or "p:12" for photo 12 of a
     * product sold on this page. Anything else is skipped.
     *
     * @param  list<string>  $photos
     * @return list<string>
     */
    public static function urls(array $photos, LandingPage $page): array
    {
        $out = [];
        foreach ($photos as $photo) {
            if (preg_match(SectionTypes::IMAGE_PATTERN, $photo)) {
                $out[] = Storage::disk(config('hellosquare.media_disk'))->url($photo);
            } elseif (preg_match('/^p:(\d+)$/', $photo, $m)) {
                $image = $page->products->flatMap(fn ($lp) => $lp->product->images ?? [])->firstWhere('id', (int) $m[1]);
                if ($image) {
                    $out[] = $image->url('large');
                }
            }
        }

        return $out;
    }

    /** The video id of a YouTube link, or null for anything else. */
    public static function youtubeId(string $url): ?string
    {
        if (! preg_match('~^https://(www\.|m\.)?(youtube\.com|youtu\.be)/~', $url)) {
            return null;
        }

        return preg_match('~(?:youtu\.be/|v=|shorts/|embed/)([A-Za-z0-9_-]{11})~', $url, $m) ? $m[1] : null;
    }

    private static function emptyStyle(string $shape): string
    {
        return ['square' => 'aspect-ratio:1/1;', 'portrait' => 'aspect-ratio:4/5;', 'wide' => 'aspect-ratio:16/9;'][$shape] ?? 'min-height:140px;';
    }
}
