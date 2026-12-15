<?php

namespace App\Domain\Landing;

use App\Domain\Landing\Models\LandingPage;
use App\Domain\Landing\Models\LandingPageProduct;

/**
 * Looks up landing-page-only prices. An offer counts only while the landing
 * page is live (active and within its dates) — expired campaigns fall back
 * to the normal catalog price automatically.
 *
 * Registered as a scoped (per-request) service, so its small cache never
 * outlives a request or queue job.
 */
final class LandingOffers
{
    /** @var array<int, array<string, int>|null> page id => ["product:variant" => price] */
    private array $memo = [];

    public static function offerPrice(int $landingPageId, int $productId, ?int $variantId): ?int
    {
        return app(self::class)->lookup($landingPageId, $productId, $variantId);
    }

    public function lookup(int $landingPageId, int $productId, ?int $variantId): ?int
    {
        if (! array_key_exists($landingPageId, $this->memo)) {
            $page = LandingPage::query()->find($landingPageId);
            $this->memo[$landingPageId] = $page && $page->isLive()
                ? LandingPageProduct::query()->where('landing_page_id', $page->id)->whereNotNull('offer_price')->get()
                    ->mapWithKeys(fn (LandingPageProduct $p) => [$p->product_id.':'.($p->product_variant_id ?? 0) => $p->offer_price])->all()
                : null;
        }

        return $this->memo[$landingPageId][$productId.':'.($variantId ?? 0)] ?? null;
    }
}
