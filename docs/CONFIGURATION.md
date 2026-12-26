# Configure your shop

Every shop uses **its own** accounts and details. E-Commerce Kit ships with none: no phone numbers,
no API keys, no pixel IDs. You can enter each value in **one of two places**:

- **Admin panel** (easiest). Secret keys are stored encrypted with your `APP_KEY` and are never shown
  again after saving (fields show "saved — type to replace").
- **`.env` file** on the server (for technical users). A value in `.env` always wins over the admin panel.
  After editing `.env`, apply it with
  `php artisan optimize && sudo systemctl reload php8.4-fpm && php artisan queue:restart`
  (PHP keeps settings in memory for speed; without the reload the shop keeps using the old values).

Keep a private copy of `.env`: its `APP_KEY` is needed to read the keys saved in the admin panel.

## Business and storefront

| What | Admin panel | `.env` |
|---|---|---|
| Shop name, phone, WhatsApp, email, address, logo, colours, social links | Settings → Business | `BUSINESS_NAME` (name only) |
| Currency (starts as taka) | Settings → Business | — |
| Time zone (starts as Asia/Dhaka) | — | `APP_TIMEZONE` |
| Announcement bar, home headline/picture, WhatsApp button, order-tracking SMS code | Settings → Storefront | — |
| Delivery zones and charges, checkout fields, minimum order | Settings → Delivery & checkout | — |
| Order number prefix (e.g. `MS-…`) | — | `ORDER_NUMBER_PREFIX` |
| Admin panel address | — | `ADMIN_PATH` |
| Banners, information pages, footer | Marketing → Banners / Pages | — |
| Reviews (on/off, verified buyers only, auto-publish) | Marketing → Reviews | — |

## Integrations (your own accounts)

How to get each key is in [INTEGRATIONS.md](INTEGRATIONS.md).

bKash, SSLCommerz and aamarPay only take taka: they are offered only while the shop currency is BDT.

| Service | Admin panel | `.env` variables |
|---|---|---|
| bKash, SSLCommerz, aamarPay, manual Send Money | Settings → Payments | `BKASH_*`, `SSLCOMMERZ_*`, `AAMARPAY_*` |
| Steadfast, Pathao | Settings → Couriers | `STEADFAST_*`, `PATHAO_*` |
| SMS: your own list of providers | Settings → SMS | — |
| Limits a day, week and month for SMS and email accounts, SMS budget ([guide](guides/SENDING_LIMITS.md)) | Settings → SMS, Settings → Email | — |
| Fraud rules (risk score, OTP, advance payment) | Settings → Fraud rules | — |
| Meta Pixel + Conversions API | Settings → Tracking & pixels | `META_PIXEL_ID`, `META_CAPI_TOKEN`, `META_TEST_EVENT_CODE` |
| Google Analytics 4 | Settings → Tracking & pixels | `GA4_MEASUREMENT_ID`, `GA4_API_SECRET` |
| Google Ads | Settings → Tracking & pixels | `GOOGLE_ADS_CONVERSION_ID`, `GOOGLE_ADS_PURCHASE_LABEL` |
| Google Tag Manager | Settings → Tracking & pixels | `GTM_ID` |
| TikTok Pixel + Events API | Settings → Tracking & pixels | `TIKTOK_PIXEL_ID`, `TIKTOK_ACCESS_TOKEN`, `TIKTOK_TEST_EVENT_CODE` |
| Microsoft Clarity | Settings → Tracking & pixels | `CLARITY_PROJECT_ID` |
| AI shopping assistant (optional) | Settings → AI assistant | `AI_PROVIDER`, `AI_API_KEY`, `AI_MODEL`, `AI_BASE_URL` |

Pixels from `.env` still need their **On** switch in Settings → Tracking & pixels.

## Demo mode vs production mode

`APP_MODE` in `.env`:

- `production` (set by the installer): real customers. Sample data, demo staff logins, the demo
  payment gateway and the demo AI assistant are refused.
- `demo`: for trying E-Commerce Kit. Pixels are never loaded, server events are recorded as "skipped",
  SMS goes to the log, and search engines are told not to index the site.

## Who can change what

Staff only see the settings their role allows (Team → Roles & permissions). For example, "Manage
tracking & pixels" and "Manage payment gateways" are separate permissions. Nobody can give
another person more permissions than they have themselves.
