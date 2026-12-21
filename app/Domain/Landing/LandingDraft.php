<?php

namespace App\Domain\Landing;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Landing\Models\LandingPageProduct;
use App\Domain\Landing\Models\LandingPageSection;
use App\Domain\Support\Money;
use Illuminate\Support\Facades\Cache;

/**
 * Unsaved landing pages for the builder: the live preview of what is being edited
 * (kept in the cache for the person editing) and the preview of a template with a
 * sample product. Nothing here is written to the database.
 */
final class LandingDraft
{
    private const TTL = 7200;

    public static function cacheKey(int $userId, int $pageId): string
    {
        return 'landing-draft:'.$userId.':'.$pageId;
    }

    /** @param array<string, mixed> $state */
    public static function remember(int $userId, int $pageId, array $state): void
    {
        Cache::put(self::cacheKey($userId, $pageId), $state, self::TTL);
    }

    /** @return array<string, mixed>|null */
    public static function recall(int $userId, int $pageId): ?array
    {
        $state = Cache::get(self::cacheKey($userId, $pageId));

        return is_array($state) ? $state : null;
    }

    /**
     * An unsaved page from the builder's state: sections (cleaned; hidden ones left out,
     * each keeps its place in the editor as builder_index) and the chosen products.
     *
     * @param  array{title?: string, slug?: string, settings?: array<string, mixed>, sections?: array<int, mixed>, products?: array<int, mixed>}  $state
     */
    public static function page(array $state): LandingPage
    {
        $page = new LandingPage([
            'title' => (string) ($state['title'] ?? ''),
            'slug' => (string) (($state['slug'] ?? '') ?: 'preview'),
            'status' => 'draft',
            'settings' => self::settings((array) ($state['settings'] ?? [])),
        ]);

        $sections = collect();
        foreach (array_values((array) ($state['sections'] ?? [])) as $i => $s) {
            $type = (string) ($s['type'] ?? '');
            if (! SectionTypes::exists($type) || ! ($s['is_visible'] ?? true)) {
                continue;
            }
            $section = new LandingPageSection(['type' => $type, 'data' => SectionData::clean($type, (array) ($s['data'] ?? [])), 'position' => $i, 'is_visible' => true]);
            $section->setAttribute('builder_index', $i);
            $sections->push($section);
        }
        $page->setRelation('sections', $sections);

        $rows = array_values(array_filter((array) ($state['products'] ?? []), fn ($r) => is_array($r) && (int) ($r['product_id'] ?? 0) > 0));
        $products = Product::query()->whereIn('id', array_map(fn ($r) => (int) $r['product_id'], $rows))->with('primaryImage', 'images')->get()->keyBy('id');
        $variants = ProductVariant::query()->whereIn('id', array_filter(array_map(fn ($r) => (int) ($r['variant_id'] ?? 0), $rows)))->get()->keyBy('id');
        $items = collect();
        foreach ($rows as $i => $row) {
            $product = $products[(int) $row['product_id']] ?? null;
            if (! $product) {
                continue;
            }
            $variant = $variants[(int) ($row['variant_id'] ?? 0)] ?? null;
            $offer = trim((string) ($row['offer_price'] ?? ''));
            $item = new LandingPageProduct([
                'product_id' => $product->id,
                'product_variant_id' => $variant?->product_id === $product->id ? $variant->id : null,
                'label' => mb_substr(trim((string) ($row['label'] ?? '')), 0, 120) ?: null,
                'offer_price' => preg_match('/^\d{1,9}(\.\d{1,2})?$/', $offer) ? Money::toPoisha($offer) : null,
                'default_quantity' => max(0, min(50, (int) ($row['default_quantity'] ?? 1))),
                'is_preselected' => (bool) ($row['is_preselected'] ?? false),
                'position' => $i,
            ]);
            $item->setRelation('product', $product);
            $item->setRelation('variant', $variant?->product_id === $product->id ? $variant : null);
            $items->push($item);
        }
        $page->setRelation('products', $items);

        return $page;
    }

    /** A template shown with a real product of the shop (the newest active one with a photo). */
    public static function template(string $key): LandingPage
    {
        $sample = Product::query()->where('status', 'active')->whereHas('primaryImage')->latest('id')->first()
            ?? Product::query()->where('status', 'active')->latest('id')->first();
        $template = LandingTemplates::all()[$key];

        return self::page([
            'title' => $template['label'],
            'settings' => LandingTemplates::settings($key),
            'sections' => array_map(fn ($s) => $s + ['is_visible' => true], LandingTemplates::sections($key)),
            'products' => $sample ? [['product_id' => $sample->id, 'default_quantity' => 1, 'is_preselected' => true]] : [],
        ]);
    }

    /** Page look settings, checked (colours must be #rrggbb). @return array<string, mixed> */
    public static function settings(array $settings): array
    {
        foreach (['button_color', 'page_bg', 'header_bg'] as $key) {
            if (isset($settings[$key]) && ! preg_match(SectionTypes::COLOR_PATTERN, (string) $settings[$key])) {
                unset($settings[$key]);
            }
        }

        return array_intersect_key($settings, array_flip(['button_text', 'button_color', 'page_bg', 'header_bg', 'show_header', 'free_delivery', 'preorder_mode', 'tracking']));
    }
}
