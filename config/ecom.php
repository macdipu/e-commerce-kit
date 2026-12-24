<?php

/*
|--------------------------------------------------------------------------
| Bazario defaults
|--------------------------------------------------------------------------
| Non-secret defaults. Business owners change most of these from the admin
| panel (Settings), which stores them in the database. Values here are only
| used until a setting is saved.
*/

return [

    // "demo" or "production". In production, mock integrations and demo data
    // are refused. See docs/DECISIONS.md D-009.
    'mode' => env('APP_MODE', 'production'),

    // Sample shop to load in demo mode: food, toys or clothing (anything else = food).
    'demo_shop' => env('DEMO_SHOP', 'food'),

    // Public demo (only with APP_MODE=demo): the admin login is shown to everyone, so risky
    // actions are refused (App\Domain\Settings\PublicDemo) and the sign-in page shows the login.
    'public_demo' => (bool) env('ECOM_PUBLIC_DEMO', false),

    // True only on a fresh copy before the web setup has finished (written by bootstrap/first-run.php).
    // Every page then goes to /setup and nothing touches the database.
    'setup' => (bool) env('ECOM_SETUP', false),

    // Shared hosting has no always-running queue worker: the scheduler (cron) works the queue instead.
    'queue_via_cron' => (bool) env('QUEUE_VIA_CRON', false),

    // Testing only: adds a second fold-out group ("Test drawer") to the admin menu, so the browser tests
    // (and a developer) can check moving between pages inside two drawers. Never set on a real shop.
    'test_menu' => (bool) env('HS_TEST_MENU', false),

    // "Support HelloSquare" link at the bottom of the admin menu (opens the project's support page in a new tab).
    // Set ECOM_SUPPORT_URL= (empty) in .env to hide it.
    'support_url' => env('ECOM_SUPPORT_URL', 'https://jahidsinha.com/cha/'),

    // URL path of the admin panel, e.g. https://shop.com/admin
    'admin_path' => trim(env('ADMIN_PATH', 'admin'), '/') ?: 'admin',

    // Language of the admin panel (the storefront uses APP_LOCALE).
    'admin_locale' => env('ADMIN_LOCALE', 'en'),

    // Filesystem disk for uploaded images ("public" = this server; "s3" for Cloudflare R2 / S3).
    'media_disk' => env('MEDIA_DISK', 'public'),

    // Largest video file a landing page accepts, in MB (sent in small pieces, so the
    // server's upload limit does not matter; this only protects the disk).
    // Largest file of a product sent online (Admin → product → How it is sold).
    'product_file_max_mb' => (int) env('PRODUCT_FILE_MAX_MB', 200),

    'landing_video_max_mb' => (int) env('LANDING_VIDEO_MAX_MB', 50),

    // License attribution (NOTICE: AGPL-3.0 section 7(b) term). Placement can be changed in
    // Settings ("footer" or "about"); the credit itself cannot be disabled.
    'attribution' => [
        'text' => 'Powered by HelloSquare',
        'author' => 'Jahid Ibna Sinha',
        'url' => 'https://github.com/Jahid15/hellosquare',
        // Who changed this copy: an extra line above the credit, never instead of it. Empty = no line.
        'customised_by' => 'Bazario, customised by Md. Asad Chowdhury Dipu',
    ],

    // Add-ons (docs/ADDONS.md): folders searched for add-ons, and add-ons switched off (slugs).
    'addons' => [
        'paths' => [base_path('addons'), storage_path('app/addons')],
        'disabled' => array_values(array_filter(array_map('trim', explode(',', (string) env('ECOM_ADDONS_DISABLED', ''))))),
    ],

    // In-app updates (Admin → System → Updates). Releases come from the official repository;
    // forks may point this at their own. The token is only needed while that repository is private.
    'updates' => [
        'repo' => env('ECOM_UPDATE_REPO', 'macdipu/GhorerBazar'),
        'token' => env('ECOM_UPDATE_TOKEN'),
    ],

    // Default business profile, used until the owner saves Admin → Settings → Business.
    // Deliberately empty: every shop enters its own details (demo data fills them in demo mode).
    'business' => [
        'name' => env('APP_NAME', 'My Shop'),
        'site_name' => env('APP_NAME', 'My Shop'),
        'tagline' => '',
        'phone' => '',
        'whatsapp' => '',
        'email' => '',
        'address' => '',
        'currency' => 'BDT',
        'currency_symbol' => '৳',
        'primary_color' => '#0d5652',
        'accent_color' => '#f2852a',
        'facebook_url' => '',
        'instagram_url' => '',
        'youtube_url' => '',
        'tiktok_url' => '',
        'attribution_placement' => 'footer',
        // Printed on invoices. Empty invoice name = the business name.
        'invoice_name' => '',
        'bin' => '',
        'invoice_footer' => '',
    ],

    // Storefront texts (editable in Admin → Settings → Storefront).
    'storefront' => [
        'announcement' => '',
        'hero_title' => '',
        'hero_subtitle' => '',
        'hero_cta' => '',
        'hero_image_path' => null,
        'show_whatsapp_button' => true,
        'show_search' => true,
        // Home page sections (switch each off in Settings → Storefront).
        'home_slider' => true,
        'home_categories' => true,
        'home_best_sellers' => true,
        'home_category_rows' => true,
        'home_all_products' => true,
        'home_reviews' => true,
        // Product cards
        'cards_per_row' => 4,             // desktop: 3, 4 or 5
        'image_shape' => 'square',        // square | portrait
        'quick_add' => 'always',          // always | hide
        'show_discount_badge' => true,
        'show_stock_left' => false,       // "Only 3 left" when stock is at or under the product's low-stock alert
    ],

    // Shop open / coming soon and search engines (Settings → Website & domain).
    'shop' => [
        'open' => true,
        'closed_message' => '',
    ],
    'seo' => [
        'home_title' => '',
        'home_description' => '',
        'allow_indexing' => true,
    ],

    // Delivery defaults in poisha (Phase 4 adds full delivery zones).
    'delivery' => [
        'inside_dhaka_charge' => 7000,
        'outside_dhaka_charge' => 13000,
        'inside_dhaka_days' => '1–2',
        'outside_dhaka_days' => '2–4',
    ],

    // Checkout form (editable in Admin → Settings → Checkout).
    'checkout' => [
        'require_district' => true,
        'require_thana' => false,
        'show_email' => true,
        'show_billing_address' => true,
        'min_order_amount' => 0,          // poisha
        'terms_text' => null,
        'show_note' => true,
        'gift_wrap' => false,
        'gift_price' => 0,                // poisha, once per order
        'free_delivery_over' => 0,        // poisha; 0 = off. Whole shop, on top of each area's own limit.
    ],

    // Orders
    'orders' => [
        'number_prefix' => env('ORDER_NUMBER_PREFIX', 'HS'),
    ],

    // Values from .env that override settings saved in the admin panel.
    // Format: 'group.key' => env('ENV_VAR'). Integrations add their keys here.
    'overrides' => [
        'business.name' => env('BUSINESS_NAME'),
        'sms.bulksmsbd_api_key' => env('BULKSMSBD_API_KEY'),
        'sms.bulksmsbd_sender_id' => env('BULKSMSBD_SENDER_ID'),
        'payments.bkash_base_url' => env('BKASH_BASE_URL'),
        'payments.bkash_username' => env('BKASH_USERNAME'),
        'payments.bkash_password' => env('BKASH_PASSWORD'),
        'payments.bkash_app_key' => env('BKASH_APP_KEY'),
        'payments.bkash_app_secret' => env('BKASH_APP_SECRET'),
        'payments.sslcommerz_store_id' => env('SSLCOMMERZ_STORE_ID'),
        'payments.sslcommerz_store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        'payments.aamarpay_store_id' => env('AAMARPAY_STORE_ID'),
        'payments.aamarpay_signature_key' => env('AAMARPAY_SIGNATURE_KEY'),
        'couriers.steadfast_api_key' => env('STEADFAST_API_KEY'),
        'couriers.steadfast_secret_key' => env('STEADFAST_SECRET_KEY'),
        'couriers.steadfast_webhook_token' => env('STEADFAST_WEBHOOK_TOKEN'),
        'couriers.pathao_client_id' => env('PATHAO_CLIENT_ID'),
        'couriers.pathao_client_secret' => env('PATHAO_CLIENT_SECRET'),
        'couriers.pathao_username' => env('PATHAO_USERNAME'),
        'couriers.pathao_password' => env('PATHAO_PASSWORD'),
        'couriers.pathao_store_id' => env('PATHAO_STORE_ID'),
        'tracking.meta_pixel_id' => env('META_PIXEL_ID'),
        'tracking.meta_capi_token' => env('META_CAPI_TOKEN'),
        'tracking.meta_test_code' => env('META_TEST_EVENT_CODE'),
        'tracking.ga4_measurement_id' => env('GA4_MEASUREMENT_ID'),
        'tracking.ga4_api_secret' => env('GA4_API_SECRET'),
        'tracking.gtm_id' => env('GTM_ID'),
        'tracking.gads_conversion_id' => env('GOOGLE_ADS_CONVERSION_ID'),
        'tracking.gads_purchase_label' => env('GOOGLE_ADS_PURCHASE_LABEL'),
        'tracking.tiktok_pixel_id' => env('TIKTOK_PIXEL_ID'),
        'tracking.tiktok_access_token' => env('TIKTOK_ACCESS_TOKEN'),
        'tracking.tiktok_test_code' => env('TIKTOK_TEST_EVENT_CODE'),
        'tracking.clarity_id' => env('CLARITY_PROJECT_ID'),
        'ecomdrive.business_id' => env('ECOMDRIVE_BUSINESS_ID'),
        'ecomdrive.api_key' => env('ECOMDRIVE_API_KEY'),
        'ecomdrive.webhook_secret' => env('ECOMDRIVE_WEBHOOK_SECRET'),
        'ecomdrive.base_url' => env('ECOMDRIVE_BASE_URL'),
        'ai.provider' => env('AI_PROVIDER'),
        'ai.api_key' => env('AI_API_KEY'),
        'ai.model' => env('AI_MODEL'),
        'ai.base_url' => env('AI_BASE_URL'),
    ],

    // Data retention (days). Personal data in incomplete checkouts is deleted
    // automatically after this many days (ecom:prune, runs daily).
    'retention' => [
        'incomplete_checkouts_days' => 90,
        'risk_assessments_days' => 365,
        'sms_log_days' => 180,
    ],

    // Cache lifetime for settings (seconds). Settings are also flushed on save.
    'settings_cache_ttl' => 86400,
];
