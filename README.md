# Bazario

**A free, open-source online shop for Bangladeshi businesses.**
Install it on a small server, connect **your own** bKash/SSLCommerz/aamarPay, couriers, SMS and ad pixels
in the admin panel, and start taking orders. No monthly platform fee, no commission on your sales.

Nothing business-specific is built in: every shop uses its own name, logo, phone, keys and pixel IDs.

## Live demo

Try it in your browser, nothing to install:

| | Link | Login |
|---|---|---|
| 🛒 **Shop** | [demo.147-139-190-202.sslip.io](https://demo.147-139-190-202.sslip.io) | none needed |
| ⚙️ **Admin panel** | [demo.147-139-190-202.sslip.io/admin](https://demo.147-139-190-202.sslip.io/admin) | ID `admin` · password `admin` |

The demo uses sample products and fake payments and couriers, so nothing real is charged or sent. Everyone
shares it, so please don't enter your real phone number or address. Settings that could lock other visitors
out (staff, passwords, updates, outside services) are view-only, and all data resets every few hours.

## Screenshots

**The shop**

| Home | Product | Checkout |
|---|---|---|
| ![Shop home page](docs/screenshots/shop-home.jpg) | ![Product page](docs/screenshots/shop-product.jpg) | ![Checkout page](docs/screenshots/shop-checkout.jpg) |

**On a phone**

| Home | Product | Checkout |
|---|---|---|
| <img src="docs/screenshots/mobile-home.jpg" alt="Home page on a phone" width="250"> | <img src="docs/screenshots/mobile-product.jpg" alt="Product page on a phone" width="250"> | <img src="docs/screenshots/mobile-checkout.jpg" alt="Checkout on a phone" width="250"> |

**The admin panel**

| Dashboard | Orders |
|---|---|
| ![Admin dashboard](docs/screenshots/admin-dashboard.jpg) | ![Orders table](docs/screenshots/admin-orders.jpg) |

**Landing pages**

| Build with blocks | Or design with your own AI | The finished page |
|---|---|---|
| ![Landing page builder](docs/screenshots/admin-landing-builder.jpg) | ![Landing page designed with your own AI](docs/screenshots/admin-landing-own-ai.jpg) | ![A finished landing page](docs/screenshots/landing-page.jpg) |

[![Support Bazario: buy us a tea](https://img.shields.io/badge/Support_Bazario-buy_us_a_tea-ffc928?style=for-the-badge&labelColor=151515)](https://jahidsinha.com/cha/)

## Shops using Bazario

| Shop | Website |
|---|---|
| The Scented Wash | [shop.smtradevalley.com](https://shop.smtradevalley.com/) |
| Rihalah | [rihalah.com](https://rihalah.com/) |

These are independent shops; being listed is not a recommendation. Using Bazario too?
[Add your shop](https://github.com/macdipu/Bazario/issues/new?template=add-my-shop.yml).
To have a shop removed, [open an issue](https://github.com/macdipu/Bazario/issues/new).

## What the free version includes

- 🇧🇩 **Built for Bangladesh**: the shop layout Bangladeshi shoppers already know, Bangla and English,
  guest checkout with a phone number, cash on delivery, district/thana delivery charges, phone orders.
- 🛡️ **Fake-order protection**: courier delivery history (Steadfast, Pathao, Carrybee), risk score from your
  own orders, SMS code check, advance delivery charge, blocklist, incomplete-checkout follow-up.
- 💳 **Payments**: bKash, SSLCommerz, aamarPay and manual Send Money, all verified server-to-server.
- 🚚 **Couriers**: Steadfast, Pathao and Carrybee booking and tracking.
- 🔗 **Works with EcomDrive**: orders go to your EcomDrive panel, and status and stock come back.
- 💬 **SMS and alerts**: order updates in Bangla or English (Bulk SMS BD), Telegram alerts for staff.
- 🚀 **Marketing**: landing pages for Facebook ads, combo and quantity offers, coupons, banners, reviews.
- 📈 **Tracking**: Meta Pixel + Conversions API, GA4, Google Ads, GTM, TikTok, Clarity; Purchase is sent
  only for real orders.
- 🔎 **SEO**: clean URLs, structured data, sitemap, product catalogue feed.
- 🤖 **AI shopping assistant** with your own Claude or OpenAI-compatible key.
- 👥 **Staff roles** with granular permissions, 2FA and an audit log.
- 🔄 **One-click updates** from the admin panel, with backup.
- 💸 **Runs on a 1 GB RAM VPS or shared hosting** ([PERFORMANCE.md](docs/PERFORMANCE.md)).

## Get started

| I want to… | Read |
|---|---|
| Put my shop online | [docs/INSTALLATION.md](docs/INSTALLATION.md): one command on a VPS · [shared hosting](docs/guides/SHARED_HOSTING.md) · step by step on [Alibaba Cloud](docs/guides/ALIBABA_CLOUD.md) |
| Connect payments, couriers, SMS, pixels | [docs/CONFIGURATION.md](docs/CONFIGURATION.md) and [docs/INTEGRATIONS.md](docs/INTEGRATIONS.md) |
| Use Cloudflare | [docs/CLOUDFLARE.md](docs/CLOUDFLARE.md) |
| Update to a new version | [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) |
| Back up and restore | [docs/BACKUP.md](docs/BACKUP.md) |
| Fix a problem | [docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md) |
| Change the code (with or without AI tools) | [CONTRIBUTING.md](CONTRIBUTING.md), [AGENTS.md](AGENTS.md), [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) |

Try it on your computer in demo mode (sample products, nothing real is sent):

```sh
git clone https://github.com/macdipu/GhorerBazar.git && cd GhorerBazar
composer install && cp .env.example .env && php artisan key:generate   # set DB_* in .env first
php artisan ecom:install --demo
npm install && npm run build && php artisan serve
```

## Not technical? We can set it up for you

Bazario is free, but running a shop well takes time. The author's team offers:

- **Done-for-you setup**: server, domain and HTTPS, your logo and colours, products, bKash and courier
  accounts, SMS, Facebook Pixel + Conversions API, ready to take orders.
- **Advanced tracking setup**: server-side tracking through Cloudflare or a tag server, so fewer sales are
  lost to ad blockers and your ads learn faster.
- **Custom changes**: your own design, features and integrations.
- **Pro add-ons**: office phone (PBX) calling, premium landing-page and invoice/sticker packs, and more.
  We add them to your shop for you.
- **Care plan**: updates, backups and help when something breaks.

**Contact (Bangla or English):**

- WhatsApp: [@jahidsinha1](https://wa.me/message/LFYDJEJ2CGN4D1)
- Facebook: [facebook.com/jahidsinha1](https://www.facebook.com/jahidsinha1)

## Support the project

Bazario is free and stays free. If it saves you time or money, you can buy the team a cup of tea at
**[jahidsinha.com/cha](https://jahidsinha.com/cha/)** (bKash, or Bangla QR from any bank or mobile wallet app).
Starring the repository and reporting bugs helps too.

The admin panel has the same "Support Bazario" link at the bottom of the menu. Shop owners can hide it by
setting `ECOM_SUPPORT_URL=` (empty) in `.env`.

## Status

All features are covered by automated tests (unit, feature and browser). Start each payment, courier, SMS
and pixel integration in sandbox or test mode first. Known limitations: [docs/KNOWN_ISSUES.md](docs/KNOWN_ISSUES.md).

## Tech stack

Laravel 13 · Livewire 4 · Alpine.js · Tailwind CSS 4 · MariaDB · Nginx + PHP-FPM · Pest · Playwright.

## Contributing & security

- [CONTRIBUTING.md](CONTRIBUTING.md) (first pull request: sign the [CLA](CLA.md))
- Report vulnerabilities privately: [SECURITY.md](SECURITY.md)

## License

Bazario is free software under the **GNU Affero General Public License v3.0** ([LICENSE](LICENSE)),
with one additional term in [NOTICE](NOTICE):

- ✅ You may use it for your shop, change it, and charge clients for setting it up.
- ✅ Your shop keeps a small visible credit, *"Powered by Bazario, by macdipu"*, in the footer or
  on the About page (shown by default).
- ✅ If you change the code and run it as a public website, you must share your changed source code under
  the same licence.
- ❌ You may not turn it into a closed-source product. Need that? Ask for a **commercial licence**.

The Bazario name and logo are covered by [TRADEMARKS.md](TRADEMARKS.md).

Created by **macdipu**.
