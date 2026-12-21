<?php

namespace App\Domain\Landing;

/**
 * Registry of landing page blocks ("sections"). Each type declares its editable
 * fields; the drag-and-drop builder, validation and cleaning are generated from
 * this list, and each type renders resources/views/landing/sections/{type}.blade.php.
 *
 * Field types: text, textarea, html (sanitised rich text), image, video (an uploaded
 * clip), url, datetime, select (with "options"), toggle, color, list (repeater with
 * "fields"). Optional keys: required, max, default, help, required_if => [field, value].
 *
 * Every block also has a "design" array (background, text colour, spacing, devices),
 * see self::design(). Saved pages without it simply get the defaults.
 *
 * To add a block: add an entry here + create its Blade view.
 */
final class SectionTypes
{
    /** Palette groups, in the order the builder shows them. */
    public const GROUPS = [
        'top' => 'Top of the page',
        'media' => 'Photos and video',
        'sell' => 'Selling',
        'trust' => 'Trust',
        'text' => 'Text and layout',
    ];

    public const IMAGE_PATTERN = '/^landing\/[A-Za-z0-9\/._-]+\.webp$/';

    public const VIDEO_PATTERN = '/^landing\/videos\/[A-Za-z0-9\/._-]+\.(mp4|webm)$/';

    public const COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/';

    /** Photo shapes. Photos are cut to the shape (except "natural") so a row of them lines up. */
    public const SHAPES = ['square' => 'Square', 'portrait' => 'Tall', 'wide' => 'Wide', 'natural' => 'As it is (not cut)'];

    public const SHAPE_CLASSES = ['square' => 'aspect-square object-cover', 'portrait' => 'aspect-[4/5] object-cover', 'wide' => 'aspect-video object-cover', 'natural' => ''];

    /** Icons of the trust block. */
    public const TRUST_ICONS = [
        'cash' => 'Cash on delivery',
        'truck' => 'Home delivery',
        'return' => 'Easy return',
        'shield' => 'Original product',
        'phone' => 'Phone support',
        'star' => 'Top rated',
        'leaf' => 'Natural',
        'clock' => 'Fast delivery',
    ];

    /** @return array<string, array{label: string, description: string, group: string, fields: array<string, array<string, mixed>>}> */
    public static function all(): array
    {
        return [
            'hero' => [
                'label' => 'Hero banner',
                'group' => 'top',
                'description' => 'Big headline with a photo and an order button.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Headline', 'required' => true, 'max' => 200],
                    'subheading' => ['type' => 'textarea', 'label' => 'Sub-headline', 'max' => 500],
                    'image' => ['type' => 'image', 'label' => 'Photo', 'help' => 'Leave empty to use the photo of the first product.'],
                    'button_text' => ['type' => 'text', 'label' => 'Button text', 'max' => 60],
                    'layout' => ['type' => 'select', 'label' => 'Photo position', 'options' => ['right' => 'Photo on the right', 'left' => 'Photo on the left', 'top' => 'Photo above the text', 'background' => 'Photo behind the text', 'none' => 'No photo']],
                    'align' => ['type' => 'select', 'label' => 'Alignment', 'options' => ['left' => 'Left', 'center' => 'Centre']],
                    'show_price' => ['type' => 'toggle', 'label' => 'Show price under the headline'],
                    'style' => ['type' => 'select', 'label' => 'Colour style', 'options' => ['brand' => 'Brand colour', 'light' => 'Light', 'dark' => 'Dark'], 'help' => 'Used when the Design tab has no background.'],
                ],
            ],
            'notice' => [
                'label' => 'Offer strip',
                'group' => 'top',
                'description' => 'A thin coloured strip, e.g. “Free delivery today only”. Can scroll.',
                'fields' => [
                    'text' => ['type' => 'text', 'label' => 'Text', 'required' => true, 'max' => 200],
                    'scroll' => ['type' => 'toggle', 'label' => 'Scroll the text'],
                    'style' => ['type' => 'select', 'label' => 'Colour', 'options' => ['accent' => 'Button colour', 'brand' => 'Brand colour', 'dark' => 'Dark', 'yellow' => 'Yellow']],
                ],
            ],
            'countdown' => [
                'label' => 'Offer countdown',
                'group' => 'top',
                'description' => 'A timer until the offer ends.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'ends_at' => ['type' => 'datetime', 'label' => 'Offer ends at', 'required' => true],
                ],
            ],
            'gallery' => [
                'label' => 'Photos',
                'group' => 'media',
                'description' => 'Photos as a grid, a sliding carousel or full width one under another.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'display' => ['type' => 'select', 'label' => 'Show photos as', 'options' => ['grid' => 'Grid', 'carousel' => 'Sliding carousel', 'stacked' => 'Full width, one under another', 'single' => 'One big photo']],
                    'columns' => ['type' => 'select', 'label' => 'Photos per row (grid)', 'options' => ['3' => '3', '2' => '2', '4' => '4']],
                    'shape' => ['type' => 'select', 'label' => 'Photo shape (grid and carousel)', 'options' => self::SHAPES, 'help' => 'Photos are cut to this shape so they line up. “As it is” never cuts.'],
                    'autoplay' => ['type' => 'select', 'label' => 'Carousel slides by itself', 'options' => ['4' => 'Every 4 seconds', '2' => 'Every 2 seconds', '6' => 'Every 6 seconds', '0' => 'No, only when swiped']],
                    'use_product_photos' => ['type' => 'toggle', 'label' => 'Use the product photos when none are added', 'default' => true],
                    'images' => ['type' => 'list', 'label' => 'Photos', 'max_items' => 20, 'fields' => [
                        'image' => ['type' => 'image', 'label' => 'Photo', 'required' => true],
                        'caption' => ['type' => 'text', 'label' => 'Caption', 'max' => 160],
                    ]],
                ],
            ],
            'image_text' => [
                'label' => 'Photo with text',
                'group' => 'media',
                'description' => 'A photo on one side and a heading with text on the other. Good for explaining one benefit at a time.',
                'fields' => [
                    'image' => ['type' => 'image', 'label' => 'Photo', 'help' => 'Leave empty to use the photo of the first product.'],
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'required' => true, 'max' => 200],
                    'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 1500],
                    'side' => ['type' => 'select', 'label' => 'Photo position', 'options' => ['left' => 'Photo on the left', 'right' => 'Photo on the right']],
                    'shape' => ['type' => 'select', 'label' => 'Photo shape', 'options' => ['natural' => 'As it is (not cut)', 'square' => 'Square', 'portrait' => 'Tall', 'wide' => 'Wide']],
                    'show_button' => ['type' => 'toggle', 'label' => 'Show an order button'],
                    'button_text' => ['type' => 'text', 'label' => 'Button text', 'max' => 60],
                ],
            ],
            'video' => [
                'label' => 'Video',
                'group' => 'media',
                'description' => 'A YouTube or Facebook video, or a clip you upload.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'source' => ['type' => 'select', 'label' => 'Video from', 'options' => ['link' => 'YouTube or Facebook link', 'upload' => 'Upload a video file']],
                    'youtube_url' => ['type' => 'url', 'label' => 'Video link', 'max' => 255, 'help' => 'A YouTube or Facebook video link. It loads only when tapped, so the page stays fast.'],
                    'video_file' => ['type' => 'video', 'label' => 'Video file', 'help' => 'MP4 or WebM. Until a video is added, this block stays hidden from shoppers.'],
                    'poster' => ['type' => 'image', 'label' => 'Cover photo (optional)'],
                    'autoplay' => ['type' => 'toggle', 'label' => 'Play by itself, muted and on repeat (good for short clips)'],
                ],
            ],
            'before_after' => [
                'label' => 'Before and after',
                'group' => 'media',
                'description' => 'Two photos side by side, e.g. results of a product.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'before' => ['type' => 'image', 'label' => 'Before photo'],
                    'after' => ['type' => 'image', 'label' => 'After photo'],
                    'before_label' => ['type' => 'text', 'label' => 'Before label', 'max' => 40, 'default' => 'আগে'],
                    'after_label' => ['type' => 'text', 'label' => 'After label', 'max' => 40, 'default' => 'পরে'],
                ],
            ],
            'products' => [
                'label' => 'Product showcase',
                'group' => 'sell',
                'description' => 'Shows the products of this page with their offer prices.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'subheading' => ['type' => 'textarea', 'label' => 'Text', 'max' => 500],
                    'layout' => ['type' => 'select', 'label' => 'Layout', 'options' => ['grid' => 'Cards', 'list' => 'One per row, big photo']],
                ],
            ],
            'swatches' => [
                'label' => 'Colours and sizes',
                'group' => 'sell',
                'description' => 'Shows the colours, sizes or flavours the product comes in, with a photo or a colour dot.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 400],
                    'style' => ['type' => 'select', 'label' => 'Show as', 'options' => ['photos' => 'Photo cards', 'dots' => 'Colour dots with names']],
                    'items' => ['type' => 'list', 'label' => 'Choices', 'max_items' => 16, 'fields' => [
                        'name' => ['type' => 'text', 'label' => 'Name (e.g. লাল, XL)', 'required' => true, 'max' => 60],
                        'color' => ['type' => 'color', 'label' => 'Colour', 'clearable' => true],
                        'image' => ['type' => 'image', 'label' => 'Photo'],
                    ]],
                    'show_button' => ['type' => 'toggle', 'label' => 'Show an order button', 'default' => true],
                ],
            ],
            'order_form' => [
                'label' => 'Order form',
                'group' => 'sell',
                'description' => 'The checkout: customers choose quantities and order without leaving the page.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'note' => ['type' => 'textarea', 'label' => 'Note under the heading', 'max' => 400, 'help' => 'e.g. ঢাকার ভিতরে ডেলিভারি চার্জ ৬০ টাকা, বাইরে ১২০ টাকা।'],
                    'button_text' => ['type' => 'text', 'label' => 'Order button text', 'max' => 60],
                ],
            ],
            'pricing' => [
                'label' => 'Package prices',
                'group' => 'sell',
                'description' => 'Compare packages, e.g. 1 kg / 2 kg / 5 kg.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'rows' => ['type' => 'list', 'label' => 'Packages', 'max_items' => 8, 'fields' => [
                        'label' => ['type' => 'text', 'label' => 'Package', 'required' => true, 'max' => 120],
                        'price' => ['type' => 'text', 'label' => 'Price text (e.g. ৳1,200)', 'required' => true, 'max' => 40],
                        'note' => ['type' => 'text', 'label' => 'Note (e.g. Free delivery)', 'max' => 120],
                    ]],
                ],
            ],
            'cta' => [
                'label' => 'Order button',
                'group' => 'sell',
                'description' => 'A short message with a big order button.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'required' => true, 'max' => 200],
                    'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 500],
                    'button_text' => ['type' => 'text', 'label' => 'Button text', 'max' => 60],
                ],
            ],
            'contact' => [
                'label' => 'Call and WhatsApp',
                'group' => 'sell',
                'description' => 'Buttons to call or message the shop.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 400],
                    'phone' => ['type' => 'text', 'label' => 'Phone number', 'max' => 20, 'help' => 'Leave empty to use the shop phone.'],
                    'whatsapp' => ['type' => 'text', 'label' => 'WhatsApp number', 'max' => 20, 'help' => 'Leave empty to use the shop WhatsApp.'],
                ],
            ],
            'features' => [
                'label' => 'Benefits',
                'group' => 'trust',
                'description' => 'Reasons to buy, as ticks, numbered steps or cards.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'layout' => ['type' => 'select', 'label' => 'Show as', 'options' => ['checks' => 'Ticks', 'numbered' => 'Numbered steps', 'cards' => 'Cards']],
                    'items' => ['type' => 'list', 'label' => 'Benefits', 'max_items' => 12, 'fields' => [
                        'title' => ['type' => 'text', 'label' => 'Title', 'required' => true, 'max' => 120],
                        'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 400],
                    ]],
                ],
            ],
            'reviews' => [
                'label' => 'Customer reviews',
                'group' => 'trust',
                'description' => 'Approved reviews of the products, plus screenshots you add.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'display' => ['type' => 'select', 'label' => 'Show as', 'options' => ['cards' => 'Cards', 'carousel' => 'Sliding carousel']],
                    'use_product_reviews' => ['type' => 'toggle', 'label' => 'Show approved reviews of these products', 'default' => true],
                    'screenshots' => ['type' => 'list', 'label' => 'Review screenshots (from Facebook, WhatsApp…)', 'max_items' => 12, 'fields' => [
                        'image' => ['type' => 'image', 'label' => 'Screenshot', 'required' => true],
                    ]],
                ],
            ],
            'testimonials' => [
                'label' => 'Testimonials',
                'group' => 'trust',
                'description' => 'What your customers told you, typed in by you, with their name and photo.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'display' => ['type' => 'select', 'label' => 'Show as', 'options' => ['cards' => 'Cards', 'carousel' => 'Sliding carousel']],
                    'items' => ['type' => 'list', 'label' => 'Testimonials', 'max_items' => 12, 'fields' => [
                        'name' => ['type' => 'text', 'label' => 'Customer name', 'required' => true, 'max' => 80],
                        'place' => ['type' => 'text', 'label' => 'Place (e.g. মিরপুর, ঢাকা)', 'max' => 80],
                        'rating' => ['type' => 'select', 'label' => 'Stars', 'options' => ['5' => '5 stars', '4' => '4 stars', '3' => '3 stars', '0' => 'No stars']],
                        'text' => ['type' => 'textarea', 'label' => 'What they said', 'required' => true, 'max' => 600],
                        'photo' => ['type' => 'image', 'label' => 'Customer photo (optional)'],
                    ]],
                ],
            ],
            'trust' => [
                'label' => 'Trust badges',
                'group' => 'trust',
                'description' => 'Small icons: cash on delivery, home delivery, original product…',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'items' => ['type' => 'list', 'label' => 'Badges', 'max_items' => 8, 'fields' => [
                        'icon' => ['type' => 'select', 'label' => 'Icon', 'options' => self::TRUST_ICONS],
                        'title' => ['type' => 'text', 'label' => 'Title', 'required' => true, 'max' => 80],
                        'text' => ['type' => 'text', 'label' => 'Text', 'max' => 160],
                    ]],
                ],
            ],
            'faq' => [
                'label' => 'Questions and answers',
                'group' => 'trust',
                'description' => 'Common questions, opened with a tap.',
                'fields' => [
                    'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 200],
                    'items' => ['type' => 'list', 'label' => 'Questions', 'max_items' => 20, 'fields' => [
                        'question' => ['type' => 'text', 'label' => 'Question', 'required' => true, 'max' => 200],
                        'answer' => ['type' => 'textarea', 'label' => 'Answer', 'required' => true, 'max' => 1000],
                    ]],
                ],
            ],
            'headline' => [
                'label' => 'Headline',
                'group' => 'text',
                'description' => 'A big line of text with a smaller line above and below. Some words can be highlighted.',
                'fields' => [
                    'eyebrow' => ['type' => 'text', 'label' => 'Small line above', 'max' => 120],
                    'heading' => ['type' => 'text', 'label' => 'Headline', 'required' => true, 'max' => 240],
                    'highlight' => ['type' => 'text', 'label' => 'Words to highlight', 'max' => 120, 'help' => 'Type words exactly as they are in the headline. They get the button colour.'],
                    'subheading' => ['type' => 'textarea', 'label' => 'Text below', 'max' => 600],
                    'size' => ['type' => 'select', 'label' => 'Size', 'options' => ['large' => 'Large', 'normal' => 'Normal', 'huge' => 'Very large']],
                    'align' => ['type' => 'select', 'label' => 'Alignment', 'options' => ['center' => 'Centre', 'left' => 'Left']],
                    'underline' => ['type' => 'toggle', 'label' => 'Short line under the headline'],
                ],
            ],
            'rich_text' => [
                'label' => 'Text',
                'group' => 'text',
                'description' => 'Free text with headings, lists and links.',
                'fields' => [
                    'html' => ['type' => 'html', 'label' => 'Content', 'max' => 20000],
                ],
            ],
            'spacer' => [
                'label' => 'Space',
                'group' => 'text',
                'description' => 'Empty space or a line between blocks.',
                'fields' => [
                    'height' => ['type' => 'select', 'label' => 'Height', 'options' => ['medium' => 'Medium', 'small' => 'Small', 'large' => 'Large']],
                    'line' => ['type' => 'toggle', 'label' => 'Show a line'],
                ],
            ],
        ];
    }

    /** Design options every block has. @return array<string, array<string, mixed>> */
    public static function design(): array
    {
        return [
            'bg' => ['type' => 'select', 'label' => 'Background', 'options' => ['none' => 'None (page colour)', 'soft' => 'Soft grey', 'brand' => 'Brand colour', 'dark' => 'Dark', 'color' => 'A colour', 'gradient' => 'Gradient (two colours)', 'image' => 'Photo']],
            'bg_color' => ['type' => 'color', 'label' => 'Colour', 'default' => '#0d5652'],
            'bg_color2' => ['type' => 'color', 'label' => 'Second colour', 'default' => '#f59e0b'],
            'bg_angle' => ['type' => 'select', 'label' => 'Direction', 'options' => ['diagonal' => 'Diagonal', 'down' => 'Top to bottom', 'right' => 'Left to right']],
            'bg_image' => ['type' => 'image', 'label' => 'Background photo'],
            'overlay' => ['type' => 'select', 'label' => 'Darken the photo', 'options' => ['50' => 'Medium', '0' => 'No', '30' => 'A little', '70' => 'A lot']],
            'text' => ['type' => 'select', 'label' => 'Text colour', 'options' => ['auto' => 'Automatic', 'dark' => 'Dark text', 'light' => 'White text', 'custom' => 'A colour']],
            'text_color' => ['type' => 'color', 'label' => 'Text colour code', 'default' => '#1c1917'],
            'heading_color' => ['type' => 'color', 'label' => 'Heading colour', 'clearable' => true, 'help' => 'Empty: same as the text.'],
            'font' => ['type' => 'select', 'label' => 'Font', 'options' => LandingFonts::options()],
            'heading_size' => ['type' => 'select', 'label' => 'Heading size', 'options' => ['normal' => 'Normal', 'small' => 'Small', 'large' => 'Large', 'xlarge' => 'Very large']],
            'text_size' => ['type' => 'select', 'label' => 'Text size', 'options' => ['normal' => 'Normal', 'small' => 'Small', 'large' => 'Large', 'xlarge' => 'Very large']],
            'align' => ['type' => 'select', 'label' => 'Alignment', 'options' => ['auto' => 'As designed', 'left' => 'Left', 'center' => 'Centre', 'right' => 'Right']],
            'animate' => ['type' => 'select', 'label' => 'Animation when it comes into view', 'options' => ['none' => 'None', 'fade' => 'Fade in', 'up' => 'Slide up', 'zoom' => 'Zoom in', 'left' => 'Slide from the left', 'right' => 'Slide from the right']],
            'spacing' => ['type' => 'select', 'label' => 'Space around', 'options' => ['normal' => 'Normal', 'small' => 'Small', 'large' => 'Large']],
            'show_on' => ['type' => 'select', 'label' => 'Show on', 'options' => ['all' => 'Phones and computers', 'phone' => 'Phones only', 'computer' => 'Computers only']],
        ];
    }

    public static function exists(string $type): bool
    {
        return array_key_exists($type, self::all());
    }

    /** @return array<string, list<string>> palette group => block types */
    public static function grouped(): array
    {
        $out = array_fill_keys(array_keys(self::GROUPS), []);
        foreach (self::all() as $key => $type) {
            $out[$type['group']][] = $key;
        }

        return $out;
    }

    /** Laravel validation rules for a block's data, prefixed with $prefix (e.g. "sections.3.data"). */
    public static function rules(string $type, string $prefix): array
    {
        $rules = [];
        foreach (self::all()[$type]['fields'] ?? [] as $name => $field) {
            $rules = array_merge($rules, self::fieldRules($field, $prefix.'.'.$name, $prefix));
        }
        $rules[$prefix.'.design'] = ['nullable', 'array'];
        foreach (self::design() as $name => $field) {
            $rules = array_merge($rules, self::fieldRules($field, $prefix.'.design.'.$name, $prefix.'.design'));
        }
        $rules[$prefix.'.design.bg_image'][0] = 'required_if:'.$prefix.'.design.bg,image';

        return $rules;
    }

    /** @param array<string, mixed> $field */
    private static function fieldRules(array $field, string $key, string $parent): array
    {
        $required = ($field['required'] ?? false) ? 'required' : 'nullable';
        if (isset($field['required_if'])) {
            $required = 'required_if:'.$parent.'.'.$field['required_if'][0].','.$field['required_if'][1];
        }

        return match ($field['type']) {
            'list' => array_merge(
                [$key => ['nullable', 'array', 'max:'.($field['max_items'] ?? 20)]],
                ...array_map(fn ($sub, $subName) => self::fieldRules($sub, $key.'.*.'.$subName, $key.'.*'), $field['fields'], array_keys($field['fields']))
            ),
            'url' => [$key => [$required, 'url:https', 'max:'.($field['max'] ?? 255)]],
            'datetime' => [$key => [$required, 'date']],
            'select' => [$key => [$required, 'in:'.implode(',', array_map('strval', array_keys($field['options'])))]],
            'toggle' => [$key => ['nullable', 'boolean']],
            'color' => [$key => [$required, 'regex:'.self::COLOR_PATTERN]],
            'image' => [$key => [$required, 'string', 'max:255', 'regex:'.self::IMAGE_PATTERN]],
            'video' => [$key => [$required, 'string', 'max:255', 'regex:'.self::VIDEO_PATTERN]],
            default => [$key => [$required, 'string', 'max:'.($field['max'] ?? 1000)]],
        };
    }

    /** Empty data for a new block (lists start with one row so admins see the fields). */
    public static function defaults(string $type): array
    {
        $data = [];
        foreach (self::all()[$type]['fields'] as $name => $field) {
            $data[$name] = match ($field['type']) {
                'list' => [self::emptyRow($field['fields'])],
                default => self::fieldDefault($field),
            };
        }
        $data['design'] = self::designDefaults();

        return $data;
    }

    /** @return array<string, mixed> */
    public static function designDefaults(): array
    {
        return array_map(fn (array $f) => self::fieldDefault($f), self::design());
    }

    /** @param array<string, array<string, mixed>> $fields */
    public static function emptyRow(array $fields): array
    {
        return array_map(fn (array $f) => self::fieldDefault($f), $fields);
    }

    /** @param array<string, mixed> $field */
    private static function fieldDefault(array $field): mixed
    {
        return $field['default'] ?? match ($field['type']) {
            'select' => (string) array_key_first($field['options']),
            'toggle' => false,
            default => '',
        };
    }
}
