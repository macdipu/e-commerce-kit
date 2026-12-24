# Known Issues, Risks & Limitations

## Major risks (Phase 1 assessment)

| # | Risk | Impact | Mitigation |
|---|---|---|---|
| R1 | **1 GB RAM** — PHP-FPM + MariaDB + worker compete for memory | OOM kills under traffic spikes | Strict budgets (ARCHITECTURE §7), `pm=ondemand`, 1–2 GB swap as safety, Cloudflare caching of static assets, load test in Phase 13, documented upgrade to 2 GB |
| R2 | **Server in Jakarta**, customers in Bangladesh | ~70–120 ms extra network latency per dynamic request | Cloudflare serves static files from Dhaka edge; minimise round trips (server-rendered pages, few requests). Consider Singapore/Mumbai region if latency tests disappoint |
| R3 | **SMS providers are set up by the owner from their API pages** | A wrong field or success text = SMS not sent or wrongly counted | Send a test to a real phone for every provider (Bangla too) before going live |
| R4 | ~~Carrybee has no public developer docs~~ | Resolved 2026-12-06: owner supplied the official v2 guide; driver built, untested with real keys | Owner adds Carrybee API keys and tries one sandbox booking |
| R5 | **bKash live base URL & IPN signature not publicly documented** | Integration may differ in production | Implement against sandbox; confirm live URL with bKash merchant onboarding; rely on execute/query APIs, not IPN, for truth |
| R6 | **Steadfast fraud-check quota is small** (429 when exceeded) | Fraud signal unavailable | Cache per phone (TTL configurable), only call for COD orders above threshold, fallback rules |
| R7 | **Pathao docs are behind merchant login**; cancel / success-rate endpoints unverified | Partial feature set | Build only verified endpoints; owner can share official docs |
| R8 | **aamarPay has no public refund API** | Refunds manual | Admin records manual refunds |
| R10 | Privacy / data protection for phone numbers, addresses and incomplete checkouts | Legal & trust risk | Permission-gated phone visibility, retention purge jobs, consent settings for tracking, privacy policy template. Owner should get local legal advice |
| R11 | Demo content accidentally live (fake reviews, mock payments) | Misleading customers | `APP_MODE` production guard, demo reviews flagged and blocked in production |
| R12 | Non-programmer users running servers | Insecure deployments | Opinionated install script, `ecom:doctor` checks (APP_DEBUG off, HTTPS, permissions), clear docs |
| R13 | Masking SMS sender ID needs registration (operators block unregistered IDs since 2025-09-08, per vendor guides) | SMS not delivered | Document requirement; non-masking default |

## Licence
E-Commerce Kit is a changed version of HelloSquare (Copyright (C) 2026 Jahid Ibna Sinha), under AGPL-3.0 with a section 7(b) term
that asks for a visible credit. The original notice is in `NOTICE`, and the shop footer and the
"coming soon" page say "based on HelloSquare by Jahid Ibna Sinha" (`config/ecom.php` → `attribution`). **Do not remove it** without a commercial
licence or written permission from the author. Visitors must be able to get the source code of the running version: the "source code"
link does that, so push your changes to that public repository, or set `ECOM_SOURCE_URL`.

## Limits of other currencies
- With a currency other than taka only cash on delivery and manual payment work. Changing the currency does not convert saved prices.

## Known bugs
None open. The code scan of 2026-12-22 found B1–B10; B11 was found while checking them. All were fixed the same day. The scan of 2026-12-24 found B12–B15, fixed the same day. B16 came from a browser test the same day.

| # | What was wrong | Now |
|---|---|---|
| B1 | Saving a product put back the stock from when the page was opened | Only the difference staff typed is applied. If the stock can no longer be lowered that far, nothing is saved and the page says why |
| B2 | A refund stayed "processing" after a failed bKash login and blocked the next one | It is marked failed and can be tried again |
| B3 | Cancelling an order for a removed variation added its units to the product | Those lines are skipped |
| B4 | A cancelled order still used up its coupon | The coupon comes back on Cancelled, Duplicate and Fraud, and is taken again on re-open. Returned orders keep it |
| B5 | Landing pages ignored the minimum order amount | Same check as the checkout |
| B6 | bKash notices sent as plain text were ignored | They are read, and the first Amazon SNS confirmation message is answered. **Not tried with live bKash** |
| B7 | "Best selling" counted order lines and cancelled orders | Counts units, without cancelled, returned, duplicate and fake orders |
| B8 | Pathao and Carrybee ignored product weights | The parcel weight comes from the products; 0.5 kg for a product without a weight |
| B9 | Other currencies could be chosen but never worked | Only BDT is offered; a shop with another saved currency is put right with the next save of Business settings |
| B10 | `league/commonmark` advisory GHSA-3jp3-hwvj-8g9p | Updated to 2.11.1 |
| B11 | A refund the gateway never answered was taken off the order as if it was sent | The order keeps its paid amount until staff check the merchant panel and choose "Money was sent" or "Not sent" on the order page |
| B12 | A counter sale could be marked returned or refunded on the order page, so the money never left the cash drawer's figures | The order page and list refuse it and point to the Counter page. A return there always adds the goods to stock: lower the stock by hand when they are damaged |
| B13 | Receiving goods of a deleted variation added them, and their cost, to the product | They count as received (the shop still owes for them), but no stock or cost changes |
| B14 | Saving a product put back the cost price from when the page was opened, losing the average cost of goods received meanwhile | The cost is saved only when staff changed it |
| B15 | AI agents were told "Cash on delivery" for pre-orders, which wait for an advance payment | The product and quote say how much is paid in advance, and ordering answers `payment_required` with a link to the website |
| B16 | The SMS code box at checkout closed by itself when "Place order" was pressed right after typing: the phone box sent the same number again | The code step closes only when the number really changes |

Old data is left as it is: coupons of orders cancelled before the fix stay used, and earlier sales stay counted per order line.

### Security result of the same scan
No serious hole found in the parts read: checkout, payments and webhooks, customer sign-in and SMS codes, staff roles,
admin action permissions, uploads, HTML/CSS cleaning, exports, the AI agent API and the updater. This was a code read
plus `composer audit` and `npm audit` (production packages: 0 found), not a penetration test. The open security points
remain the ones under Limitations, first of all unsigned updates and the shared-hosting setup page.

## Limitations
- Security review 2026-12-07, left open on purpose (owner decisions):
  - **Git history holds personal data** (owner's address and phone, real customer numbers, one courier fraud
    report) in old test fixtures. The files are clean now; history must be rewritten or the public repository
    started from a fresh history before launch.
  - **Shared-hosting setup is "first browser wins"**: the setup key is asked only for a database on another
    server, so a stranger (in practice another customer of the same host, with their own local database) who
    opens `/setup` first can finish it. Asking for the key always would close this at the cost of one more step.
  - **Updates are not signed**: the checksum comes from the same GitHub release as the ZIP, and automatic install
    is on by default. Anyone who can publish a release controls every shop. Needs a signing key kept off GitHub.
  - Staff editing an old pre-order may still take all its lines below zero stock.
  - Admin-only outbound checks (Website "check address", AI base URL) can reach internal addresses.
  - `server-helper.sh` writes `http2 on;`, which needs nginx 1.25+; Debian 12 ships 1.22. Check HTTPS on Debian 12.
  - New server-script changes (helper, backup copy, automatic updates) are not yet tried on a real server.
- `scripts/install.sh`, `deploy.sh` and `backup.sh` are verified on Debian 12 (Alibaba Cloud, 1 GB); Debian 13 is not yet tested on a real server.
- Load test so far only on an empty shop (see PERFORMANCE.md).
- The Content-Security-Policy has no script allow-list (D-041).
- Sitemap and product feed are cached for 1 hour: new products appear in them within an hour.
- Starter policy pages are templates, not legal advice; owners should review them.

## Unverified integrations (need owner accounts)
- Meta CAPI, GA4 Measurement Protocol, TikTok Events API payloads are built from official docs but not tested against live accounts; TikTok's phone hashing format (E.164 with "+") is unverified. Use the platforms' test event codes first.

## Gaps: making E-Commerce Kit fit any kind of shop

Written 2026-12-22 from reading the code, settings, database and docs. Goal (owner): anyone can pick E-Commerce Kit and
start a shop, whether they sell food, clothes, electronics or run a restaurant. **Closed so far: G3 and G4** (2026-12-22, not released).

The base suits any Bangladeshi shop that sends parcels by courier. Size and colour already work: a product can have up
to 3 options and 100 combinations, each with its own price, stock and SKU (Products → Variations).

| Business | Ready? | Main blocker |
|---|---|---|
| Packaged food, grocery | Yes | Expiry dates built 2026-12-23, not released |
| Clothing, shoes | Yes | – |
| Toys | Mostly | No gift wrap |
| Cosmetics, gifts | Mostly | No brand pages |
| Electronics | Yes | – (warranty and serial numbers since 2026-12-23) |
| Restaurant | Yes | No shared bill per table; counter sales do not show in the kitchen |
| Digital products, bookings | Yes (built 2026-12-23, not released) | No separate code for each buyer; no reminders |

### Every shop
| # | Gap | Where it shows in the code |
|---|---|---|
| ~~G1~~ | Fixed in step 4 (Settings → Shop setup, `DEMO_SHOP`). Was: setup did not ask what the shop sells; demo products were all food (hints and the starter return policy are neutral since 2026-12-22) | `Livewire/Setup/Wizard`, `DemoCatalogSeeder` |
| ~~G2~~ | Fixed in step 5: Admin → Products → Import. Was: lists could only be exported as CSV | `Catalog/Import` |
| ~~G3~~ | Fixed: Admin → Product details. Was: no custom product details (fabric, material, RAM) | `products` table |
| ~~G4~~ | Fixed: `Catalog/ProductFilters`. Was: only sub-category, price and new / best / offer. No size, colour, brand or availability | `CategoryController::filter` |
| G5 | VAT: prices always include it. No prices without VAT, official VAT papers or VAT on purchases | `Finance\Vat` |
| G6 | **Fixed 2026-12-23 (Profit page).** Was: no profit report: cost price is saved but no report uses it. Variations have a cost column but no field | `DashboardStats`, `product_variants.cost_price` |
| G7 | **Fixed 2026-12-23.** Was: customers could not cancel, return, exchange or reorder | `Storefront/Account` |
| G8 | **Fixed 2026-12-23** (off by default). Was: no customer e-mails. Still missing: review request after delivery | Settings → Email |

### Clothing
- Fixed in step 3 (2026-12-22): photo per colour, colour circles, size charts (Table specifications since 2026-12-23), low-stock warning per variation and the
  stock history page.

### Restaurant
- Add-ons and choices with a price, and a note per item: built 2026-12-23 (Settings → Order questions).
- Pickup, tables, opening hours and delivery times: built 2026-12-23. At a table, guests still give a name and phone number, and each order is paid on its own (no shared bill).
- Kitchen screen and own delivery staff: built 2026-12-23. A sale at the Counter is finished at once, so it does not show in the kitchen: use Create order for food that must be cooked.

### Outside Bangladesh
Phone numbers, districts, couriers, SMS and payment gateways are all Bangladeshi, and the money code assumes taka. This
would be a major rebuild. **Open question for the owner:** any business in Bangladesh, or any country? Suggestion: stay
with Bangladesh for now.

### Order to build it in
See [SHOP_TYPES_PLAN.md](SHOP_TYPES_PLAN.md).
