# Architecture Decision Log

Format: **ID — Decision** (date, status). Context → Decision → Consequence. Newest at the bottom.

**D-001 — Laravel 13 modular monolith** (2026-12-01, accepted)
1 GB RAM rules out microservices/containers. One Laravel app with `app/Domain/<Module>` folders keeps code organised without runtime cost.

**D-002 — Pest 4 instead of Pest 5** (2026-12-01, accepted)
Pest 5.3 requires PHP ^8.4. Many beginners will have PHP 8.3 (Debian 12 + Sury, Windows winget, Laragon). Pest 4.7 supports PHP 8.3 and 8.4, so contributors on either version can run tests. Revisit when PHP 8.3 is EOL for active support.

**D-003 — MariaDB 11.8 LTS** (2026-12-01, accepted)
It is the Debian 13 package (zero extra repos for beginners), LTS until 2028, low memory. Code stays MySQL 8 compatible (no MariaDB-only SQL).

**D-004 — Database drivers for queue, cache, session** (2026-12-01, accepted)
No Redis on 1 GB RAM. Upgrade by changing `.env` only. Consequence: no cache tags — we use versioned cache keys instead.

**D-005 — Fortify (headless) + own Blade views for staff auth; phone OTP for customers** (2026-12-01, accepted)
Starter kits (Breeze/Livewire kit) add Flux/Volt and opinionated UI. Fortify gives secure login, password reset, 2FA and throttling with our own design. Customers authenticate by phone + OTP because BD shoppers rarely use email.

**D-006 — No Filament / no admin framework** (2026-12-01, accepted)
Filament is heavy, changes fast between majors, and is hard for beginners to restyle. A small set of our own Livewire admin components (table, form, modal) keeps memory and complexity low.

**D-007 — Money as integer poisha** (2026-12-01, accepted)
Avoid float rounding. `Money` helper formats `৳1,250`.

**D-008 — Settings in DB, secrets encrypted with APP_KEY, env overrides** (2026-12-01, accepted)
Beginners must configure payment/courier/SMS/tracking from the admin panel (brief §16), while the brief also asks for keys in environment variables. Both are supported: env value wins if set; otherwise the encrypted DB value. Secrets are never sent to the browser and are masked in the UI. Risk: losing `APP_KEY` makes stored secrets unreadable → documented in backup guide.

**D-009 — Driver/Manager pattern with Mock drivers; production guard** (2026-12-01, accepted)
Every external integration has a contract and a Mock driver. `APP_MODE=production` refuses mock drivers and demo data at boot.

**D-010 — Payment success only from server-side verification** (2026-12-01, accepted)
Callbacks are treated as a lookup key only. See `docs/research/payments.md` §Implications.

**D-011 — Server-side tracking via own queued outbox; Zaraz optional** (2026-12-01, accepted)
Zaraz free tier = 1M events/month and its Meta/TikTok tools are server-only (no browser pixel), Google Ads not in its e-commerce mapping. Our own outbox keeps the merchant in control and works without Cloudflare. GA4 `purchase`/`refund` sent server-side only (GA4 does not dedupe browser vs MP). See `docs/research/tracking.md`.

**D-012 — Fraud data only from official APIs** (2026-12-01, accepted)
Only Steadfast offers an official fraud-score API (`/api/v1/fraud_check/score/{phone}`, quota-limited → cached per phone). Pathao/Carrybee/RedX have none; packages that log into merchant dashboards are scraping and are not used. Our own order history is the primary signal.

**D-013 — Order numbers are random, lookup needs phone** (2026-12-01, accepted)
Prevents enumeration/IDOR on the public tracking page.

**D-014 — Images processed at upload (GD → WebP), no on-the-fly resizing** (2026-12-01, accepted)
Keeps request memory predictable on 1 GB RAM. Imagick not required.

**D-015 — Additions beyond the original brief** (2026-12-01, accepted by owner)
From the feature research on common Bangladeshi shop workflows: Nagad + manual "Send Money + Trx ID" payment, confirmation-call workflow (`on_hold`, attempts, assignment), admin "create order by phone", BD division/district/thana data, Bangla/English UI, campaign scheduler with countdown, product feed for catalog ads, sticky mobile order bar + floating WhatsApp/call.

**D-016 — Name "e-commerce-kit" and "MIT with Attribution" license** (2026-12-01, accepted by owner; licence part replaced by D-061)
Owner wants anyone to use, modify and sell the software, with one light condition: a visible credit to HelloSquare and its author in the footer, About page or similar. Implemented as MIT + an attribution clause (custom license — not OSI-approved, GitHub shows it as "Other"). The storefront ships with a small footer credit; admins may move it (footer / About page) but the UI offers no switch to remove it.

**D-017 — Passkeys off; staff auth = email + password + optional TOTP 2FA** (2026-12-01, accepted)
Fortify 1.44 ships passkeys (WebAuthn). Disabled for now to keep the first release simple for beginners; can be enabled later by restoring the migration and feature flag. Admin routes, including Fortify's, live under `ADMIN_PATH` (default `/admin`). Public registration is disabled.

**D-018 — Trusted proxies default to Cloudflare IP ranges** (2026-12-01, accepted)
`config/trustedproxy.php` trusts only Cloudflare's published ranges (plus localhost). Behind Cloudflare, `request()->ip()` is the visitor; without Cloudflare nobody can spoof `X-Forwarded-For` to bypass rate limits. Never `*`.

**D-019 — Custom roles allowed; built-in roles cannot be deleted** (2026-12-01, accepted)
The six roles from the brief are seeded from `App\Domain\Access\Role`; Super Admins (or anyone holding `permissions.manage`) can create extra roles. All grants go through `AccessManager` (no-escalation rules). Permission catalogue lives in `App\Domain\Access\Permission` and is synced on install/seed (`ecom:sync-permissions`).

**D-020 — Class-based Livewire components (not single-file)** (2026-12-01, accepted)
Livewire 4 defaults to single-file components. We use classes in `app/Livewire` + views in `resources/views/livewire` because they are easier to unit test, statically analyse, and for AI agents to navigate.

**D-021 — Cache only plain data, never Eloquent models** (2026-12-02, accepted)
Laravel 13 ships `cache.serializable_classes = false`, which refuses to unserialize objects from the cache (prevents PHP object-injection if the cache store is ever tampered with). We cache arrays only (settings rows, nav categories).

**D-022 — Product stock is denormalised; variants are the source of truth** (2026-12-02, accepted)
For variable products `products.price` = cheapest active variant and `products.stock` = sum of variant stock, kept in sync by `SaveProduct`/`InventoryService`, so listings sort/filter with one indexed query. Fixed bundles default to "components" stock mode (availability = min(component stock ÷ qty)).

**D-023 — Storefront language: Bangla UI by default, English admin** (2026-12-02, accepted)
Storefront strings use `__()` with `lang/bn.json`; `APP_LOCALE=bn`. Admin panel stays English for now (staff tooling; translation can be added later). Product content is entered in whatever language the merchant prefers.

**D-024 — Orders are guarded models created only by PlaceOrder** (2026-12-02, accepted)
`Order`, `OrderItem`, `OrderStatusHistory`, `CheckoutSession` use `$guarded = ['*']`; only domain actions set fields with `forceFill`. Status changes only through `OrderStatusService` (transition table in `OrderStatus`).

**D-025 — Admin panel in English, storefront in APP_LOCALE** (2026-12-02, accepted)
`UseAdminLocale` middleware (also Livewire persistent middleware) sets `ADMIN_LOCALE` (default `en`) for admin pages. Tests run with `APP_LOCALE=en` for deterministic messages.

**D-026 — Invoices are printable HTML, not server-generated PDF** (2026-12-02, accepted)
dompdf needs 50–150 MB per document; browser "Save as PDF" costs the server nothing.

**D-027 — One PricingEngine for every total** (2026-12-03, accepted)
Cart, checkout, landing order form and PlaceOrder call `PricingEngine::quote()`. Order: bundle offers (combo, then best tier) → coupon on the remainder → delivery. Explicitly entered invalid coupons block the order (customer would otherwise be surprised); auto-applied landing coupons fail silently.

**D-028 — Landing sections are data, not code** (2026-12-03, accepted)
Sections are JSON validated against `SectionTypes` (no arbitrary HTML except sanitised rich text). A drag-and-drop visual editor can be added later on top of the same data model.

**D-029 — Gentle per-IP limits because of carrier-grade NAT** (2026-12-04, accepted)
Bangladeshi mobile operators put many subscribers behind shared public IPs. Per-IP limits are therefore generous (checkout 30/min per IP; fraud "same IP" signal only after 15 orders/hour) and per-phone limits do the real work (OTP 3 per 10 min per phone, velocity 3 orders/24h per phone).

**D-030 — Fraud decisions fall back, never dead-end** (2026-12-04, accepted)
Payment-type decisions fall back to OTP while no online gateway is enabled; OTP falls back to a confirmation call when SMS is not configured; unavailable courier data adds a small configurable score only for unknown customers. "Manual review" and "confirmation call" still create the order (on hold).

**D-031 — Online orders wait on hold until verified payment** (2026-12-06, accepted)
Orders paid online (customer's choice or required by the fraud check) are created On hold with stock reserved, then released to Pending only after server-side verification. Unpaid ones are cancelled automatically after `payments.unpaid_cancel_hours` (default 24) and the stock returns. Gateway "high risk" payments stay on hold.

**D-032 — Manual Send Money is a first-class payment method** (2026-12-06, accepted)
Most small BD shops collect advance delivery charges via personal bKash/Nagad. Customers submit TrxID + sender number; staff approve after checking their wallet. A submitted TrxID never marks an order paid by itself; TrxIDs are unique per gateway to stop reuse.

**D-033 — Tracking: browser pixels + server outbox for Purchase/Refund only** (2026-12-07, accepted)
Browser pixels send all funnel events; only Purchase (Meta CAPI, GA4 MP, TikTok Events API) and Refund (GA4) also go server-side through a `tracking_events` outbox and a queued job (retries on network/5xx). Browser and server share the event id `purchase.{order_number}`, so platforms count a sale once. A unique (platform, event_id) index makes duplicate events impossible. Purchase fires for COD orders when placed (or when confirmed — setting), for prepaid/advance orders only after verified payment, never for incomplete checkouts. Demo mode records server events as "skipped" and never loads pixels. When consent is required, nothing loads or sends without `hs_consent=granted`.

**D-034 — Browser tests use their own database** (2026-12-07, accepted)
Playwright starts its own server on port 8001 against `ecom_e2e`, wiped and re-seeded every run. Earlier runs left orders and verified phones in the dev database that changed fraud scores, making tests flaky, and running tests must never touch the developer's data.

**D-035 — Reviews are moderated; verified purchase means a delivered order** (2026-12-08, accepted)
Anyone can write a review with their phone number (not shown publicly), one per phone per product, rate limited. A review is "Verified purchase" only when a Delivered order with that phone contains the product. Every review waits for moderation unless the shop turns on auto-publishing for verified reviews, or allows reviews only from verified buyers. Ratings on cards and in search results come from approved real reviews; sample (demo) reviews are hidden and never counted in production, and `aggregateRating` is only output in production.

**D-036 — Demo shops tell search engines to stay away** (2026-12-08, accepted)
`robots.txt` is a route: `Disallow: /` in demo mode; in production it hides cart/checkout/order/search pages and lists the sitemap. The admin path is never listed (it may be secret).

**D-037 — One product feed for Meta and Google** (2026-12-08, accepted)
`/feeds/products.xml` is RSS 2.0 with `g:` fields, which both Meta Commerce Manager and Google Merchant Center accept. Item ids are `Tracking::itemId` — the same ids the pixels send — so catalog ads can match events to products. Variants are separate items grouped by `item_group_id` and link to `?variant=ID`, which preselects the variant. Sitemap and feed are cached for 1 hour.

**D-038 — Order tracking needs order number + phone** (2026-12-08, accepted)
Both must match; failures are rate limited per visitor (15/10 min) and per order number (5/10 min) so numbers cannot be guessed. Shops can also require an SMS code. The thank-you page links with the order's secret tracking key instead.

**D-039 — AI only chooses among products the database found** (2026-12-09, accepted)
The shopping assistant retrieves up to 30 candidates with MariaDB FULLTEXT/LIKE (plus best sellers when matches are few), sends only id + name + category + short text (never prices or stock) and asks for ids with a one-line reason via structured output. Ids that were not offered are dropped, duplicates removed, text stripped of HTML, and products re-read from the database. Any error, refusal, timeout or reached monthly cap falls back to the plain database matches, so the feature can never break the shop. Answers are cached 6 h per normalised question; shoppers are limited to 8 questions per 10 minutes.

**D-040 — Claude through the official SDK; other providers through the OpenAI format** (2026-12-09, accepted)
`AnthropicProvider` uses `anthropic-ai/sdk` (default model `claude-opus-5-5`, effort `low`, JSON-schema output; owners can enter another Claude model id). `OpenAiCompatibleProvider` serves OpenAI, OpenRouter, Groq, Ollama and similar with JSON mode. `MockProvider` works only in demo mode. The API key is an encrypted setting, write-only in the admin.

**D-041 — CSP: enforce structural rules, no script allow-list** (2026-12-10, accepted)
Every response sends `base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self' https:` (plus `upgrade-insecure-requests` over HTTPS). A script allow-list is not used: Google Tag Manager loads any tag the owner adds, and Livewire/Alpine need `eval`, so a list would break shops or need `unsafe-inline`/`unsafe-eval` and give false confidence. XSS defence relies on Blade escaping, the HTML sanitiser and validation (tested).

**D-042 — Nothing business-specific is built in** (2026-12-10, accepted, owner requirement)
E-Commerce Kit is shared with many shop owners. Config defaults are empty or neutral ("My Shop"); pixels, API keys, courier/payment/SMS credentials, phone numbers and texts come from the admin panel (secrets encrypted with APP_KEY) or `.env` (which wins over the panel). Demo values are written only by the demo seeder. `OwnerConfigurationTest` guards this. The only fixed brand element is the license-required "Powered by HelloSquare" credit.

**D-043 — Install from a clone of the owner's own repository** (2026-12-11, accepted)
Owners fork the repository, clone it on the server and run `scripts/install.sh` from inside it. No pre-built release archive: updates are `git` fast-forwards in `scripts/deploy.sh`, which refuses to run over hand-edited files. Node.js is installed only to build CSS/JS; nothing Node runs in production. PHP 8.4 (Debian 13 native; packages.sury.org on Debian 12), MariaDB tuned by RAM, PHP-FPM `ondemand`, OPcache with `validate_timestamps=0` (deploy reloads FPM), systemd queue worker, cron scheduler, nightly backup, ufw.

**D-044 — Storefront follows the layout Bangladeshi shoppers already know** (2026-12-01, accepted, owner requirement)
The storefront uses the shopping layout Bangladeshi shoppers already know (centred search, dark category bar,
slider + side banner, carousels, mobile bottom bar, floating cart, one-click Add To Cart / Buy now), so shoppers
arriving from mobile ads order without learning a new layout. All text, logos and photos are HelloSquare's own; demo
pictures are drawn (D-069). Colours and fonts are owner settings.

**D-045 — Courier records through the shop's own merchant login (owner's choice)** (2026-12-06, accepted by owner; updates D-012)
Only Steadfast has an official history-by-phone API. On the owner's request, after reviewing the open-source checkers
(refatbd/bd-courier-fraud-checker, AbiruzzamanMolla/Fraud-Checker-BD-Courier-Laravel, chonchol-alzaf/Courier-Fraud-Checker-BD),
Pathao, RedX, Paperfly and Carrybee can be read by signing in to the shop's OWN merchant account the way those
couriers' websites do. Off by default, each courier separately, with an "I understand" tick (not public APIs, may
change, courier terms may not allow it). Passwords encrypted; tokens encrypted in cache 50 min; answers cached
(7 days; 10 days and no E-Commerce Kit daily limit since D-046), failing courier paused 10 min (1 h on "too many"). Never blocks an order.
No logging into anyone else's account and no third-party data brokers.

**D-046 — Steadfast through the shop's merchant accounts, several accounts, 10-day records** (2026-12-06, accepted by owner; extends D-045)
Both Steadfast mobile apps (React Native v2.1.7 and the Flutter app, read from the shipped APKs) search with
`POST https://packzy.com/api/post/fraud/search` after `POST /api/login` (email + password). One answer gives the
delivery ratio, an approximate parcel count, every fraud report with the reporting merchant's note, and the
account's own daily limit (`limit`/`current`/`remaining`; measured 2026-12-06: 14 a day per account, shared with
the website; the official API key has its own 10 a day). E-Commerce Kit uses this as the Steadfast source when the
owner adds Steadfast accounts (Settings → Courier records); the owner may add several. Accounts answer in order;
every answer carries the account's own limit (e.g. 10 of 10): an account whose limit is used up (HTTP 429,
remaining 0, or used = limit) is not searched for 24 hours and the next one answers; when all rest, the official API answers if switched on. Exact counts are hidden by Steadfast,
so counts are worked out from ratio × volume (lower end of a range). Passwords encrypted; adding an account only
signs in (no check used). Courier answers are kept 10 days (shown from the database every time in that period)
and then deleted by `ecom:prune`. Because a number uses a courier check at most once in 10 days,
E-Commerce Kit has no daily limit of its own on courier checks (the old 300-a-day setting is removed); the couriers'
own limits are the only ones. The Courier check page keeps a 30-a-minute guard per staff member against a stuck
button or script.

**D-048 — Order statuses are a record, not accounting** (2026-12-06, asked by owner)
- The order statuses follow how BD shops work (call confirmation, advance payment, follow-up dates, duplicate and
  fake orders, partial delivery, returns on the way). Buttons suggest the usual next step; staff may still correct
  any status, noted in the history. No balance sheet or money adjustments: only stock moves (put back on cancel,
  duplicate, fraud and good returns; a damaged return is logged as a loss and not put back). Partial deliveries are
  recorded only; staff note which items came back.
- Orders can be edited until they go to the courier; prices of existing items stay as sold.
- Reviews need a signed-in shopper, like questions (one way to operate both).

**D-047 — Product questions, shoppers' carts and wishlists, back-in-stock alerts and pre-orders** (2026-12-06, asked by owner)
- Questions: only signed-in shoppers ask (5 an hour); answered questions are public on the product's "Questions"
  tab unless hidden; the asker sees their own while waiting (product page and "My questions" in the account) and
  gets one SMS on the first answer. Staff with "Answer product questions" answer, edit, hide or delete
  (Admin → Product questions).
- Carts and wishlists: a cart belongs to the shopper once they are signed in (also a cart filled before signing in);
  a signed-in shopper's wishlist is also saved on the server and merged across devices. Staff with "Manage
  customers" see them (Admin → Carts & wishlists, and on the customer page). Guests stay anonymous.
- Back in stock: out-of-stock products take "tell me when it is back" sign-ups (mobile number); one SMS when stock
  is added (any stock change from zero or below to above zero) or the pre-order opens.
- Pre-order per product: off / coming soon (waitlist only, no orders) / pre-order with a 50% or 100% advance.
  Landing pages have the same choice for their own orders (a page-only advance; orders may go below zero stock).
  The advance is worked out on the server (never from the browser): the order is held until the advance is paid
  through the existing payment flow (purpose `preorder`), then moves to the normal queue. Negative stock = units
  owed to pre-order customers. Pre-orders are refused when the shop has no way to take an advance.

**D-047 — Courier records only from Steadfast, Pathao and Carrybee** (2026-12-06, owner's choice; narrows D-045)
RedX's customer search now answers HTTP 400 with the same placeholder (10 parcels, 6 delivered, "Normal
Customer") for every phone, even with no phone: it gives no real record. Paperfly was never tested with a real
login. Both are removed; Courier records offers Steadfast (accounts + official API), Pathao and Carrybee. Pathao
hides counts from merchants (`show_count: false`) for most numbers and gives only a rating; E-Commerce Kit shows the
rating and never invents counts.

**D-049 — Every feature works with EcomDrive; orders can be run there instead of here** (2026-12-09, owner's choice)
Many shops run their orders in EcomDrive (a Bangladeshi order management system). E-Commerce Kit stays the website
and can hand its orders to EcomDrive, or take them back, from one settings page (Settings → EcomDrive).
- Connection behind a contract (`OrderManagementSystem`) with an EcomDrive driver and a demo driver, like couriers.
  Built from EcomDrive's own External API and "Order status webhooks" guides.
- New orders go to EcomDrive's **Web orders** queue (COD at once, online-payment orders once paid), with our numeric
  order id so a repeat never makes a second order there. Incomplete checkouts go as leads 5 minutes after the
  customer stops typing, never once the order is placed (owner can switch this off).
- **EcomDrive controls a sent order**: its signed webhook (and an hourly catch-up from its change list) moves the
  status here; staff cannot change status, edit the order or book a courier for it here (that would book a second
  parcel or count stock twice). Stock still moves here with the status (cancel/return puts it back). Payments are
  still recorded.
- **Purchase** for ad tracking waits until EcomDrive approves the order (trigger "confirmed" while connected).
- **Every product and variation has a SKU** (made automatically when left empty; one list across products and
  variations), because EcomDrive finds products by SKU.
- **Leaving is one button**: Disconnect switches off and erases the keys; every order unlocks at once and keeps its
  last status; nothing is deleted. Pause (untick Connect) keeps the keys. Joining with open orders: "Send open
  orders" sends those not yet with a courier.
- Not in v1 (phase 2): product and stock sync, so EcomDrive's stock stays the owner's job for now.
- Rule for all future work: a new order, status, stock or courier feature must keep working when EcomDrive runs the
  orders (check `OrderSync::manages()` before changing an order outside `OrderStatusService`).

**D-050 — Admin redesign follows the owner's design kit; missing features are built for real** (2026-12-12, asked by owner)
The owner supplied a full admin design (Claude Design export + handoff kit). Every admin screen now uses it
(`resources/css/admin.css`, scoped under `.hs`, light and dark), and features the design showed that E-Commerce Kit
lacked were built with backend logic, permissions and tests rather than drawn as empty UI.
- **Admin uses the design's own colours** (blue #3B59E4, orange #FE974A; owner asked for the exact design look on
  2026-12-12); the shop colour from Settings → Business drives the storefront only. Theme
  follows the device until staff pick light/dark (saved in the browser). Font: Inter (self-hosted).
- **Same permissions, nothing hidden**: the sidebar shows only what a person may open; badges and the bell come
  from one `Attention` service that counts only what that role can act on.
- **Exports are a separate permission** (`orders/products/customers/marketing/audit-log.export`), granted to
  Manager and Admin by default; every export is a CSV safe from spreadsheet formulas and is audited.
- **Trusted numbers** (Fraud check → Trust) skip the blocklist/courier-history rules but still face the
  repeat-order limit, so a trusted phone cannot be used to flood orders.
- **Per-product delivery charge** (area default / free / fixed), recomputed on the server. A fixed charge is
  not waived by "free delivery over ৳X"; that limit applies to products on the area charge.
- **"Recovered" checkout** = an order placed after the checkout was abandoned, idle 2 hours or contacted by
  staff, so normal checkouts are not counted as recoveries.
- **Staff SMS to a customer** uses the existing SMS gateway, 300 characters, 30 per staff per hour, 3 per number per
  day, audited; it needs "manage customers" (or "manage incomplete checkouts" from that page); no new permission yet.
- **Two-step can be required per staff member**; such a person is sent to My profile until it is set up.
  Roles get a description and a permission grid built from the existing granular permissions (no new model).
- **Shop closed mode** shows a 503 coming-soon page to visitors; admin, sign-in, payment callbacks, webhooks,
  order tracking and robots.txt keep working.
- **Kept as it was where the design kit differed**: couriers stay Steadfast / Pathao / Carrybee (D-047); the setup
  wizard keeps its real steps; time zone is read-only (changing it would shift every saved time); hosted DNS
  checks, per-event tracking switches, customer e-mails and an Updates "backup" switch are not built (no real
  feature behind them yet).


**D-051 — Bell and sidebar badges have a read state per staff member** (2026-12-12, asked by owner)
The bell's red dot used to show whenever work was waiting, so it never went away. Now each staff member has a read
state per item (table `attention_reads`): "Mark all as read", a ✓ per item, and opening an item marks it read.
An item turns unread again only when something new arrives after it was read (newest order, checkout, review,
question, low-stock change, failed delivery). Read items stay listed with their counts (the work still waits);
sidebar badges turn grey when read and red when new. Only items the person may see can be marked (404 otherwise).
Staff who sign out land on the admin sign-in page (custom Fortify LogoutResponse), not the shop.
**D-052 — Account recovery and safety for every kind of user** (2026-12-12, asked by owner)
Every risky change asks for proof: the current password, or an SMS code (to the *new* number when the number
changes). A number that has its own account (password or Google) never moves onto another account; a guest-only
record on that number is merged in (orders, addresses, reviews, questions, wishlist, counters; a block on either
side stays). Blocked shoppers cannot change number. Closing an account keeps orders (the shop needs them) with an
anonymous record holding only the number; without orders the record is deleted. Password, number and staff-side
resets sign the person out of other devices: shoppers through a fingerprint of the sign-in token kept in each
session (checked in KeepCustomerSignedIn), staff through the database sessions + a new remember token. Staff whose
two-step is lost can be reset by an admin who may manage them (own password, audit). The owner, if fully locked
out, is rescued only from the server (`ecom:rescue-admin`; passwords typed or from an environment
variable, never as an option). Staff email changes need the password.

**D-053 — Photo uploads: shrink in the browser, one rule set, re-encode everything** (2026-12-12, asked by owner)
Every upload is a photo. The browser makes big photos smaller before sending (≤2560 px, WebP or JPEG/PNG, under
1.8 MB) so uploads are fast on mobile data and fit 2 MB hosting limits; `data-no-shrink` opts an input out.
The server never trusts that: `UploadRules` (JPG/PNG/WebP detected from content, ≤8 MB, ≤4000 px, count limits)
and Livewire's temporary-upload rules refuse anything else before it is stored. `ImageProcessor` re-encodes every
kept photo (WebP sizes; PNG for the favicon), which removes EXIF/location and anything hidden in the file, and uses
random names. SVG is never accepted (it can carry scripts).


**D-054 — Storefront builder: ready-made sections the owner orders and switches, no free-form page builder** (2026-12-14, asked by owner)
Owners who cannot code choose how the shop looks from Settings → Storefront: drag (or ↑ ↓) the home sections into any
order, switch each on/off, rename headings, pick product counts (`App\Domain\Content\HomeLayout`); choose the product
page buttons and blocks (`ProductPageOptions`); trim the footer and floating buttons (`ShopLayoutOptions`); and add
custom CSS (`CustomCss`). Only small setting rows are stored (cached with all settings); every section is an existing
Blade partial, so visitors load exactly the same page as before and a 1 GB VPS or shared hosting feels no difference.
A WordPress/Elementor-style free layout was rejected: per-element styles and a heavy editor runtime would slow every
page. Safety: saved values are cleaned on read (unknown keys dropped, missing sections return to their default spot,
bad counts fall back), a section that throws is logged and left out instead of breaking the page, custom CSS cannot
leave its `<style>` tag, needs the settings permission, is audited, can be switched off and is skipped with
`?safe-mode=1`. Checkout and cart stay fixed (orders and server-side totals depend on them). Custom HTML/JavaScript is
not offered (risk to checkout and customers); pixels go through Tracking settings. The "Powered by HelloSquare" credit
always stays, also with the simple footer. Preview before saving keeps the draft in the staff member's own session only (never the database, never for customers, 60 minutes, `StorefrontPreview`).


**D-055 — No cash on delivery below a delivery-success rate: the shopper pays online first** (2026-12-14, asked by owner)
Fraud rules → "No cash on delivery below (%)" (0 = off) and "Below it, the customer pays first" (delivery charge,
the partial % or the full amount). The lowest known success rate of the number (this shop's own records or any
courier's) is compared; below the limit the risk decision is raised to that payment-first action (never lowered,
never over a manual review; trusted numbers skip it; without any online method it falls back to an SMS code as
before). Checkout checks as soon as a full number is typed (`RiskEngine::preview`, nothing saved, 20 a minute per
IP): Cash on delivery is greyed out with the reason, bKash is picked (or the first online method) and the button
reads "Pay ৳X with bKash". The check runs again when the order is placed: a COD submit for a blocked number makes no
order (the block cannot be cleared from the browser, `#[Locked]`). Landing pages go straight to bKash. The order only
exists as "Payment pending" (auto-cancelled after the unpaid hours), sends nothing to EcomDrive, and the Purchase
(pixel and Conversions API) is counted only after bKash confirms the payment server to server.

**D-056 — Paid in full online = confirmed and a Purchase at once** (2026-12-14, asked by owner)
When a verified online payment (or a staff-approved Send Money payment) brings `paid_amount` up to the order total, the
order goes straight to Confirmed ("Paid in full online: confirmed automatically"); there is nothing left to confirm
by phone. An advance (delivery charge / partial %) still moves the order to Pending for the call. Not for pre-orders
(they wait for stock), gateway-flagged or manual-review orders. With EcomDrive connected the status is left to
EcomDrive. Either way `PurchaseRules::qualifies()` counts a fully paid order as a Purchase immediately (also when
Purchases otherwise wait for confirmation or EcomDrive's approval); the shared event id keeps it to one Purchase.

**D-057 — Office phone (PBX): a browser phone for any standard PBX, every call saved on the order** (2026-12-14, asked by owner)
Shops that call customers to confirm orders need calling inside the admin. Most hosted business PBXs (Asterisk/FreePBX)
offer SIP over secure WebSocket, so E-Commerce Kit talks to the PBX directly and needs no vendor API:
`app/Domain/Telephony` with a `PhoneSystem` contract, a SIP-over-WSS driver (any WebRTC PBX)
and a demo driver. The browser makes and answers the calls (SIP.js `SimpleUser`,
lazy-loaded, `@persist` widget, one tab holds the line); the server only hands each staff member their own encrypted
line and stamps every step's time itself. Outgoing order calls add a confirmation attempt + call note, and an
unreached customer moves a Pending order to "Call not received" (same rule as the manual buttons; never for orders
EcomDrive manages; a call stopped within 15 s is not counted). Incoming legs to several phones within 2 minutes are
one call, owned by whoever answers. Optional call records from the PBX (`POST /webhooks/phone/{token}`, idempotent
by `call_id`, matched by our `X-HS-Call-Id` header) add desk-phone calls and recordings. Permissions: `phone.use`,
`calls.view-all`, `phone.manage`; recordings are opened through a permission check and audit-logged. Off by
default. Not built: server-started click-to-call, transfer, ring groups/queues from the admin, call-count filters.

**D-058 — Server-side tracking: the shop's own server is the default sender; Cloudflare and Stape are choices** (2026-12-14, asked by owner)
Owner asked whether Stape ($20/month) or "free server-side tracking with Cloudflare" is needed. Researched
(`docs/research/tracking.md` §8): the shop already sends straight to Meta, GA4 and TikTok, which is what those
services sell. Settings → Tracking now has one choice, `tracking.server_mode` (`App\Domain\Tracking\ServerMode`):
**builtin** (default), **cloudflare** (builtin + Google scripts through Cloudflare's free, official "Google tag
gateway"; optional path for manual setup), **sgtm** (a Stape / self-hosted server GTM container sends; the shop
loads GTM/gtag from it, fills the dataLayer with `event_id` and hashed `user_data`, and sends nothing itself, so
nothing is counted twice), **off**. Built-in sending got better: TikTok gets view/cart/checkout/payment/search
events from the server too (was Purchase only), GA4 purchases carry the visitor's session id, time, IP and browser
(they were "unassigned" before), a purchase the server reports to GA4 is no longer also sent from the browser,
Google gets hashed phone/e-mail/name (enhanced conversions). Not built: Cloudflare Zaraz (1M events then a hard
stop, duplicates the built-in way), Meta's Conversions API Gateway (AWS/GCP only, about $40–55/month, no proven
gain over direct), a Worker relay, Google Ads server-side through the Data Manager API (needs a Google Cloud
project and service account: too hard for most owners; later, as "advanced"). No Cloudflare text forbidding
tracking proxies was found; the rumour most likely comes from the 100k requests/day free Worker limit and the "no
VPN or similar proxy services" clause.

**D-059 — AI agents can read the shop and place cash-on-delivery orders; such orders are labelled** (2026-12-14, asked by owner)
Owner wants shops to be found by AI assistants and usable by shopping agents. In-chat checkout programmes (ChatGPT,
Gemini/UCP, Copilot) need a US shop or card tokens, so a Bangladeshi COD shop cannot join them today. Built what a
COD shop can offer: an open ordering API (`/agent/v1`, OpenAPI document), the same actions as an MCP endpoint
(`/agent/mcp`), `/llms.txt`, Markdown copies of product pages, robots.txt rules for AI (assistants always allowed,
training crawlers follow an owner switch, Content-Signal line), richer product structured data. An agent gets no
extra trust: `App\Domain\Agents\AgentShop` uses PlaceOrder, the same fraud check (SMS code when asked; no order
when cash on delivery is refused), the same order limits, an idempotency key, and needs `customer_confirmed`.
Orders are saved with `source = agent` (or `tracking_context.agent` for an agent browser on the normal checkout)
and show a purple "AI agent · <name>" badge. The name is what the agent says (User-Agent, Signature-Agent header or
the name sent to the API): a label, not proof; signature checking (Web Bot Auth) is not built. Three owner switches
in Settings → Website & domain, all on by default. Guide: `docs/guides/AI_AGENTS.md`.

**D-060 — Each product can have its own page design and a short link; the design can never break the shop** (2026-12-15, asked by owner)
Owner wants full freedom on a product's page (pictures, text, HTML, CSS) and a custom URL, without breaking the
project. Built as a separate screen, Products → product → "Design this product's page" (permission
`products.design-page`, given to every role that can already edit products). Blocks: Text (rich editor), Picture
(uploaded, WebP), HTML code, Order button (`#buy` scrolls to the buy box). The owner picks where they go: instead of
the description, under it, or right under the photos and price; and can hide reviews, questions, related products,
bought-together, bundle offers and the call/WhatsApp buttons on that product only. Safety: the blocks are drawn in a
shadow root (declarative shadow DOM, script fallback) with `contain: layout paint`, so their CSS cannot reach the
header, buy box or checkout and nothing can be fixed over the page; HTML is cleaned by `CustomHtmlSanitizer`
(style/class/id allowed, iframes only from YouTube/Vimeo/Facebook/TikTok/Google Maps, no scripts, event handlers,
forms or `<style>` tags; the owner is told when something was removed); CSS cannot leave its `<style>` tag. A second
"whole page CSS" box is allowed on purpose and, like the shop's custom CSS, is skipped with `?safe-mode=1`, which
shows the page exactly as default. The buy box is never replaceable, so orders, tracking and checkout are untouched.
JavaScript is not allowed in designs (pixels belong in Settings → Tracking); a full free-form page with its own
order form stays the job of landing pages.
Short link: optional `products.custom_path`, e.g. shop.com/eid-panjabi, served by `Route::fallback` (only reached
when no real page matched, GET only), so it can never hide a page; `ProductLinks` also refuses any word a route,
the admin or a public file uses. With a short link, `Product::url()` (canonical, sitemap, feeds) uses it and
/products/<slug> keeps working. Old slugs and short links are kept in `product_redirects` and answer with a 301 to
the current address; an address a product takes for real is removed from the old links.

**D-061 — Licence: AGPL-3.0-only + attribution term; open core with paid add-ons and services** (2026-12-15, asked by owner)
The custom "MIT with Attribution" licence (D-016) is replaced by AGPL-3.0-only (`LICENSE`, exact text from gnu.org).
The "Powered by HelloSquare" credit stays required as an AGPL section 7(b) additional term
(`NOTICE`), with the section 13 rule (changed versions run in public must offer their source). The name and logo
are not licensed (`TRADEMARKS.md`). Outside contributions need the CLA (`CLA.md`) so the author can also offer a
commercial licence. The public repository starts from one clean commit (no private history). Paid add-ons live in a
private repository or run on the author's server; the core never checks for them (no local paywall).

**D-062 — Add-ons: optional features plug in through hooks; free and Pro use the same mechanism** (2026-12-15, asked by owner)
An add-on is a folder with `addon.json` (slug, tier free/pro, namespace, provider) in `addons/` (shipped) or
`storage/app/addons/` (installed later, kept across updates). `App\Addons\AddonManager` autoloads it and registers
its provider; the provider uses `App\Addons\Hooks` (permissions, sidebar items, view slots `@addons(...)`, landing
templates, print designs) and gets the core's route groups, views and migrations from `AddonServiceProvider`. Built
JS/CSS is served from the add-on's `public/` by `/addon-assets/{slug}/{path}`. The core never checks whether an
add-on is installed, so the owner can move a feature between free and Pro by moving its folder between the public
and the private repository. First split: the office phone (D-057), five designed landing templates (health,
fashion, gadget, beauty, story) and 26 invoice/sticker designs became Pro add-ons. Everything a single shop needs
to take and deliver orders stays free, including fraud checks, courier booking, payments, server-side tracking and
the EcomDrive connector. Free in the core: 5 landing templates, 4 invoice and 5 sticker designs.

**D-063 — Public demo: shared admin / admin login, risky actions view-only, data reset every few hours** (2026-12-16, asked by owner)
The README links a demo shop and its admin with the login `admin` / `admin`. It runs as its own copy (own folder,
database, Linux user and PHP pool) with `APP_MODE=demo` and `ECOM_PUBLIC_DEMO=true`, never on a real shop.
`App\Domain\Settings\PublicDemo` refuses, on the server, every Livewire action on pages that could hurt the server
or lock visitors out (updates, staff, roles, own profile and password, AI, email, SMS, Telegram, payments,
couriers, courier records, order management, tracking, website/domain) and the Fortify account routes; the pages
still open. Visitors can try everything else. The `admin` login counts as a demo account, so it can never sign in
on a live shop. The sign-in page shows the login and the shop shows a "sample data, don't enter real details" bar.
Update 2026-12-20 (asked by owner, visitors were changing the whole demo): the admin is now fully view-only. Every
admin Livewire action is refused unless it is on the allow-list `PublicDemo::VIEW_ONLY_ACTIONS` (tabs, filters,
pages, opening forms, CSV exports, storefront look preview), so new buttons are refused by default. Admin form posts
other than the bell's read markers are refused too. The shop itself still works so visitors can try ordering.

**D-064 — Landing pages can be designed by the owner's own AI; photos go into "photo places"** (2026-12-22, asked by owner)
The owner wants shop owners to get a custom landing page from the AI they already use (ChatGPT, Claude, Gemini, a
coding agent) without any risk to ordering. We do not call an AI ourselves: the admin gives a short prompt with the
rules, the owner brings back one HTML file, and `DesignChecker` decides whether it can be used. The design never
contains the order form, the product name or the price: it writes the markers `{{order_form}}` (exactly once),
`{{product_name}}`, `{{price}}`, `{{old_price}}`, `{{shop_name}}`, `{{phone}}`, and order buttons are links to
`#order`. Photos: an AI cannot see the owner's photos or know which is tall or wide, so it never places one. It
leaves photo places (`<img data-photo="name" data-shape="square|portrait|wide|natural" alt="what it shows">`, or
`<div data-photos="name" data-show="slider|grid">` for a group, `<div data-video>` for the video) and the owner fills
them afterwards, looking at the design; the photo is cut to the place's shape, so the layout holds whatever is
uploaded. Safety is the same idea as D-060: no scripts, handlers, forms, inputs, frames or files from other sites
survive the check, CSS cannot leave its style tag, and the page is drawn in a shadow root with
`contain: layout paint`. The shop's own order form is never inside the design: the checked design is cut in two at
the order place, each piece gets its own shadow root, and the real form stands between them as an ordinary part of
the page, so the design cannot read, restyle, cover or move it. The safety rules, each for a stated reason:
(1) allow-list, not deny-list: only named text and layout elements and named attributes are kept, so anything a
browser may add later is refused by default; (2) nothing in a design can name an address: no `src`, no `url()`
except small inline pictures, no `@import` / `@font-face` / `@layer` / `@property`, no CSS escapes, links only to
`#id`, `tel:` and WhatsApp / Messenger, and those contacts are listed for the owner to confirm; (3) markers are
filled only in text (and `tel:{{phone}}`), always escaped; (4) the design is stored as text in the database and
printed as text: it is never saved as a file, never run as a template and never reaches PHP or SQL as code;
(5) each piece is pinned in place by a rule in a cascade layer whose name is new on every visit, so design CSS
cannot make a piece fixed, hidden or larger than its box; (6) the saved design carries a keyed seal, and a design
changed outside the check is not shown; (7) size, element, depth and photo-place limits plus a rate limit keep a
hostile file from costing server time; (8) only staff with `landing.manage` reach the screen, and the public demo
refuses every action of it. What remains possible: a design can make its own two pieces ugly or empty (the order
form still shows), and words on the page are the owner's responsibility. Animations and slideshows are run by the shop's own small
script (`data-animate`), not by the design. A file with problems is not saved; the owner gets the list in plain words
and a ready message to send to their AI.

**D-065 — The shop is for Bangladesh, with nothing to set up** (2026-12-24, asked by owner)
Taka, country BD, Asia/Dhaka and the list of divisions, districts and thanas are fixed starting values, not questions or `.env`
settings. The owner can still pick another currency in Settings → Business (`Money::SYMBOLS`, only currencies with 100 minor units);
bKash, SSLCommerz and aamarPay are then hidden (`PaymentGateway::currencies()`), so $20 is never charged as ৳20.
Phone numbers are Bangladeshi mobiles (01XXXXXXXXX), or numbers from abroad with their country code; one with a digit missing is refused.
If a shop switches off all districts, checkout stops asking for one (`District::inUse()`). Amounts are grouped the Bangladeshi way: ৳1,25,000.

**D-073 — A list of known SMS and email companies with steps** (2026-12-26, asked by owner; adds to the SMS and email list decision)
Copying an address, fields and success words from an API page is too hard for most shop owners. "Which company?" fills these in and shows
the steps; the last choice is always Custom. There is still one general gateway and nothing about a company is saved: the page
recognises it by its address (`SendingCompanies::byHost`), so accounts from before are recognised too.
- Another choice clears a typed key, and a saved key still never goes to another website.
- What the company's plan gives is only shown (a line with a star). The owner does not want limits filled in for people.
- MiMSMS is not in the list: it publishes no details. Green Web and Bulk SMS BD carry a note, as they have no public page to compare with.

**D-072 — Limits for every sending account, and a budget for SMS** (2026-12-26, asked by owner)
Free and cheap plans end at a number a day or month, and SMS cost money. Each account in the lists of Settings → SMS and Email can have
limits a day, week and month; all SMS together can have a monthly budget. Guide: `docs/guides/SENDING_LIMITS.md`.
- **Place first, then send:** `SendingLimits::take()` checks and counts under one lock before a message goes out and gives the place back
  when sending fails. Messages sent at the same second cannot pass a limit. If the lock is not free in 5 seconds nothing is sent.
- **One row per account and day** (`sending_usage`); weeks and months are sums of days in the shop's time zone. Money in poisha.
- **Email is counted in the mail transport** (`LimitedTransport`), so password resets and tests count too.
- **A part is kept back** for codes and password resets. A code never waits: a late code is useless and still costs money.
- **SMS count as parts**, as companies charge them (160/153 letters, 70/67 with Bangla).

**D-071 — A REST API for a customer mobile app, beside the website** (2026-12-26, asked by owner)
`/api/v1` lets a future app browse, sign in, order, pay and follow orders (guide: `docs/guides/CUSTOMER_API.md`). The website keeps its own
pages. Off by default, because no shop has an app yet and an open sign-in address nobody uses is only a risk.
- **Tokens:** Laravel Sanctum, bearer tokens only, never cookies. A token holds the account's fingerprint (`CustomerSecurity`), so "sign out
  everywhere", a new password or a new number ends it exactly like a browser. Signing out on the website does so too.
- **One set of rules:** prices, stock, fraud check, SMS codes, limits and payments are the website's own classes and counters.
  `AppCheckout` follows `Livewire\Storefront\Checkout`: change a checkout rule in both.
- **No second order:** an `Idempotency-Key` is required. A phone verified by SMS code counts for that cart only.
- **Customers see simple statuses:** "fraud", "duplicate" or "call not received" are never sent. App orders have `source = app` and no ad tracking.

**D-070 — No software credit on the shop pages** (2026-12-26, asked by owner; changes how D-061 is applied)
The footer and the "coming soon" page no longer show "E-Commerce Kit (source code), based on HelloSquare" and its author's name.
The owner says the author gave permission. `NOTICE` records this above the author's own notice, which stays word for word, like
`LICENSE` and `TRADEMARKS.md`. Others who reuse the code must still show the credit.

**D-069 — One demo shop, a small copy of Kiddoze, without photos** (2026-12-25, asked by owner; replaces the demo photos in D-044)
The repository is public, and many photos in the live shop came from other shops. So only names, codes, prices and categories are
copied; the pictures are drawn. Orders, customers, reviews, stock and cost prices are made up. The live shop is not changed by this.

**D-068 — Products in a shop window instead of a painted headline** (2026-12-25, asked by owner; changes the top of D-067)
Visitors see things to buy, with prices, before they scroll. The window fills itself in (new every day, only products that can be bought,
with a photo) and the owner can choose up to 12. White photo borders are left out by measuring each photo once (`ShopWindow::frame`, cached);
the photo files do not change. It is a home section like the others: first above the slider, then moved below the categories (owner, same day). It holds the headline;
the headline and the offer "beside the slider" show above the slider only when the window is off or empty.

**D-067 — Shopfront look for the shop, clean look for the admin** (2026-12-24, asked by owner; replaces the look in D-050)
White pages, large photos, round buttons, font Figtree (self-hosted). The first version of the shop was plain and quiet; the owner
said it looked like any other online shop, so it became a shopfront.
- **Shop:** the header is a signboard in the brand colour with a striped awning, and stays at the top. Products stand on shelves with
  hanging price tags (accent colour = on sale). Cart and checkout totals look like a paper receipt. Titles and prices use Baloo Da 2
  (Latin and Bangla, self-hosted). Everything uses the owner's two colours, so each shop gets its own front. `ReadableColour` picks dark or white button text, so any owner colour stays readable.
- **The red "Best Selling" badge with the flame stays** (`<x-best-badge>`, owner's wish).
- **Admin:** fixed teal colours, soft status chips, pill tabs. The long top menu is split into Products, Stock, Delivery and Money.
  An add-on item placed "after Products" follows Products into its group. The dashboard starts with "Needs your attention".

**D-066 — The owner makes the list of SMS providers and email accounts** (2026-12-24, asked by owner)
No SMS company is built in; one general gateway sends what the owner copied from any API page. The first account that is on is used,
the next one takes over when it fails (can be switched off: after a lost answer the customer may get an SMS twice).
Rules: https and a public website only (checked again at every message, no redirects); sent only when the answer holds the success
text, with the message itself taken out first; a saved key or password never goes to another website than the one it was typed for;
keys, message and codes are removed from the saved answer. Lists are kept in the settings, secrets one by one and encrypted.
