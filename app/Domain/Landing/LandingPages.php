<?php

namespace App\Domain\Landing;

use App\Domain\Catalog\Models\Product;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Support\Slugger;
use Illuminate\Support\Facades\DB;

/**
 * Makes new landing pages: from a ready-made template (optionally with the product it sells
 * already connected) or as a copy of an existing page. New pages always start as drafts.
 */
final class LandingPages
{
    /** Most product rows a page gets when it is created for a product with many variations. */
    public const MAX_STARTING_ROWS = 20;

    public function fromTemplate(string $title, string $template, ?Product $product = null): LandingPage
    {
        return DB::transaction(function () use ($title, $template, $product) {
            $page = LandingPage::query()->create([
                'title' => trim($title),
                'slug' => Slugger::unique(LandingPage::class, $title),
                'status' => 'draft',
                'settings' => array_merge(['free_delivery' => false, 'button_text' => 'অর্ডার করুন'], LandingTemplates::settings($template)),
            ]);
            foreach (LandingTemplates::sections($template) as $i => $section) {
                $page->sections()->create(['type' => $section['type'], 'data' => $section['data'], 'position' => $i]);
            }
            if ($product) {
                $this->connect($page, $product);
            }

            return $page;
        });
    }

    /** A page with no blocks, for a design the owner brings as an HTML file. */
    public function blank(string $title, ?Product $product = null): LandingPage
    {
        return DB::transaction(function () use ($title, $product) {
            $page = LandingPage::query()->create([
                'title' => trim($title),
                'slug' => Slugger::unique(LandingPage::class, $title),
                'status' => 'draft',
                'settings' => ['free_delivery' => false, 'button_text' => 'অর্ডার করুন'],
            ]);
            if ($product) {
                $this->connect($page, $product);
            }

            return $page;
        });
    }

    public function copy(LandingPage $source, string $title): LandingPage
    {
        $source->loadMissing(['sections', 'products', 'design']);

        return DB::transaction(function () use ($source, $title) {
            $copy = $source->replicate(['views']);
            $copy->title = trim($title);
            $copy->slug = Slugger::unique(LandingPage::class, $source->slug.'-copy');
            $copy->status = 'draft';
            $copy->views = 0;
            $copy->save();
            foreach ($source->sections as $s) {
                $copy->sections()->create($s->only(['type', 'data', 'position', 'is_visible']));
            }
            foreach ($source->products as $p) {
                $copy->products()->create($p->only(['product_id', 'product_variant_id', 'label', 'offer_price', 'default_quantity', 'is_preselected', 'position']));
            }
            if ($source->design) {
                $copy->design()->create($source->design->only(['html', 'css', 'signature', 'slots', 'photos', 'video_url', 'answers']));
            }

            return $copy;
        });
    }

    /**
     * Put a product on the page's order form: one row for a simple product, one row per
     * variation (size, colour…) for a product with variations. The first row starts chosen.
     */
    private function connect(LandingPage $page, Product $product): void
    {
        $variantIds = $product->isVariable()
            ? $product->variants()->orderBy('id')->limit(self::MAX_STARTING_ROWS)->pluck('id')->all()
            : [null];
        foreach ($variantIds as $i => $variantId) {
            $page->products()->create([
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'default_quantity' => 1,
                'is_preselected' => $i === 0,
                'position' => $i,
            ]);
        }
    }
}
