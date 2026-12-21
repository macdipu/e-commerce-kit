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

        $oil = Product::query()->where('sku', 'OIL-MUS')->with('variants')->first();
        $honey = Product::query()->where('sku', 'HON-SUN')->with('variants')->first();
        if (! $oil || ! $honey) {
            return;
        }
        $oil1 = $oil->variants->firstWhere('title', '1 Ltr');
        $oil5 = $oil->variants->firstWhere('title', '5 Ltr');
        $honey500 = $honey->variants->firstWhere('title', '500 g');

        $page = LandingPage::query()->create([
            'title' => 'খাঁটি সরিষার তেল ৫ লিটার — বিশেষ অফার',
            'slug' => 'mustard-oil-5-ltr-offer',
            'status' => 'active',
            'settings' => ['free_delivery' => true, 'button_text' => 'এখনই অর্ডার করুন'],
            'seo_title' => 'ঘানি ভাঙা খাঁটি সরিষার তেল ৫ লিটার — ফ্রি ডেলিভারি',
            'seo_description' => 'কাঠের ঘানিতে ভাঙা সরিষার তেল। সারা দেশে ফ্রি ডেলিভারি, ক্যাশ অন ডেলিভারি।',
        ]);

        $page->products()->create(['product_id' => $oil->id, 'product_variant_id' => $oil5?->id, 'label' => 'সবচেয়ে জনপ্রিয়', 'offer_price' => 140000, 'default_quantity' => 1, 'is_preselected' => true, 'position' => 0]);
        $page->products()->create(['product_id' => $honey->id, 'product_variant_id' => $honey500?->id, 'label' => 'সাথে নিন', 'offer_price' => 60000, 'default_quantity' => 1, 'position' => 1]);

        $sections = [
            ['hero', ['heading' => 'কাঠের ঘানিতে ভাঙা খাঁটি সরিষার তেল', 'subheading' => '৫ লিটার এখন মাত্র ৳১,৪০০ — সারা দেশে ফ্রি ডেলিভারি। পণ্য হাতে পেয়ে টাকা দিন।', 'button_text' => 'অর্ডার করতে চাই', 'style' => 'brand', 'image' => '']],
            ['countdown', ['heading' => 'অফার শেষ হতে বাকি', 'ends_at' => now()->addDays(7)->format('Y-m-d H:i:s')]],
            ['products', ['heading' => 'আজকের অফার', 'subheading' => 'শুধু এই পেজ থেকে অর্ডারে প্রযোজ্য']],
            ['features', ['heading' => 'কেন আমাদের তেল?', 'items' => [
                ['title' => 'কোনো কেমিক্যাল নেই', 'text' => 'তাপ ছাড়া ধীরে ধীরে ভাঙানো, তাই ঝাঁঝ ও গন্ধ অটুট।'],
                ['title' => 'ফুড-গ্রেড বোতল', 'text' => 'নিরাপদ প্যাকেজিং, ডেলিভারিতে লিক হয় না।'],
                ['title' => 'ক্যাশ অন ডেলিভারি', 'text' => 'পণ্য দেখে তারপর টাকা দিন।'],
                ['title' => 'রিটার্ন সুবিধা', 'text' => 'সমস্যা হলে আমরা বদলে দেব।'],
            ]]],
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

        if ($oil1 && $honey500) {
            Promotion::query()->create([
                'name' => 'Kitchen combo: oil 1 Ltr + honey 500 g',
                'type' => 'combo_price',
                'rule' => ['items' => [
                    ['product_id' => $oil->id, 'variant_id' => $oil1->id, 'quantity' => 1],
                    ['product_id' => $honey->id, 'variant_id' => $honey500->id, 'quantity' => 1],
                ], 'price' => 90000],
                'is_active' => true,
            ]);
        }

        Promotion::query()->create([
            'name' => 'Buy 3+ spices: 10% off',
            'type' => 'quantity_tier',
            'rule' => ['product_ids' => Product::query()->where('sku', 'like', 'SPC-%')->pluck('id')->all(), 'tiers' => [['min_qty' => 3, 'percent_bp' => 1000]]],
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

        $this->ownDesignPage($honey, $honey500);
    }

    /**
     * A second landing page, designed the way an owner's own AI would write it (Landing pages →
     * "Design it with your own AI"): the sample file goes through the same check as an uploaded
     * one, and its photo places are filled with the product's photos.
     */
    private function ownDesignPage(Product $honey, ?ProductVariant $variant): void
    {
        $report = DesignChecker::check((string) file_get_contents(__DIR__.'/files/own-design-sample.html'));
        if (! $report->ok()) {
            return;
        }
        $page = LandingPage::query()->create([
            'title' => 'সুন্দরবনের খাঁটি মধু — নিজের AI দিয়ে ডিজাইন করা পেজ',
            'slug' => 'sundarban-honey-own-design',
            'status' => 'active',
            'settings' => ['button_text' => 'অর্ডার কনফার্ম করুন'],
        ]);
        $page->products()->create(['product_id' => $honey->id, 'product_variant_id' => $variant?->id, 'offer_price' => 60000, 'default_quantity' => 1, 'is_preselected' => true, 'position' => 0]);

        $images = $honey->images()->orderBy('position')->pluck('id')->map(fn ($id) => 'p:'.$id)->all();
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
