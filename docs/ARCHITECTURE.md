# Architecture

> Status: **Proposed (Phase 1)** — written 2026-12-01. Update this file whenever the architecture changes.
> Plain-English summaries are given in *italics* under each technical section.

## 1. Final technology stack

All versions were checked against Packagist / npm / MariaDB on 2026-12-01.

| Layer | Choice | Version | Why |
|---|---|---|---|
| Language | PHP | 8.3 minimum, **8.4 recommended** (Debian 13 default) | Laravel 13 requires ^8.3 |
| Framework | Laravel | 13.44 | Mature, huge community, AI tools know it well |
| Server-rendered UI | Blade | (Laravel) | Fast first paint, SEO friendly, no Node in production |
| Dynamic UI | Livewire | 4.4 | Cart, checkout, admin tables without writing an API + SPA |
| Small JS | Alpine.js | 3.x (bundled with Livewire 4) | Dropdowns, sliders, modals |
| CSS | Tailwind CSS | 4.3 (`@tailwindcss/vite`) | Design tokens; tiny purged CSS |
| Build | Vite | 8.x + laravel-vite-plugin 3 | Builds assets **in CI / locally only** |
| Database | MariaDB | **11.8 LTS** (Debian 13 package, supported to 2028) | Low RAM, FULLTEXT search, JSON columns |
| Web server | Nginx + PHP-FPM | distro packages | Lowest memory per request |
| Auth (staff) | Laravel Fortify (headless) | 1.44 | Login, password reset, 2FA, rate limits; our own Blade views |
| Auth (customers) | Phone + OTP (custom guard) | — | BD customers rarely use email |
| Roles/permissions | spatie/laravel-permission | 8.5 | Granular, DB-driven permissions |
| Images | intervention/image (GD driver) | 4.x | Resize + WebP at upload time |
| PDF invoices | Browser print CSS first; dompdf optional | — | dompdf is memory heavy; printable HTML invoice is enough initially |
| Tests | Pest | **4.7** (not 5) | Pest 5 requires PHP 8.4; Pest 4 supports 8.3 **and** 8.4 |
| Browser tests | Playwright | 1.65 | Runs in CI / dev only |
| Static analysis | Larastan + Pint | 3.15 / 1.32 | Catch bugs, consistent style |
| Queue / cache / session | Laravel **database** drivers | — | No Redis needed on 1 GB RAM |
| CI | GitHub Actions | — | Tests on MariaDB service, build assets, `composer audit`, `npm audit` |

**Deliberately NOT used:** Docker in production, Redis, Elasticsearch/Meilisearch, Node SSR, Inertia/React/Vue SPA, Filament (heavy admin, opinionated, and harder for beginners to restyle), microservices, Kubernetes.

*In plain words: one Laravel application, one database, one web server. Everything else is optional and can be switched on later by changing settings, not code.*

## 2. Architecture diagram

```
                     Customers (mobile, 3G/4G)
                                   │ HTTPS
                     ┌─────────────▼──────────────┐
                     │  Cloudflare (free plan)    │  DNS, SSL, CDN for /build /storage,
                     │  WAF basics, Bot Fight     │  DDoS protection, optional Zaraz
                     └─────────────┬──────────────┘
                                   │ HTTPS (Full-strict, origin cert)
 ┌─────────────────────────────────▼──────────────────────────────────────┐
 │ VPS 2 vCPU / 1 GB RAM / Debian 13 (Jakarta)                             │
 │                                                                          │
 │  Nginx ──► PHP-FPM (pm=ondemand, max 6 children)                         │
 │              │                                                           │
 │              ▼                                                           │
 │   ┌─────────────────────── Laravel modular monolith ───────────────────┐ │
 │   │  Storefront (Blade+Livewire)   Admin (Blade+Livewire)   Webhooks   │ │
 │   │  ───────────────────────────────────────────────────────────────── │ │
 │   │  Domain modules: Catalog · Cart · Checkout · Orders · Customers     │ │
 │   │  Promotions · Landing · Fraud · Shipping · Payments · Messaging     │ │
 │   │  Tracking · Content · Reviews · Recommendations · Settings · Access│ │
 │   │  ───────────────────────────────────────────────────────────────── │ │
 │   │  Driver managers (swap by setting, each has a MOCK driver):         │ │
 │   │   Payment: cod, bkash, sslcommerz, aamarpay, manual(+nagad)         │ │
 │   │   Courier: steadfast, pathao, carrybee*, (redx…)                    │ │
 │   │   SMS: any (HTTP)  Tracking: meta, ga4, tiktok, gads   LLM: any     │ │
 │   └──────────────┬─────────────────────────────┬───────────────────────┘ │
 │                  │                             │                         │
 │          MariaDB 11.8 (≈200 MB)       1 queue worker (systemd,           │
 │          data + jobs + cache +        --memory=128, restarts hourly)     │
 │          sessions                     + cron: schedule:run every minute  │
 │                                                                          │
 │  storage/app/public (images)  ← can move to Cloudflare R2 / S3 later     │
 └──────────────────────────────────────────────────────────────────────────┘
          │ outbound HTTPS only (allow-listed hosts, timeouts, retries)
          ▼
  bKash · SSLCommerz · aamarPay · Steadfast · Pathao · Carrybee · SMS providers
  Meta CAPI · GA4 Measurement Protocol · TikTok Events API · LLM provider
```

## 3. Key architectural principles

1. **Modular monolith.** Code is grouped by business area in `app/Domain/<Module>`. Modules talk through public *Actions* / *Services* and Laravel events — not by reaching into each other's tables.
2. **Drivers behind interfaces.** Payments, couriers, SMS, tracking and AI each have a PHP interface (`Contracts\…`) and one class per provider, resolved by a Laravel `Manager`. Adding a provider = adding one class + one config entry.
3. **Mock drivers for demo mode, refused in production.** `APP_MODE=demo|production`. In production the container throws on boot if any mock driver is selected, demo seeders refuse to run, and the seeded demo admin password is rejected.
4. **Never trust the browser.** Prices, discounts, delivery charge, stock and totals are always recomputed on the server from the database. Payment success only ever comes from server-to-server verification.
5. **Idempotency everywhere money or messages move.** Unique checkout tokens, unique gateway transaction IDs, unique SMS dedupe keys, unique tracking event IDs, conditional (`WHERE status = …`) updates, row locks in transactions.
6. **Money is stored as integers in poisha** (1 BDT = 100 poisha) in `BIGINT UNSIGNED`. Never floats.
7. **Settings in the database, secrets encrypted.** Business settings live in a `settings` table editable from the admin panel and are cached. Secret values (API keys) are stored with Laravel's `encrypted` cast (AES-256 using `APP_KEY`). Any value can be overridden by an environment variable, which always wins — useful for people who prefer `.env`. *If you lose `APP_KEY`, saved secrets cannot be decrypted — the backup guide covers this.*
8. **Background work is light.** Non-critical tasks (SMS, tracking events, courier sync, image variants) go to the database queue, processed by a single memory-limited worker. Scheduled tasks run from one cron line.
9. **Portable.** No VPS-specific code. Storage, cache, queue and session drivers can be switched to S3/R2/Redis by `.env` only.
10. **Add-ons plug in; the core never checks for them.** Optional features live in add-on folders (`addons/`, `storage/app/addons/`) and register through `App\Addons\Hooks`: permissions, sidebar items, view slots in core pages, landing templates, print designs (docs/ADDONS.md). Free and paid (Pro) add-ons use the same mechanism, so a feature moves between them by moving its folder (D-062).

## 4. Application folder structure

```
app/
  Domain/
    Access/          roles, permissions, audit log, staff users
    Catalog/         products, variants, categories, tags, images, inventory
    Cart/            cart, cart items, pricing engine
    Checkout/        checkout sessions (incomplete checkouts), OTP, place-order action
    Orders/          orders, items, status machine, history, notes, invoices, bulk ops
    Customers/       customers, addresses, phone normalisation
    Promotions/      coupons, bundle/package offers, discount calculator
    Landing/         landing pages, sections, section types registry
    Fraud/           risk engine, rules, courier history cache, blocklist
    Shipping/        delivery zones & charges, BD locations, shipments, courier drivers
      Contracts/CourierProvider.php
      Drivers/{Steadfast,Pathao,Carrybee,Mock}…
    Payments/        payment attempts, callbacks, gateway drivers
      Contracts/PaymentGateway.php
      Drivers/{Cod,Bkash,SslCommerz,AamarPay,Manual,Mock}…
    Messaging/       SMS templates, SMS log, SMS and email accounts (owner's list), SMS gateways (HTTP, Log/Mock)
    Tracking/        event builder, outbox, platform drivers (Meta, GA4, TikTok…)
    Content/         CMS pages, FAQs, banners, menus, SEO meta
    Reviews/         reviews, review images, moderation
    Recommendations/ optional AI provider interface + rule-based fallback
    Settings/        settings repository, business profile, mode guard
    Support/         Money, Phone, helpers shared by modules
  Http/
    Controllers/{Storefront,Admin,Webhooks}
    Middleware/      security headers, admin access, locale, tracking cookies
    Requests/        form request validation
  Livewire/{Storefront,Admin}
  Policies/
  Providers/
config/ecom.php     non-secret defaults (all overridable from admin settings)
database/{migrations,seeders/{Demo,Production},factories}
resources/
  views/{storefront,admin,landing/sections,emails,components}
  css/app.css (Tailwind tokens)   js/app.js
  lang/{en,bn}
routes/{web.php,admin.php,webhooks.php,console.php}
tests/{Unit,Feature,Browser(Playwright)}
deploy/              nginx, php-fpm, mariadb, systemd, logrotate templates + scripts
scripts/             install.sh, deploy.sh, doctor.sh (beginner friendly, explain errors)
docs/                all documentation (see docs/README.md)
```

## 5. Database schema (proposal)

Conventions: `id BIGINT UNSIGNED` PKs, `created_at/updated_at`, soft deletes only where "archive/restore" is a feature, money in poisha (`*_amount`, `price`), phones stored normalised as `01XXXXXXXXX` (11 digits) plus indexed.

### Access & settings
| Table | Key columns |
|---|---|
| `users` (staff) | name, email unique, phone, password, two_factor_*, is_active, last_login_at |
| `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | Spatie tables |
| `audit_logs` | user_id, action, auditable_type/id, old json, new json, ip, user_agent, created_at |
| `settings` | group, key (unique group+key), value json, is_secret (value encrypted) |

### Catalog
| Table | Key columns |
|---|---|
| `categories` | parent_id, name, slug unique, image, position, is_active, seo_title, seo_description |
| `products` | type (`simple`,`variable`,`bundle`), name, slug unique, sku unique null, short_description, description (sanitised HTML), price, compare_at_price, cost_price null, track_stock, stock, low_stock_threshold, status (`draft`,`active`,`archived`), is_featured, weight_grams, seo_*, published_at, deleted_at, FULLTEXT(name, short_description) |
| `category_product` | category_id, product_id |
| `tags`, `product_tag` | |
| `product_images` | product_id, path, alt, position, variants json (generated sizes), width, height |
| `product_options` | product_id, name (e.g. "Weight"), position |
| `product_option_values` | option_id, value (e.g. "5 Ltr"), position |
| `product_variants` | product_id, sku unique, title, price, compare_at_price, stock, image_id, is_active, position |
| `product_variant_option_value` | variant_id, option_value_id |
| `bundle_items` (fixed bundles) | bundle_product_id, component_product_id, component_variant_id null, quantity |
| `inventory_movements` | product_id, variant_id null, change (+/-), reason (`order`,`cancel`,`return`,`manual`,`restock`), reference_type/id, user_id, balance_after |

### Customers & locations
| Table | Key columns |
|---|---|
| `customers` | phone unique, name, email null, password null, phone_verified_at, is_blocked, notes, total_orders, delivered_orders, returned_orders (counters for fast risk checks) |
| `customer_addresses` | customer_id, name, phone, address, division_id, district_id, thana_id, is_default |
| `divisions`, `districts`, `thanas` | name_en, name_bn, parent FK, is_active, delivery_zone_id null |
| `delivery_zones` | name (Inside Dhaka / Dhaka Suburbs / Outside Dhaka), charge, free_over_amount null, estimated_days |

### Cart & checkout
| Table | Key columns |
|---|---|
| `carts` | token unique (cookie), customer_id null, coupon_code null, expires_at |
| `cart_items` | cart_id, product_id, variant_id null, quantity, landing_page_id null, offer_key null |
| `checkout_sessions` (incomplete checkouts) | uuid, phone, name, address json, items json, subtotal, status (`started`,`otp_pending`,`converted`,`abandoned`,`blocked`), risk_score, risk_decision, verified_at, order_id null, ip, user_agent, utm json, expires_at — **never an order, never a Purchase event** |
| `otp_codes` | phone, purpose, code_hash, attempts, expires_at, consumed_at |

### Orders
| Table | Key columns |
|---|---|
| `orders` | order_number unique (non-sequential, e.g. `HS-7K3M9Q2X`), tracking_key (random secret), customer_id, checkout_token unique (prevents double submit), status, payment_status (`unpaid`,`partial`,`paid`,`refunded`), payment_method, subtotal, discount_amount, delivery_charge, total, paid_amount, coupon_code, shipping name/phone/address/district/thana, billing json null, customer_note, source (`web`,`landing`,`admin`,`phone`), landing_page_id, assigned_to (user), confirmation_attempts, risk_score, tracking_ctx json (fbp, fbc, ttclid, ga client id, ip, ua — for server-side events), placed_at |
| `order_items` | order_id, product_id, variant_id, sku, name snapshot, unit_price, quantity, line_discount, line_total, bundle_parent_id null |
| `order_status_histories` | order_id, from, to, user_id null, note, created_at |
| `order_notes` | order_id, user_id, body, is_customer_visible |

Order statuses: `pending` → `confirmed` → `processing` → `ready_to_ship` → `shipped` → `delivered`, plus `on_hold` (no answer / needs review), `cancelled`, `failed_delivery`, `returned`. Allowed transitions are defined in one state machine class; stock is restored on cancel/return.

### Payments
| Table | Key columns |
|---|---|
| `payments` | order_id, gateway, attempt_uuid unique (our transaction ID sent to the gateway), gateway_payment_id unique null, gateway_trx_id null, purpose (`full`,`delivery_charge`,`partial`), amount, currency, status (`initiated`,`pending`,`succeeded`,`failed`,`cancelled`,`unknown`,`refunded`), verified_at, raw_response json (secrets stripped) |
| `payment_events` | payment_id null, gateway, event_key unique (replay protection), payload json, signature_valid, processed_at |
| `refunds` | payment_id, amount, status, gateway_refund_id, user_id |

### Shipping / couriers
| Table | Key columns |
|---|---|
| `shipments` | order_id, courier, consignment_id unique null, tracking_code, status, delivery_charge, cod_amount, booked_at, delivered_at, last_synced_at, raw json |
| `shipment_events` | shipment_id, status, message, occurred_at, source (`webhook`,`poll`,`manual`) |

### Fraud
| Table | Key columns |
|---|---|
| `risk_assessments` | phone, checkout_session_id/order_id, score, decision, reasons json, sources json, created_at |
| `courier_history_cache` | phone, courier, total, delivered, returned, cancelled, raw json, fetched_at (TTL e.g. 7 days; respects API quotas) |
| `blocklist` | type (`phone`,`ip`), value, reason, expires_at, user_id |

### Promotions & landing pages
| Table | Key columns |
|---|---|
| `coupons` | code unique, type (`fixed`,`percent`,`free_delivery`), value, min_subtotal, max_discount, starts_at, ends_at, usage_limit, per_phone_limit, applies_to json (products/categories/landing pages), is_active |
| `coupon_redemptions` | coupon_id, order_id, phone |
| `landing_pages` | slug unique, title, template, status, seo_*, offer json (tiers, free delivery, coupon), starts_at, ends_at, views |
| `landing_page_sections` | landing_page_id, type (`hero`,`products`,`gallery`,`video`,`reviews`,`features`,`pricing`,`countdown`,`faq`,`order_form`,`cta`,`rich_text`), position, data json (validated per type), is_visible |
| `landing_page_products` | landing_page_id, product_id, variant_id null, default_quantity, offer_price null, position, is_preselected |
| `promotions` (dynamic bundles / package discounts) | name, rule json (e.g. "any 2 of [A,B,C] → 10% off", "A+B → ৳1,200"), starts_at, ends_at, priority, is_active |

### Messaging, tracking, content, reviews, AI
| Table | Key columns |
|---|---|
| `sms_templates` | event (`order_placed`,`order_confirmed`,`shipped`…), locale, body, is_enabled |
| `sms_messages` | phone, template_event, body, dedupe_key unique, status, provider_response json, attempts, sent_at |
| `tracking_events` (outbox) | event_id, platform, event_name, payload json, status, attempts, sent_at, response json |
| `pages` | slug unique, title, body (sanitised HTML), is_published, show_in_footer, position, seo_* |
| `faqs`, `banners`, `menus`, `menu_items` | homepage + footer content |
| `reviews` | product_id, customer_id null, order_id null, name, rating, body, status (`pending`,`approved`,`rejected`), is_demo (shown with "Sample review" badge, blocked from production), is_verified_purchase |
| `review_images` | review_id, path |
| `ai_recommendation_logs` | question, product_ids json, provider, tokens, latency_ms (no personal data) |
| `jobs`, `failed_jobs`, `job_batches`, `cache`, `sessions` | Laravel defaults |

## 6. Security architecture (summary — full checklist in `docs/SECURITY_CHECKLIST.md`)

- Admin lives under a configurable path (`/admin` by default), every route behind `auth` + `can:` permission middleware **and** policies; Livewire actions re-check authorization.
- "Cannot grant what you don't have": permission-assignment service checks the acting user holds every permission being granted; only Super Admin can edit Super Admin.
- Customer order lookup needs order number **and** phone (and OTP if configured); rate limited; order numbers are random, not sequential.
- Rich text is sanitised on save (allow-list) and escaped on output by default.
- Uploads: images only, MIME + extension + re-encoding through GD (strips payloads), random filenames, size limits, stored outside executable paths.
- Webhooks: signature/secret verification, replay protection via `payment_events.event_key`, server-side re-verification with the gateway.
- Outbound HTTP only to configured provider hosts (prevents SSRF via settings), with timeouts.
- Rate limiting on login, OTP send/verify, checkout, order tracking, review submit.
- Security headers (CSP, HSTS via Cloudflare, X-Frame-Options, Referrer-Policy) via middleware.
- Secrets never in Git; `.env.example` contains placeholders only; CI runs `composer audit` + `npm audit`.

## 7. Performance budget for 1 GB RAM

| Component | Budget |
|---|---|
| Debian base + sshd + cron | ~120 MB |
| Nginx | ~15 MB |
| MariaDB (buffer pool 128 MB, max_connections 30, performance_schema off) | ~200–250 MB |
| PHP-FPM: `pm=ondemand`, `max_children=6`, ~45 MB each | ~270 MB peak |
| Queue worker (`--memory=128`) | ~60–128 MB |
| OPcache shared memory | 64–96 MB |
| **Headroom** | ~150 MB + 1–2 GB swap (safety only) |

Targets: TTFB < 300 ms from Dhaka for cached/static pages, < 600 ms for dynamic pages; product listing ≤ 10 queries; storefront CSS < 30 KB gzip, JS < 60 KB gzip.

Main levers: OPcache + `php artisan optimize`, eager loading, indexes, cached settings/menus/categories, pre-generated WebP images, Cloudflare caching of `/build/*` and `/storage/*`.

## 8. Upgrade path

1. **More traffic:** 2 GB RAM VPS → raise PHP-FPM children and MariaDB buffer pool (settings only).
2. **Faster sessions/cache/queue:** install Redis, set `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis`.
3. **Images:** `FILESYSTEM_DISK=r2` (Cloudflare R2, S3-compatible) — no code change.
4. **Database:** point `DB_HOST` to a managed MariaDB/MySQL.
5. **Workers:** dedicated worker VPS running `queue:work`.
6. **Multiple app servers:** shared Redis + shared object storage + load balancer; the app is stateless once 2–4 are done.
7. **Search:** add Meilisearch/Typesense via Laravel Scout only when FULLTEXT becomes insufficient (≈50k+ products).
