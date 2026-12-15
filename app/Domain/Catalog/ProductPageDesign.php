<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Models\Product;
use App\Domain\Content\CustomCss;
use App\Domain\Content\ProductPageOptions;
use App\Domain\Support\CustomHtmlSanitizer;
use App\Domain\Support\HtmlSanitizer;

/**
 * The owner's own design for one product's page (D-060), saved in products.page_design.
 *
 * Blocks (text, picture, HTML code, button) appear in the place the owner picks; their CSS
 * is shut inside the design's own box (a shadow root on the page), so it cannot change the
 * header, the buy box or checkout. "Whole page CSS" can, on purpose, and like the shop's
 * own CSS it is skipped with ?safe-mode=1. The buy box always stays: orders keep working.
 *
 * Everything is cleaned here when saved; a missing or odd saved value never breaks the page.
 */
final class ProductPageDesign
{
    public const PLACEMENTS = [
        'description' => ['Instead of the description', 'Your design takes the place of the default description.'],
        'after_description' => ['Under the description', 'The default description stays; your design follows it.'],
        'top' => ['Right under the photos and price', 'Full width, before everything else (good for long sales pages).'],
    ];

    public const BLOCKS = [
        'text' => 'Text',
        'image' => 'Picture',
        'html' => 'HTML code',
        'button' => 'Order button',
    ];

    public const IMAGE_WIDTHS = ['full' => 'Full width', 'wide' => 'Wide (800 px)', 'narrow' => 'Narrow (480 px)'];

    public const MAX_BLOCKS = 40;

    public const MAX_HTML = 50000;

    public const IMAGE_PATTERN = '/^product-pages\/[A-Za-z0-9\/._-]+\.webp$/';

    /** A button link: "#buy" (scrolls to the buy box), a page of this shop, or a web address. */
    public const LINK_PATTERN = '/^(#[A-Za-z0-9_-]+|\/[^\s"<>]*|https?:\/\/[^\s"<>]+)$/';

    /** @return array{enabled: bool, placement: string, blocks: list<array<string, mixed>>, css: string, page_css: string, hide: list<string>} */
    public static function defaults(): array
    {
        return ['enabled' => false, 'placement' => 'description', 'blocks' => [], 'css' => '', 'page_css' => '', 'hide' => []];
    }

    /** A new, empty block of a type. @return array<string, mixed> */
    public static function newBlock(string $type): array
    {
        return match ($type) {
            'image' => ['type' => 'image', 'path' => '', 'alt' => '', 'link' => '', 'width' => 'full'],
            'html' => ['type' => 'html', 'html' => ''],
            'button' => ['type' => 'button', 'text' => 'Order now', 'link' => '#buy'],
            default => ['type' => 'text', 'html' => ''],
        };
    }

    /**
     * Clean a design to store (or to read): unknown keys and blocks dropped, HTML cleaned,
     * CSS made unable to leave its <style> tag, sizes limited.
     *
     * @return array{enabled: bool, placement: string, blocks: list<array<string, mixed>>, css: string, page_css: string, hide: list<string>}
     */
    public static function clean(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $design = self::defaults();
        $design['enabled'] = (bool) ($raw['enabled'] ?? false);
        $design['placement'] = isset(self::PLACEMENTS[$raw['placement'] ?? '']) ? $raw['placement'] : 'description';
        $design['css'] = CustomCss::clean(is_string($raw['css'] ?? null) ? $raw['css'] : '');
        $design['page_css'] = CustomCss::clean(is_string($raw['page_css'] ?? null) ? $raw['page_css'] : '');
        $design['hide'] = array_values(array_intersect(array_keys(ProductPageOptions::PARTS), array_filter((array) ($raw['hide'] ?? []), 'is_string')));

        foreach (array_slice(array_values(array_filter((array) ($raw['blocks'] ?? []), 'is_array')), 0, self::MAX_BLOCKS) as $block) {
            $clean = self::cleanBlock($block);
            if ($clean !== null) {
                $design['blocks'][] = $clean;
            }
        }

        return $design;
    }

    /** @param  array<string, mixed>  $block  @return array<string, mixed>|null */
    private static function cleanBlock(array $block): ?array
    {
        $text = fn (string $key, int $max) => mb_substr(trim((string) (is_scalar($block[$key] ?? null) ? $block[$key] : '')), 0, $max);
        $link = fn (string $value) => preg_match(self::LINK_PATTERN, $value) && ! str_starts_with($value, '//') ? $value : '';

        return match ($block['type'] ?? null) {
            'text' => ['type' => 'text', 'html' => (string) HtmlSanitizer::clean(mb_substr((string) ($block['html'] ?? ''), 0, self::MAX_HTML))],
            'html' => ['type' => 'html', 'html' => CustomHtmlSanitizer::clean(mb_substr((string) ($block['html'] ?? ''), 0, self::MAX_HTML))],
            'image' => [
                'type' => 'image',
                'path' => preg_match(self::IMAGE_PATTERN, $text('path', 255)) ? $text('path', 255) : '',
                'alt' => $text('alt', 200),
                'link' => $link($text('link', 500)),
                'width' => isset(self::IMAGE_WIDTHS[$block['width'] ?? '']) ? $block['width'] : 'full',
            ],
            'button' => ['type' => 'button', 'text' => $text('text', 60) ?: 'Order now', 'link' => $link($text('link', 500)) ?: '#buy'],
            default => null,
        };
    }

    /** The saved design of a product, always in the clean shape. */
    public static function of(Product $product): array
    {
        return self::clean($product->page_design);
    }

    /** Safe mode: the page is shown exactly as the shop's default, to fix a design that went wrong. */
    public static function safeMode(): bool
    {
        return request()->boolean(CustomCss::SAFE_MODE_PARAM);
    }

    /** The design to draw on the shop page, or null (off, empty or safe mode). */
    public static function forPage(Product $product): ?array
    {
        if (self::safeMode()) {
            return null;
        }
        $design = self::of($product);

        return $design['enabled'] && ($design['blocks'] !== [] || $design['css'] !== '' || $design['page_css'] !== '' || $design['hide'] !== []) ? $design : null;
    }

    /** Does this product's page show a part (shop setting, then the product's own "hide")? */
    public static function shows(Product $product, string $part): bool
    {
        if (! ProductPageOptions::shows($part)) {
            return false;
        }
        $design = self::forPage($product);

        return $design === null || ! in_array($part, $design['hide'], true);
    }
}
