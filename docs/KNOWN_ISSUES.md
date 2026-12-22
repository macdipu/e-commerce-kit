# Known Issues, Risks & Limitations

## Major risks (Phase 1 assessment)

| # | Risk | Impact | Mitigation |
|---|---|---|---|
| R1 | **1 GB RAM** — PHP-FPM + MariaDB + worker compete for memory | OOM kills under traffic spikes | Strict budgets (ARCHITECTURE §7), `pm=ondemand`, 1–2 GB swap as safety, Cloudflare caching of static assets, load test in Phase 13, documented upgrade to 2 GB |
| R2 | **Server in Jakarta**, customers in Bangladesh | ~70–120 ms extra network latency per dynamic request | Cloudflare serves static files from Dhaka edge; minimise round trips (server-rendered pages, few requests). Consider Singapore/Mumbai region if latency tests disappoint |
| R3 | **Bulk SMS BD has no public API docs** | Wrong params / Bangla encoding issues | Endpoints verified to exist; must test with owner's real account (`type=unicode` for Bangla unverified). Mock driver until then |
| R4 | ~~Carrybee has no public developer docs~~ | Resolved 2026-12-06: owner supplied the official v2 guide; driver built, untested with real keys | Owner adds Carrybee API keys and tries one sandbox booking |
| R5 | **bKash live base URL & IPN signature not publicly documented** | Integration may differ in production | Implement against sandbox; confirm live URL with bKash merchant onboarding; rely on execute/query APIs, not IPN, for truth |
| R6 | **Steadfast fraud-check quota is small** (429 when exceeded) | Fraud signal unavailable | Cache per phone (TTL configurable), only call for COD orders above threshold, fallback rules |
| R7 | **Pathao docs are behind merchant login**; cancel / success-rate endpoints unverified | Partial feature set | Build only verified endpoints; owner can share official docs |
| R8 | **aamarPay has no public refund API** | Refunds manual | Admin records manual refunds |
| R10 | Privacy / data protection for phone numbers, addresses and incomplete checkouts | Legal & trust risk | Permission-gated phone visibility, retention purge jobs, consent settings for tracking, privacy policy template. Owner should get local legal advice |
| R11 | Demo content accidentally live (fake reviews, mock payments) | Misleading customers | `APP_MODE` production guard, demo reviews flagged and blocked in production |
| R12 | Non-programmer users running servers | Insecure deployments | Opinionated install script, `hellosquare:doctor` checks (APP_DEBUG off, HTTPS, permissions), clear docs |
| R13 | Masking SMS sender ID needs registration (operators block unregistered IDs since 2025-09-08, per vendor guides) | SMS not delivered | Document requirement; non-masking default |

## Known bugs
Found in the code scan of 2026-12-22. B1–B7 were each reproduced with a temporary test; B8–B10 come from reading the
code or a tool report. None is fixed yet.

| # | Level | Bug | Where | Fix idea |
|---|---|---|---|---|
| B1 | **High** | Saving a product puts back the stock number from when the page was opened. Open at 10, 3 are sold, save a new name: stock is 10 again, so the shop can oversell. Same code path for variations | `Admin/Products/Form::payload`, `SaveProduct` | Change stock only when staff edited that field, and apply the difference |
| B2 | **High** | When a refund cannot start because the bKash login fails, it stays "processing" and blocks every later refund of that amount | `PaymentService::refundLocked` | Mark the refund failed when the gateway throws before sending it |
| B3 | Medium | Cancelling an order whose variation was since removed adds its units to the product total, though no variation has them. The total is right again after the next stock change | `StockAllocator::movements` | Skip lines that had a variation which no longer exists |
| B4 | Medium | A cancelled order still uses up its coupon: the customer cannot use a one-time code again, and usage limits fill up | `OrderStatusService`, `CouponRedemption` | Free the coupon on cancel, take it again on re-open (owner to confirm the rule) |
| B5 | Medium | The minimum order amount is not checked on landing page orders | `Storefront/LandingOrder::placeOrder` | Same check as `Checkout` (owner to confirm it should apply) |
| B6 | Medium | bKash notices (IPN) sent as `text/plain`, the way Amazon SNS sends them, are ignored. The return page and the 10-minute re-check still work. Not tried with live bKash | `BkashGateway::ipnReference` | Read the raw body; also handle the SNS subscription message |
| B7 | Low | "Best selling" counts order lines, not units (3 shirts count as 1), and cancelled orders stay counted | `PlaceOrder` (`sold_count`) | Count units and take them off on cancel |
| B8 | Medium | Pathao and Carrybee parcels are booked at 0.5 kg per item; the weight typed on the product is ignored, so the courier charge can be wrong | `PathaoCourier`, `CarrybeeCourier` | Use product weights, 0.5 kg only when empty |
| B9 | Medium | Business settings offer USD, INR, EUR and GBP, but payments, ad tracking and the AI agent API always send BDT | `Settings/Business`, `ServerTracker`, `AgentShop`, gateways | Offer only BDT until other currencies really work |
| B10 | Low | `league/commonmark` 2.10.12 has a medium advisory (GHSA-3jp3-hwvj-8g9p, memory use). Only used for release notes from GitHub in Admin → Updates | `composer.lock` | Update to 2.11.1 or newer |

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

## Gaps: making HelloSquare fit any kind of shop

Written 2026-12-22 from reading the code, settings, database and docs. Goal (owner): anyone can pick HelloSquare and
start a shop, whether they sell food, clothes, electronics or run a restaurant. **Nothing here is built yet.**

The base suits any Bangladeshi shop that sends parcels by courier. Size and colour already work: a product can have up
to 3 options and 100 combinations, each with its own price, stock and SKU (Products → Variations).

| Business | Ready? | Main blocker |
|---|---|---|
| Packaged food, grocery | Yes | No expiry dates |
| Clothing, shoes | Mostly | No photo per colour, no size filter |
| Cosmetics, gifts | Mostly | No brand pages or brand filter |
| Electronics | Partly | No specifications, warranty or serial numbers |
| Restaurant | No | No add-ons, opening hours or pickup |
| Digital products, bookings | No | Every order needs a delivery address |

### Every shop
| # | Gap | Where it shows in the code |
|---|---|---|
| G1 | Setup does not ask what the shop sells; demo products are all food, and some hints and the starter return policy talk about litres and expired products | `Livewire/Setup/Wizard`, `DemoCatalogSeeder`, `ContentSeeder`, `Admin/Products/Form` |
| G2 | No product import (lists can only be exported as CSV) | `Support/Export/CsvDownload` |
| G3 | No custom product details (fabric, material, RAM) | `products` table |
| G4 | Shop filters: only sub-category, price and new / best / offer. No size, colour, brand or availability | `CategoryController::filter` |
| G5 | No VAT calculation, only a BIN number on invoices | `PricingEngine` |
| G6 | No profit report: cost price is saved but no report uses it. Variations have a cost column but no field | `DashboardStats`, `product_variants.cost_price` |
| G7 | Customers cannot cancel, return, exchange or reorder from their account | `Storefront/Account` |
| G8 | No customer e-mails; order updates are SMS only | Settings → Email shows them as "Coming soon" |

Courier weight and the currency setting are recorded as bugs B8 and B9 above.

### Clothing
- Photo per colour: `product_variants.image_id` exists, but the product form cannot set it and the gallery does not
  switch when a colour is chosen.
- Colour swatches (options are text buttons) and a size chart.
- Low-stock warning per size: today it uses the product's total stock.
- A stock history page: every change is saved in `inventory_movements`, but no admin page shows it.

### Restaurant
- Add-ons and choices (extra cheese, spice level, a note per item). The cart joins lines with the same product and
  variation, so this needs a change to cart and order lines.
- Opening hours and a daily "sold out" switch.
- Pickup or dine-in (no address), and delivery time slots.
- A short order flow (accepted → cooking → on the way) and a kitchen screen. Today's flow is confirmation call → courier.

### Outside Bangladesh
Phone numbers, districts, couriers, SMS and payment gateways are all Bangladeshi, and the money code assumes taka. This
would be a major rebuild. **Open question for the owner:** any business in Bangladesh, or any country? Suggestion: stay
with Bangladesh for now.

### Suggested order
1. Fix the bugs above, and the food-only wording (part of G1).
2. Shop type at setup (Clothing, Food, Restaurant, Electronics, General): matching demo products and features (G1).
3. Clothing pack, custom details and filters (G3, G4).
4. CSV import, VAT, profit report, returns (G2, G5, G6, G7).
5. Restaurant mode as a module that can be switched on, so other shops never see it.

Later, when someone needs them: digital products, bookings, several branches, suppliers and purchase orders.
