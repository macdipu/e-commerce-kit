<?php

namespace Database\Seeders\Demo;

/**
 * Which sample shop to load: DEMO_SHOP=food|toys|clothing in .env (anything else means food).
 * The food shop is written in the Demo*Seeder classes themselves; the others are one class each,
 * extending this one, with only their own content.
 */
abstract class DemoShop
{
    private const SHOPS = ['toys' => DemoToysShop::class, 'clothing' => DemoClothingShop::class];

    /** The chosen shop, or null for the food shop. */
    public static function current(): ?self
    {
        $class = self::SHOPS[strtolower(trim((string) config('hellosquare.demo_shop')))] ?? null;

        return $class ? new $class : null;
    }

    /** Shop type to apply first (App\Domain\ShopTypes\ShopTypes): its categories, product details and size charts. */
    abstract public function type(): string;

    /** @return array<string, string> setting => text, used only where the owner has none */
    abstract public function settings(): array;

    /** @return array<string, array{0: string, 1: string, 2: string}> category name => drawing, main colour, second colour */
    abstract public function categoryPictures(): array;

    /**
     * Money is in poisha. Keys: name, sku, brand, categories, short, intro, points, price, compare?, cost, drawing,
     * background, details (name => choice labels, true/false or text), featured?, tags?, and either
     *   look: [main colour, second colour] and stock, for one photo; or
     *   colours: name => [main colour, second colour] for a photo per colour, with stock per variation; and/or
     *   sizes: list of sizes (option: what to call them); stock_for: variation title => stock where it differs; or
     *   bundle: list of [sku, variation title or null, quantity]
     *
     * @return list<array<string, mixed>>
     */
    abstract public function products(): array;

    /** @return array<string, list<list<string>>> size chart name => rows with sample measurements */
    public function sizeCharts(): array
    {
        return [];
    }

    /** @return array<string, list<array{0: string, 1: int, 2: string, 3: bool}>> product slug => name, stars, text, verified */
    abstract public function reviews(): array;

    /** @return array<string, mixed> see DemoMarketingSeeder::food() for the same keys */
    abstract public function marketing(): array;

    /** @return list<array<string, mixed>> placement, title, subtitle, button, link, size, background, items (DemoImageFactory::banner) */
    abstract public function banners(): array;
}
