# E-Commerce Kit

**A complete online shop for Bangladesh that you run yourself: storefront, admin panel, orders, stock and marketing in one place.**

E-Commerce Kit is an e-commerce starter kit built with Laravel, Livewire and Tailwind CSS. It is designed for a small server
(1 GB RAM) or shared hosting. Your shop's name, logo, colours, currency, payment keys and tracking IDs are set in the
admin panel or `.env`, not in the code.

[Features](#features) · [Try it](#try-it-on-your-computer) · [Go live](#put-your-shop-online) · [Bangladesh](#ready-for-bangladesh) · [Documentation](#documentation)

## Features

| Area | What you get |
|---|---|
| **Shop** | Search and filters, categories, brands, variations, reviews, wishlists, bundle offers, coupons, English and Bangla |
| **Checkout** | Guest checkout, delivery areas and charges, cash on delivery, online or manual payment, order tracking |
| **Orders** | Phone orders, incomplete checkouts to follow up, returns and exchanges, invoices, fraud checks |
| **Stock and money** | Suppliers, purchases, stock counts, product import from CSV, expenses, monthly profit |
| **Marketing** | Drag-and-drop landing pages, banners, SEO, sitemap, product feed, Meta, Google and TikTok tracking |
| **Team** | Staff accounts, a permission for every action, two-step sign-in, audit log |

### Switch on only what you need

These are off until you turn them on in **Settings → Shop setup**:

- **Selling in person:** counter sales, collect from the shop, restaurant tables and kitchen screen
- **Delivery:** delivery and pickup times, own delivery staff, branches and warehouses
- **Other things to sell:** digital products, bookings
- **Business rules:** VAT, wholesale prices, buying on account, expiry dates, age limits

### Built-in services

| Service | Drivers |
|---|---|
| Payments | bKash, SSLCommerz, aamarPay, manual payment, cash on delivery |
| Couriers | Steadfast, Pathao, Carrybee |
| SMS | Any company with a web API, local or global: your own list, the next one takes over when one fails |
| AI shopping assistant | Claude or any OpenAI-compatible provider (optional) |

Not every service has been tried with a live account. See [Known issues](docs/KNOWN_ISSUES.md) before you go live.

## Try it on your computer

### With Docker

You need Docker and `make`:

```sh
git clone https://github.com/macdipu/e-commerce-kit.git && cd e-commerce-kit
make up
```

The first start takes a few minutes. Then open <http://localhost:8000>.

### Without Docker

You need PHP 8.3+, Composer, Node.js 20+ and MariaDB with an empty database.

```sh
git clone https://github.com/macdipu/e-commerce-kit.git && cd e-commerce-kit
composer install
cp .env.example .env               # fill in DB_DATABASE, DB_USERNAME and DB_PASSWORD
php artisan key:generate
php artisan ecom:install --demo
npm install && npm run build
php artisan serve
```

Then open <http://127.0.0.1:8000>.

### Demo sign-in

| Page | Email | Password |
|---|---|---|
| `/admin` | `super-admin@demo.ecom.test` | `demo-password` |

Demo mode (`APP_MODE=demo`) loads a sample toy shop with products, orders and reviews, and never sends real payments, SMS
or tracking. Never use demo mode for a real shop.

## Put your shop online

| You have | Guide |
|---|---|
| A server (VPS) with Debian 12 or 13 | [Installation](docs/INSTALLATION.md) |
| Shared hosting with cPanel | [Shared hosting](docs/guides/SHARED_HOSTING.md) |
| No server yet | [Alibaba Cloud, step by step](docs/guides/ALIBABA_CLOUD.md) |

Afterwards, read about [backups](docs/BACKUP.md) and [updates](docs/DEPLOYMENT.md).

## Ready for Bangladesh

A new shop needs no country setup. It starts with:

- Bangladeshi taka (৳) and Dhaka time
- every division, district and thana
- three delivery areas: Inside Dhaka, Dhaka suburbs and Outside Dhaka

Next, set your delivery charges, shop details and payment accounts in the admin panel, as described in
[Configuration](docs/CONFIGURATION.md).

## Documentation

| For shop owners | For developers |
|---|---|
| [Configuration](docs/CONFIGURATION.md) | [Architecture](docs/ARCHITECTURE.md) |
| [Payments, couriers, SMS and tracking](docs/INTEGRATIONS.md) | [Decisions](docs/DECISIONS.md) |
| [Troubleshooting](docs/TROUBLESHOOTING.md) | [Add-ons](docs/ADDONS.md) |
| [Known issues](docs/KNOWN_ISSUES.md) | [Testing](docs/TESTING.md) |
| [All guides](docs/README.md) | [Project status](docs/PROJECT_STATUS.md) |

## Development

**Stack:** PHP 8.3+, Laravel 13, Livewire 4, Alpine.js, Tailwind CSS 4, MariaDB, Pest and Playwright.

```sh
npm run dev                    # rebuild CSS and JavaScript while you work
php artisan test               # tests (uses the ecom_test database)
vendor/bin/pint                # code style
vendor/bin/phpstan analyse     # static analysis
```

Business code is in `app/Domain/<Module>`. To add a payment, courier or SMS service, write a driver for its contract.
Working with an AI coding agent? Point it to [AGENTS.md](AGENTS.md).

## Contributing and security

Read [CONTRIBUTING.md](CONTRIBUTING.md) before sending a change. Please report security problems privately, as described
in [SECURITY.md](SECURITY.md), not in a public issue.

## License

E-Commerce Kit is a changed version of [HelloSquare](https://github.com/Jahid15/hellosquare) by Jahid Ibna Sinha. It is free
software under the **GNU Affero General Public License v3.0** ([LICENSE](LICENSE)), with an additional term in [NOTICE](NOTICE):

- Every public shop needs a visible credit to HelloSquare and its author, Jahid Ibna Sinha.
- If you change the code and run it as a public website, offer visitors your changed source code.

The shop pages do not show these by default: the owner of this repository reports having the author's permission to leave
them out. That permission does not cover you. If you run your own shop, add both yourself, for example in the footer.

Names and logos: [TRADEMARKS.md](TRADEMARKS.md).
