<?php

namespace Database\Seeders\Demo;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Landing\Design\DesignChecker;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Landing\Models\LandingPageDesign;
use App\Domain\Landing\SectionTypes;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\Promotion;
use App\Domain\Settings\AppMode;
use Illuminate\Database\Seeder;

/** A demo landing page, a combo offer, a quantity offer and a welcome coupon. */
class DemoMarketingSeeder extends Seeder
{
    public function run(): void
    {
        AppMode::assertDemo('Demo marketing data');

        if (LandingPage::query()->exists()) {
            return;
        }

        $offer = DemoShop::current()?->marketing() ?? $this->food();
        [$main, $mainVariant] = $this->find($offer['main'][0], $offer['main'][1]);
        [$side, $sideVariant] = $this->find($offer['side'][0], $offer['side'][1]);
        if (! $main || ! $side) {
            return;
        }

        $page = LandingPage::query()->create($offer['page'] + [
            'status' => 'active',
            'settings' => ['free_delivery' => true, 'button_text' => 'এখনই অর্ডার করুন'],
        ]);

        $page->products()->create(['product_id' => $main->id, 'product_variant_id' => $mainVariant?->id, 'label' => 'সবচেয়ে জনপ্রিয়', 'offer_price' => $offer['main'][2], 'default_quantity' => 1, 'is_preselected' => true, 'position' => 0]);
        $page->products()->create(['product_id' => $side->id, 'product_variant_id' => $sideVariant?->id, 'label' => 'সাথে নিন', 'offer_price' => $offer['side'][2], 'default_quantity' => 1, 'position' => 1]);

        $sections = [
            ['hero', $offer['hero'] + ['button_text' => 'অর্ডার করতে চাই', 'style' => 'brand', 'image' => '']],
            ['countdown', ['heading' => 'অফার শেষ হতে বাকি', 'ends_at' => now()->addDays(7)->format('Y-m-d H:i:s')]],
            ['products', ['heading' => 'আজকের অফার', 'subheading' => 'শুধু এই পেজ থেকে অর্ডারে প্রযোজ্য']],
            ['features', $offer['features']],
            ['order_form', ['heading' => 'অর্ডার করতে নিচের ফর্মটি পূরণ করুন', 'button_text' => '']],
            ['faq', ['heading' => 'সাধারণ জিজ্ঞাসা', 'items' => [
                ['question' => 'ডেলিভারি কত দিনে?', 'answer' => 'ঢাকায় ১–২ দিন, ঢাকার বাইরে ২–৪ দিন।'],
                ['question' => 'টাকা কখন দিতে হবে?', 'answer' => 'পণ্য হাতে পেয়ে ডেলিভারি ম্যানকে টাকা দিন।'],
            ]]],
            ['cta', ['heading' => 'অফারটি সীমিত সময়ের জন্য', 'text' => 'আজই অর্ডার করুন, ডেলিভারি চার্জ লাগবে না।', 'button_text' => '']],
        ];
        foreach ($sections as $i => [$type, $data]) {
            $page->sections()->create(['type' => $type, 'data' => array_replace(SectionTypes::defaults($type), $data), 'position' => $i]);
        }

        [$name, $parts, $price] = $offer['combo'];
        $items = [];
        foreach ($parts as [$sku, $title]) {
            [$product, $variant] = $this->find($sku, $title);
            if ($product && ($variant || $title === null)) {
                $items[] = ['product_id' => $product->id, 'variant_id' => $variant?->id, 'quantity' => 1];
            }
        }
        if (count($items) === count($parts)) {
            Promotion::query()->create(['name' => $name, 'type' => 'combo_price', 'rule' => ['items' => $items, 'price' => $price], 'is_active' => true]);
        }

        Promotion::query()->create([
            'name' => $offer['tier'][0],
            'type' => 'quantity_tier',
            'rule' => ['product_ids' => Product::query()->where('sku', 'like', $offer['tier'][1])->pluck('id')->all(), 'tiers' => [['min_qty' => 3, 'percent_bp' => 1000]]],
            'is_active' => true,
        ]);

        Coupon::query()->create([
            'code' => 'WELCOME50',
            'description' => 'Demo coupon: ৳50 off orders above ৳500',
            'type' => 'fixed',
            'value' => 5000,
            'min_subtotal' => 50000,
            'per_phone_limit' => 1,
            'is_active' => true,
        ]);

        $this->ownDesignPage($offer['own_design']);
    }

    /**
     * Products are [sku, variation title or null, offer price in poisha].
     *
     * @return array<string, mixed>
     */
    private function food(): array
    {
        return [
            'page' => [
                'title' => 'খাঁটি সরিষার তেল ৫ লিটার — বিশেষ অফার',
                'slug' => 'mustard-oil-5-ltr-offer',
                'seo_title' => 'ঘানি ভাঙা খাঁটি সরিষার তেল ৫ লিটার — ফ্রি ডেলিভারি',
                'seo_description' => 'কাঠের ঘানিতে ভাঙা সরিষার তেল। সারা দেশে ফ্রি ডেলিভারি, ক্যাশ অন ডেলিভারি।',
            ],
            'main' => ['OIL-MUS', '5 Ltr', 140000],
            'side' => ['HON-SUN', '500 g', 60000],
            'hero' => ['heading' => 'কাঠের ঘানিতে ভাঙা খাঁটি সরিষার তেল', 'subheading' => '৫ লিটার এখন মাত্র ৳১,৪০০ — সারা দেশে ফ্রি ডেলিভারি। পণ্য হাতে পেয়ে টাকা দিন।'],
            'features' => ['heading' => 'কেন আমাদের তেল?', 'items' => [
                ['title' => 'কোনো কেমিক্যাল নেই', 'text' => 'তাপ ছাড়া ধীরে ধীরে ভাঙানো, তাই ঝাঁঝ ও গন্ধ অটুট।'],
                ['title' => 'ফুড-গ্রেড বোতল', 'text' => 'নিরাপদ প্যাকেজিং, ডেলিভারিতে লিক হয় না।'],
                ['title' => 'ক্যাশ অন ডেলিভারি', 'text' => 'পণ্য দেখে তারপর টাকা দিন।'],
                ['title' => 'রিটার্ন সুবিধা', 'text' => 'সমস্যা হলে আমরা বদলে দেব।'],
            ]],
            'combo' => ['Kitchen combo: oil 1 Ltr + honey 500 g', [['OIL-MUS', '1 Ltr'], ['HON-SUN', '500 g']], 90000],
            'tier' => ['Buy 3+ spices: 10% off', 'SPC-%'], // which products: SKU pattern
            'own_design' => [
                'product' => ['HON-SUN', '500 g', 60000], 'slug' => 'sundarban-honey-own-design',
                'title' => 'সুন্দরবনের খাঁটি মধু — নিজের AI দিয়ে ডিজাইন করা পেজ',
                'words' => [], // texts of the sample file to change for another shop
            ],
        ];
    }

    /** @return array{0: Product|null, 1: ProductVariant|null} */
    private function find(string $sku, ?string $variant): array
    {
        $product = Product::query()->where('sku', $sku)->with('variants')->first();

        return [$product, $variant === null ? null : $product?->variants->firstWhere('title', $variant)];
    }

    /**
     * A second landing page, designed the way an owner's own AI would write it (Landing pages →
     * "Design it with your own AI"): the sample file goes through the same check as an uploaded
     * one, and its photo places are filled with the product's photos.
     *
     * @param  array<string, mixed>  $own
     */
    private function ownDesignPage(array $own): void
    {
        [$product, $variant] = $this->find($own['product'][0], $own['product'][1]);
        $report = DesignChecker::check(strtr((string) file_get_contents(__DIR__.'/files/own-design-sample.html'), $own['words']));
        if (! $product || ! $report->ok()) {
            return;
        }
        $page = LandingPage::query()->create([
            'title' => $own['title'],
            'slug' => $own['slug'],
            'status' => 'active',
            'settings' => ['button_text' => 'অর্ডার কনফার্ম করুন'],
        ]);
        $page->products()->create(['product_id' => $product->id, 'product_variant_id' => $variant?->id, 'offer_price' => $own['product'][2], 'default_quantity' => 1, 'is_preselected' => true, 'position' => 0]);

        $images = $product->images()->orderBy('position')->pluck('id')->map(fn ($id) => 'p:'.$id)->all();
        $photos = [];
        foreach ($report->slots as $slot) {
            if ($images !== []) {
                $photos[$slot['name']] = $slot['kind'] === 'photos' ? array_slice($images, 0, 4) : [$images[0]];
            }
        }
        $page->design()->create([
            'html' => $report->html,
            'css' => $report->css,
            'signature' => LandingPageDesign::sign($report->html, $report->css),
            'slots' => $report->slots,
            'photos' => $photos,
            'answers' => ['product_photos' => 4, 'colour_photos' => 0, 'review_photos' => 3, 'has_video' => false],
        ]);
    }
}
