# Changelog

All notable changes are documented here. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versioning: [SemVer](https://semver.org/).

## [Unreleased]

## [1.1.1] - 2026-12-15

### Security
- Laravel 13.47: fixes six medium advisories (query operator injection in `whereRelation()`/`wherePivot()`/`whereNot()`, `X-Forwarded-Prefix` URL and password-reset link injection behind trusted proxies, memory use in validation messages).

### Fixed
- Automated tests run on a fresh copy (the add-ons folder is now part of the repository, empty).

## [1.1.0] - 2026-12-15

### Added
- New storefront layout familiar to Bangladeshi shoppers: centred search, dark category bar with dropdowns, slider + side banner, featured categories, top-selling cards, category carousels, load-more grid, customer reviews, 5-column footer, floating cart, orange mobile bottom bar with search and menu.
- One-click "Add To Cart" / "Buy now" on product cards (server-priced), Offer Zone page (`/shop?offers=1`).
- `php artisan hellosquare:demo-fill` (demo mode only): many products, orders and reviews for load tests.
- Fuller demo: 29 products in 11 categories with sub-categories, lifestyle banners, all CC0 photos.

### Changed
- Licence is now GNU AGPL-3.0-only with the "Powered by HelloSquare" credit as an additional term (`LICENSE`, `NOTICE`); new `TRADEMARKS.md` and Contributor Licence Agreement (`CLA.md`).
- Default colours #0d5652 (brand) and #f2852a (accent); Open Sans for Latin text (self-hosted).

### Fixed
- Structured data (JSON-LD) on every page was broken: Blade compiled `'@context'` as a directive.
- Buttons, menus and carousels did nothing on pages without a Livewire component (Alpine was not loaded).

### Added
- Demo store uses real public-domain photos for products, and seeds 6 home banners (`database/seeders/Demo/photos/CREDITS.md`).
- Browser tests can run against a live demo site (`E2E_URL`, `E2E_ADMIN_PATH`, `E2E_STAFF_PASSWORD`).

### Fixed
- Docs: after editing `.env`, PHP-FPM must be reloaded (OPcache keeps the old settings).

## [1.0.1] - 2026-12-01
Verified on a real 1 GB Debian 12 server (Alibaba Cloud).

### Added
- Step-by-step Alibaba Cloud guide (`docs/guides/ALIBABA_CLOUD.md`), tested on a real 1 GB Debian 12 server.
- Unattended installs: `HELLOSQUARE_ADMIN_PASSWORD` sets the first Super Admin's password without a prompt.

### Fixed
- Installer stopped at the database step on Debian 12: generating the random database password broke under `pipefail`.
- Installer now sets `umask 022` and readable apt keyrings (a strict umask caused "NO_PUBKEY" for Node.js packages).
- `scripts/deploy.sh` can update from a private GitHub repository: the installer gives the shop user a copy of the read-only deploy key.

## [1.0.0] - 2026-12-11
First release: a complete, tested shop for Bangladeshi online businesses.

### Added
- One-command server installer for Debian 12/13 (`scripts/install.sh`), safe update script with automatic backup and maintenance page (`scripts/deploy.sh`), nightly backups (`scripts/backup.sh`).
- Beginner guides: installation, configuration, integrations, Cloudflare, deployment, backup, troubleshooting.
- Every integration (pixels, AI, payments, couriers, SMS) can be set from `.env` or the admin panel; no shop data is built in.
- Content-Security-Policy, `hellosquare:benchmark`, page query budgets, performance guide and load-test script.
- "You may also like" based on products bought together; optional AI shopping assistant (Claude or any OpenAI-compatible provider) grounded in the shop's own catalogue.
- Product reviews with photos, verified-purchase badges, moderation and shop replies; star ratings on product cards.
- Information pages with starter templates, footer menus, home page banners, Storefront settings.
- SEO: dynamic robots.txt, sitemap.xml, Meta/Google product catalogue feed.
- Customer order tracking page.
- Ad & analytics tracking: Meta Pixel + Conversions API, GA4, Google Ads, GTM, TikTok Pixel + Events API, Microsoft Clarity, with deduplicated event IDs, a server-side event log with resend, and an optional cookie consent banner.
- Laravel 13 skeleton with Livewire 4, Spatie Permission, Fortify, Pest 4, Larastan.
- Phase 1 documentation: architecture, implementation plan, decisions, risks, integration research.
- HelloSquare License (MIT with Attribution), README, CONTRIBUTING, SECURITY.
- Admin panel foundation: staff login with optional 2FA, employees, dynamic roles & permissions, business settings, audit log.
- `hellosquare:install`, `hellosquare:doctor`, `hellosquare:sync-permissions` commands.
- Catalog with variations and fixed bundles, inventory ledger, WebP images, Bangla storefront with search.
- SMS notifications for order updates in Bangla or English, with templates, toggles and retry-safe sending.
- Online payments: bKash, SSLCommerz, aamarPay and manual Send Money, with server-side verification, reconciliation and refunds.
- Courier integration: Steadfast and Pathao booking, tracking and webhooks; automatic order status updates.
- Fake-order protection: risk scoring, Steadfast official fraud score, SMS OTP, blocklist, fraud rules admin, data retention pruning.
- Landing page builder with offer prices, combo and quantity-tier offers, coupons and a shared pricing engine.
- Cart, mobile one-page COD checkout, incomplete checkout capture, order management, phone orders, invoices, customers, delivery zones for all 64 districts.
