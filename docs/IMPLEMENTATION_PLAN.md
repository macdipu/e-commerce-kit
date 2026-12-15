# Implementation Plan

Each phase is independently testable. A phase is **done** only when: backend logic, DB, validation, authorization, error handling, tests, responsive UI and docs are complete, CI is green, and `PROJECT_STATUS.md` is updated. We do not start a phase while critical items of the previous phase are broken.

Branching: `main` (always releasable) ← `develop` ← `feature/<phase>-<topic>`. Conventional Commits.

---

## Phase 1 — Requirements, architecture, repository, documentation
**Objective:** agree on what we build and how.
- Inspect environment, verify versions, research integrations (`docs/research/*`).
- Architecture, schema, folder structure, risks, decisions, roadmap.
- Git repo, skeleton, community files (README, LICENSE, CONTRIBUTING, SECURITY, CHANGELOG), CI skeleton.
**Acceptance:** owner has reviewed ARCHITECTURE.md + this plan and answered the open questions.

## Phase 2 — Foundation: auth, roles, settings, admin shell
- `.env` for MariaDB; database queue/cache/session; `APP_MODE` guard (demo vs production).
- Tailwind 4 + Vite + Livewire 4 setup, design tokens, base layouts (storefront + admin).
- Staff authentication via Fortify (login, logout, password reset, optional 2FA, throttling).
- Spatie permissions: permission catalogue (seeded from one PHP enum), 6 default roles, Super Admin bypass via `Gate::before`.
- Employee management + role/permission editor with **no-escalation rule**.
- Audit log service + viewer.
- Settings repository (DB, cached, encrypted secrets, env override) + Business Settings page (name, logo, favicon, colours, contact, WhatsApp, address, socials, currency).
- `php artisan hellosquare:install` (create first Super Admin interactively) and `hellosquare:doctor` (checks environment, explains problems).
- Security headers middleware.
**Tests:** login/throttle, permission enforcement on every admin route, escalation attempts, settings encryption, mode guard.
**Acceptance:** fresh clone → install → login → manage employees & settings; Moderator cannot open unauthorised pages (403) even by URL.

## Phase 3 — Catalog, inventory, storefront
- Categories (nested), products (simple / variable / fixed bundle), options & variants, SKU, prices, stock, status, featured, tags, SEO fields, soft delete/archive.
- Image upload → GD re-encode → WebP sizes (thumb/card/large), gallery ordering.
- Inventory movements ledger, low-stock list.
- Storefront: home (banners, categories, featured, sections), category page (filters, sort, pagination), product page (gallery, variants, price/discount, Buy Now / Add to Cart, delivery info, call/WhatsApp, sticky mobile bar), search (FULLTEXT), 404.
- 10 demo products with original placeholder images (demo seeder only).
**Tests:** CRUD + authorization, variant pricing, stock ledger, image validation, storefront pages render with ≤ N queries.

## Phase 4 — Cart, checkout, orders, customers
- Cookie cart (guest) + customer cart merge; server-side price engine.
- One-page mobile checkout: name, phone, address, division/district/thana (BD data seeded), optional email, billing toggle, note, coupon box, delivery zone charge.
- Incomplete-checkout capture on valid phone (debounced, rate-limited).
- Place-order action: transaction + row locks, atomic stock decrement, `checkout_token` idempotency, order number + tracking key.
- COD payment method; thank-you page.
- Admin orders: list/filter/search, detail, status state machine, history, internal/customer notes, assignment to staff, confirmation-call attempts, "create order by phone", bulk status update, printable invoice / packing slip.
- Customers: list, detail, order history, block/unblock, phone visibility permission.
**Tests:** COD order, invalid phone, double submit, stock running out mid-checkout, price tampering, IDOR on orders, permission checks.

## Phase 5 — Landing pages, bundles, coupons
- Landing page CRUD; section registry (hero, products, gallery, video, reviews, features, pricing, countdown, FAQ, order form, CTA, rich text); reorder (drag handle via Alpine + SortableJS-lite or up/down buttons), show/hide.
- Multiple products per landing page with quantities; embedded order form posts through the same checkout action.
- Dynamic bundles (promotion rules) and fixed bundles (bundle product with component stock).
- Coupons: fixed / percent / free delivery, limits, date range, product/category/landing scoping.
**Tests:** multi-product landing order, coupon on bundle, expired coupon, per-phone limits, offer price tampering.

## Phase 6 — Fraud detection & incomplete checkouts
- Risk engine: pluggable signals (own history by phone, courier history, blocklist, velocity, value) → score → decision (allow COD / OTP / confirmation / account / advance delivery charge / partial / full advance / manual review). All thresholds in admin settings.
- Fallback rules when courier APIs fail or quota is exhausted (never hard-reject on missing data).
- OTP via SMS driver (mock in demo).
- Incomplete checkouts admin: list, filter, call, convert to order, retention purge (scheduled), access permission.
**Tests:** poor delivery record → advance payment, API down → fallback, OTP flow, abandoned checkout never fires Purchase.

## Phase 7 — Courier integration
- `CourierProvider` contract + Manager; drivers: Mock, **Steadfast** (incl. official fraud score), **Pathao** (OAuth, city/zone/area, price plan), **Carrybee** (pending official docs).
- Book shipment (single + bulk), consignment ID, label/tracking, status sync (webhook + scheduled poll), delivery charge quote, cancel where supported.
- Courier settings page with "Test credentials" button.
**Tests:** HTTP-faked contract tests per driver, webhook verification, API down handling.

## Phase 8 — Payment gateways
- `PaymentGateway` contract + Manager; drivers: COD, Mock, **bKash Tokenized**, **SSLCommerz**, **aamarPay**, Manual (bKash/Nagad "send money + Trx ID", admin verifies).
- Advance delivery-charge / partial / full payment flows triggered by fraud decisions.
- Secure callback algorithm (lookup → lock → server verify → exact amount/currency check → conditional update → events after commit); reconciliation job for stuck payments; refunds where APIs exist.
**Tests:** success, failure, cancel, duplicate callbacks, tampered amount, replayed IPN, gateway timeout → query fallback.

## Phase 9 — SMS
- `SmsDriver` contract; Bulk SMS BD driver + Log/Mock driver.
- Templates per event and locale (bn/en) with variables; per-event toggles; queue + retries; dedupe keys; balance check; failure alerts.
**Tests:** template rendering, toggles, dedupe, retry classification of provider codes.

## Phase 10 — Advertising & analytics tracking
- Tracking settings (per-platform enable, IDs, tokens, test codes, consent mode).
- Browser: Meta Pixel, GA4/gtag, GTM dataLayer, Google Ads, TikTok Pixel, Clarity — loaded only when enabled and consent allows.
- Server: Meta CAPI, GA4 MP (purchase/refund only), TikTok Events API via outbox table + queue; shared `event_id`; hashed PII rules per platform.
- Purchase fired only on valid order (COD) or verified payment (prepaid), configurable; never for incomplete checkouts.
- Optional Cloudflare Zaraz mode documented.
**Tests:** event payload shape, dedupe IDs, Purchase timing, demo mode sends nothing live.

## Phase 11 — Reviews, CMS, SEO, customer order tracking
- Reviews: submit (rate-limited), moderation, images, demo flag ("Sample review" badge; demo reviews blocked in production), verified-purchase badge.
- CMS pages (About, Contact, Privacy, Terms, Refund, Return, Shipping, Delivery info, FAQ, Support) with original demo content; footer/menu management; banners.
- SEO: meta tags, Open Graph, canonical, JSON-LD Product/Breadcrumb/Organization, XML sitemap, robots.txt, product feed (Meta/Google catalog CSV/XML).
- Order tracking page: order number + phone (+ OTP optional), timeline, courier & tracking number.
**Tests:** moderation permissions, XSS in reviews/pages, tracking IDOR & rate limits, sitemap validity.

## Phase 12 — AI product recommendations (optional)
- `LlmProvider` contract (OpenAI-compatible + Anthropic drivers), disabled when no key.
- Retrieval from DB (FULLTEXT + filters) → LLM only ranks/explains given product IDs → response re-hydrated from DB (prices/stock never from the model).
- Rule-based "related products" always available without AI.
**Tests:** no key → feature hidden; model output with unknown IDs is discarded.

## Phase 13 — Security hardening, performance, full testing
- Security review against `docs/SECURITY_CHECKLIST.md` (OWASP Top 10 / ASVS L1-L2 items), dependency audit.
- Playwright E2E: COD flow, landing multi-product, admin status update, mobile viewports (360×740, 390×844, 768×1024, 1366×768, 1920×1080).
- Load test (k6 or `ab`) on a 1 GB VM; measure RAM, CPU, TTFB, queries; tune.
**Acceptance:** documented results in `docs/PERFORMANCE.md`, known limitations in `KNOWN_ISSUES.md`.

## Phase 14 — Installation, deployment, open-source release
- `scripts/install.sh` (Debian 12/13: packages, MariaDB, Nginx, PHP-FPM, swap, firewall, certbot/Cloudflare origin cert, systemd worker, cron) — safe, idempotent, explains errors.
- `scripts/deploy.sh` (git pull → composer install --no-dev → migrate → cache → reload, with pre-built assets from CI release).
- Beginner guides: Installation, Deployment (Debian VPS), Cloudflare, Configuration, Integrations, Troubleshooting, Backup & restore.
- v1.0.0 release with changelog.
