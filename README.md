# Bazario

**A free, open-source e-commerce starter kit built with Laravel 13, Livewire 4 and Tailwind CSS 4.**

Run a complete online shop on a small VPS or shared hosting: storefront, admin panel, catalog, checkout,
orders, inventory, staff roles, reports and optional integrations. Everything shop-specific — name, logo,
currency, phone, colours, payment keys and tracking IDs — is configured from the admin panel.

## Features

- **Storefront**: responsive layout, product search and filters, categories, brands, variations, reviews,
  wishlist, coupons, offers, landing pages, SEO metadata, structured data, sitemap and product feed.
- **Checkout**: guest checkout, configurable address fields, delivery zones, cash on delivery, online
  payments behind a gateway contract with a Mock driver, order tracking and customer accounts.
- **Admin panel**: dashboard, products, orders, customers, suppliers, purchases, stock, expenses, VAT,
  profit reports, counter sales, staff roles and granular permissions, 2FA and audit log.
- **Extensions**: add-ons folder, AI shopping assistant, multi-language storefront, SMS/e-mail drivers,
  courier drivers, ad pixels and server-side conversion tracking. Each external service sits behind a
  contract with a Mock driver for local development and tests.
- **Operations**: web installer, demo mode, backup/restore docs, one-click update flow, queue/cron support
  and deployment guides.

## Quick start

```sh
composer install && npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed          # demo data only when APP_MODE=demo
npm run build
php artisan serve
```

Use `php artisan ecom:install --demo` for a guided installation.

## Documentation

| Topic | Read |
|---|---|
| Installation and deployment | [docs/INSTALLATION.md](docs/INSTALLATION.md), [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) |
| Configuration and integrations | [docs/CONFIGURATION.md](docs/CONFIGURATION.md), [docs/INTEGRATIONS.md](docs/INTEGRATIONS.md) |
| Architecture and decisions | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md), [docs/DECISIONS.md](docs/DECISIONS.md) |
| Backup, performance, troubleshooting | [docs/BACKUP.md](docs/BACKUP.md), [docs/PERFORMANCE.md](docs/PERFORMANCE.md), [docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md) |
| Guidance for AI coding agents | [AGENTS.md](AGENTS.md) |

## Tech stack

Laravel 13 · Livewire 4 · Alpine.js · Tailwind CSS 4 · MariaDB · Pest · Playwright.

## Contributing & security

- [CONTRIBUTING.md](CONTRIBUTING.md)
- Report vulnerabilities privately: [SECURITY.md](SECURITY.md)
