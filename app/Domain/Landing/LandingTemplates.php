<?php

namespace App\Domain\Landing;

use App\Addons\Hooks;
use App\Domain\Catalog\Models\Product;

/**
 * Ready-made landing pages ("Start from a template"), in the styles that sell well in
 * Bangladesh. Connect a product and the page is ready: photos and prices come from the
 * product, reviews from its approved reviews, so a template never shows made-up prices
 * or made-up customers. Everything stays editable afterwards.
 *
 * Section data and design are merged over SectionTypes defaults, so a template can never
 * add a field a block does not have. "colors" only paint the template's card in the chooser.
 * Add-ons add more templates (Hooks::landingTemplate) and may reuse faq(), orderForm(), reviews()
 * and the trust items (COD, HOME, ORIGINAL, SUPPORT, RETURN).
 */
final class LandingTemplates
{
    public const DEFAULT = 'single';

    public const COD = ['icon' => 'cash', 'title' => 'ক্যাশ অন ডেলিভারি', 'text' => 'পণ্য হাতে পেয়ে টাকা দিন'];

    public const HOME = ['icon' => 'truck', 'title' => 'সারা দেশে হোম ডেলিভারি', 'text' => 'ঘরে বসেই পণ্য পাবেন'];

    public const ORIGINAL = ['icon' => 'shield', 'title' => 'মানসম্মত পণ্য', 'text' => 'দেখে-শুনে বাছাই করা'];

    public const SUPPORT = ['icon' => 'phone', 'title' => 'ফোনে সাহায্য', 'text' => 'যেকোনো প্রশ্নে কল করুন'];

    public const RETURN = ['icon' => 'return', 'title' => 'সহজ রিটার্ন', 'text' => 'সমস্যা হলে আমরা পাশে আছি'];

    /** @return array<string, array{label: string, description: string, tag: string, colors: array{0: string, 1: string}, settings: array<string, mixed>, sections: list<array{type: string, data?: array<string, mixed>, design?: array<string, mixed>}>}> */
    public static function all(): array
    {
        $faq = self::faq(...);
        $order = self::orderForm(...);
        $reviews = self::reviews(...);

        $core = [
            // ---- Designed templates -------------------------------------------------
            'food' => [
                'label' => 'Organic food',
                'tag' => 'Food',
                'description' => 'Warm and homely. Big photos one under another, why it is pure, reviews and a call button.',
                'colors' => ['#fef3c7', '#d97706'],
                'settings' => ['button_color' => '#d97706', 'page_bg' => '#fffbeb'],
                'sections' => [
                    ['type' => 'notice', 'data' => ['text' => 'খাঁটি খাবার, সরাসরি আপনার ঘরে • ক্যাশ অন ডেলিভারি', 'style' => 'yellow']],
                    ['type' => 'hero', 'data' => ['heading' => 'খাঁটি স্বাদ, পরিবারের জন্য নিশ্চিন্ত', 'subheading' => 'যত্ন করে সংগ্রহ ও প্যাক করা। একবার খেলেই পার্থক্য বুঝবেন।', 'layout' => 'left', 'show_price' => true], 'design' => ['bg' => 'gradient', 'bg_color' => '#fef3c7', 'bg_color2' => '#fde68a', 'text' => 'dark']],
                    ['type' => 'features', 'data' => ['heading' => 'কেন আমাদের খাবার?', 'layout' => 'checks', 'items' => [
                        ['title' => 'ভেজালমুক্ত', 'text' => 'কোনো রং বা কেমিক্যাল মেশানো হয় না।'],
                        ['title' => 'সরাসরি উৎস থেকে', 'text' => 'নিজেরা দেখে সংগ্রহ করি।'],
                        ['title' => 'স্বাস্থ্যকর প্যাকেজিং', 'text' => 'ফুড-গ্রেড পাত্রে ভালোভাবে সিল করা।'],
                        ['title' => 'টাটকা ডেলিভারি', 'text' => 'অর্ডারের পর প্যাক করে পাঠানো হয়।'],
                    ]]],
                    ['type' => 'gallery', 'data' => ['display' => 'stacked']],
                    ['type' => 'trust', 'data' => ['items' => [self::COD, self::HOME, ['icon' => 'leaf', 'title' => 'প্রাকৃতিক', 'text' => 'খাঁটি ও টাটকা'], self::SUPPORT]], 'design' => ['bg' => 'color', 'bg_color' => '#fef3c7']],
                    $reviews(),
                    $order(['bg' => 'gradient', 'bg_color' => '#fffbeb', 'bg_color2' => '#fde68a', 'bg_angle' => 'down']),
                    $faq([['question' => 'কীভাবে সংরক্ষণ করব?', 'answer' => 'ঠান্ডা ও শুকনো জায়গায় মুখ বন্ধ করে রাখুন।']]),
                    ['type' => 'contact', 'data' => ['heading' => 'ফোনেও অর্ডার করতে পারবেন', 'text' => 'কল বা WhatsApp করুন, আমরা অর্ডার নিয়ে নেব।']],
                ],
            ],
            // ---- Simple starts ---------------------------------------------------------
            'single' => [
                'label' => 'One product offer',
                'tag' => 'Simple',
                'description' => 'Headline, the product, benefits, order form and questions. Good for most ads.',
                'colors' => ['#0d5652', '#14b8a6'],
                'settings' => [],
                'sections' => [
                    ['type' => 'hero', 'data' => ['heading' => 'বিশেষ অফারে আজই অর্ডার করুন', 'subheading' => 'সারা দেশে ক্যাশ অন ডেলিভারি। পণ্য হাতে পেয়ে টাকা দিন।', 'show_price' => true]],
                    ['type' => 'products', 'data' => ['heading' => 'আমাদের পণ্য']],
                    ['type' => 'features', 'data' => ['heading' => 'কেন আমাদের থেকে কিনবেন?', 'items' => [
                        ['title' => 'মানসম্মত পণ্য', 'text' => ''],
                        ['title' => 'ক্যাশ অন ডেলিভারি', 'text' => ''],
                        ['title' => 'দ্রুত হোম ডেলিভারি', 'text' => ''],
                    ]]],
                    $order(),
                    $faq(),
                ],
            ],
            'flash' => [
                'label' => 'Limited-time sale',
                'tag' => 'Sale',
                'description' => 'Red and urgent. A scrolling offer strip, a countdown, the offer prices and a strong call to action.',
                'colors' => ['#dc2626', '#f97316'],
                'settings' => ['button_color' => '#dc2626'],
                'sections' => [
                    ['type' => 'notice', 'data' => ['text' => 'অফার সীমিত সময়ের জন্য • আজই অর্ডার করুন • ক্যাশ অন ডেলিভারি', 'scroll' => true, 'style' => 'yellow']],
                    ['type' => 'hero', 'data' => ['heading' => 'মেগা অফার! সীমিত সময়ের জন্য বিশেষ মূল্য', 'subheading' => 'অফার শেষ হওয়ার আগেই অর্ডার করুন।', 'show_price' => true], 'design' => ['bg' => 'gradient', 'bg_color' => '#b91c1c', 'bg_color2' => '#f97316']],
                    ['type' => 'countdown', 'data' => ['heading' => 'অফার শেষ হতে বাকি', 'ends_at' => fn () => now()->addDays(7)->format('Y-m-d\TH:i')]],
                    ['type' => 'products', 'data' => ['heading' => 'অফার মূল্য']],
                    $order(),
                    ['type' => 'cta', 'data' => ['heading' => 'স্টক শেষ হওয়ার আগেই অর্ডার করুন', 'text' => 'পণ্য হাতে পেয়ে টাকা দিন।'], 'design' => ['bg' => 'gradient', 'bg_color' => '#7f1d1d', 'bg_color2' => '#dc2626']],
                ],
            ],
            'preorder' => [
                'label' => 'Coming soon (waitlist)',
                'tag' => 'Pre-order',
                'description' => 'Visitors join a waitlist; switch to pre-order later and they get an SMS.',
                'colors' => ['#4c1d95', '#8b5cf6'],
                'settings' => ['preorder_mode' => Product::PREORDER_WAITLIST],
                'sections' => [
                    ['type' => 'hero', 'data' => ['heading' => 'শিগগিরই আসছে', 'subheading' => 'আগে থেকে নাম লিখিয়ে রাখুন, স্টক এলেই SMS পাবেন।'], 'design' => ['bg' => 'gradient', 'bg_color' => '#4c1d95', 'bg_color2' => '#8b5cf6']],
                    ['type' => 'features', 'data' => ['heading' => 'কী থাকছে', 'items' => [
                        ['title' => 'সবার আগে খবর', 'text' => 'স্টক এলেই SMS।'],
                        ['title' => 'কোনো অগ্রিম নেই', 'text' => 'শুধু নাম ও নম্বর দিন।'],
                    ]]],
                    ['type' => 'countdown', 'data' => ['heading' => 'আসতে বাকি', 'ends_at' => fn () => now()->addDays(14)->format('Y-m-d\TH:i')]],
                    ['type' => 'order_form', 'data' => ['heading' => 'ওয়েটলিস্টে নাম লেখান']],
                    $faq(),
                ],
            ],
            'blank' => [
                'label' => 'Blank page',
                'tag' => 'Simple',
                'description' => 'Only a headline and the order form. Drag in the blocks you want.',
                'colors' => ['#e5e7eb', '#9ca3af'],
                'settings' => [],
                'sections' => [
                    ['type' => 'hero', 'data' => ['heading' => 'আপনার শিরোনাম লিখুন']],
                    $order(),
                ],
            ],
        ];

        return [...$core, ...app(Hooks::class)->landingTemplates()];
    }

    /**
     * FAQ block with the usual cash-on-delivery questions, plus $extra items.
     *
     * @param  list<array{question: string, answer: string}>  $extra
     * @return array{type: string, data: array<string, mixed>}
     */
    public static function faq(array $extra = []): array
    {
        return ['type' => 'faq', 'data' => ['heading' => 'সাধারণ প্রশ্ন ও উত্তর', 'items' => [
            ['question' => 'কীভাবে অর্ডার করব?', 'answer' => 'এই পেজের অর্ডার ফর্মে নাম, মোবাইল নম্বর ও ঠিকানা দিয়ে “অর্ডার করুন” চাপুন। আমরা ফোন করে অর্ডার নিশ্চিত করব।'],
            ['question' => 'পণ্য হাতে পেয়ে টাকা দেওয়া যাবে?', 'answer' => 'হ্যাঁ, ক্যাশ অন ডেলিভারি। পণ্য হাতে পেয়ে ডেলিভারি ম্যানকে টাকা দিন।'],
            ['question' => 'কত দিনে ডেলিভারি পাব?', 'answer' => 'সাধারণত ঢাকার ভিতরে ১–২ দিনে এবং ঢাকার বাইরে ২–৪ দিনে।'],
            ...$extra,
        ]]];
    }

    /**
     * The order form block.
     *
     * @param  array<string, mixed>  $design
     * @return array{type: string, data: array<string, mixed>, design: array<string, mixed>}
     */
    public static function orderForm(array $design = []): array
    {
        return ['type' => 'order_form', 'data' => ['heading' => 'অর্ডার করতে নিচের ফর্মটি পূরণ করুন', 'note' => 'আপনার নাম, মোবাইল নম্বর ও ঠিকানা লিখে অর্ডার করুন। আমরা ফোন করে নিশ্চিত করব।'], 'design' => $design ?: ['bg' => 'soft']];
    }

    /** @return array{type: string, data: array<string, mixed>} the product's approved reviews */
    public static function reviews(string $display = 'cards'): array
    {
        return ['type' => 'reviews', 'data' => ['heading' => 'কাস্টমারদের মতামত', 'display' => $display]];
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    /** @return list<array{type: string, data: array<string, mixed>}> */
    public static function sections(string $key): array
    {
        $out = [];
        foreach (self::all()[$key]['sections'] ?? [] as $section) {
            $data = SectionTypes::defaults($section['type']);
            foreach ($section['data'] ?? [] as $field => $value) {
                if (array_key_exists($field, $data) && $field !== 'design') {
                    $data[$field] = $value instanceof \Closure ? $value() : $value;
                }
            }
            $data['design'] = array_replace($data['design'], array_intersect_key($section['design'] ?? [], $data['design']));
            $out[] = ['type' => $section['type'], 'data' => SectionData::clean($section['type'], $data)];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function settings(string $key): array
    {
        return self::all()[$key]['settings'] ?? [];
    }
}
