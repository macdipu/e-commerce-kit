# Project Status

**Last updated:** 2026-12-26
**Current phase:** v1.1.0 on `main` (storefront redesign, self-serve settings, in-app updates, Telegram alerts, customer sign-in choices, courier check, SMS code limits; deployed 2026-12-06) — 1–2 step installs built locally (VPS one command + shared-hosting web setup, not yet tried on real hosts); next: customise guide and `custom/` folder
**Latest:** Guided setup for known SMS and email companies (2026-12-26, D-073, not released). Sending limits for SMS and email accounts and an SMS budget (2026-12-26, D-072, not released). REST API for a customer mobile app, off by default (2026-12-26, D-071, not released). Software credit removed from the shop pages (2026-12-26, D-070, not released). One demo shop, a small copy of Kiddoze (2026-12-25, D-069, not released). Shop window on the home page and a wide search box (2026-12-25, D-068, not released). New look: the shop as a shopfront, a clean admin (2026-12-24, D-067, not released). Bangladesh by default with nothing to set up (2026-12-24, D-065, not released): taka, districts, Dhaka time; numbers from abroad and other currencies possible. The installer works without a release. Renamed to E-Commerce Kit, technical names `ecom` (2026-12-24; new installs only, see DEVELOPMENT_LOG). Four bugs from a code scan fixed 2026-12-24 (B12–B15 in [KNOWN_ISSUES.md](KNOWN_ISSUES.md)), not released. All planned features are built (VAT and the small leftovers last, 2026-12-23); next is release preparation. Step 12 done: wholesale prices, buying on account, expiry dates, products sent online, bookings, age limits: built 2026-12-23, not released. Branches and warehouses (step 11 done): stock per place, moving goods, counter, counts and purchases per branch, staff limited to one branch, sales per branch. Built 2026-12-23, not released. Restaurant (step 10 done): add-ons with a price, collect from the shop, opening hours, sold out today, tables with QR codes, delivery and pickup times, kitchen screen, own delivery staff. Built 2026-12-23, not released. Warranty and serial numbers (step 8, part 4; step 8 done) built 2026-12-23, not released. Gift wrap, gift message and gift slip without prices (step 8, part 3) built 2026-12-23, not released. Order e-mails and "Order again" (step 8, part 2) built 2026-12-23, not released. Cancel, return and exchange requests, and items that came back (step 8, part 1) built 2026-12-23, not released. Browser tests added 2026-12-23 for the counter, purchases, stock counts and profit (whole suite: 43 passed, 9 skipped by design). Expenses and profit (step 7, part 1; VAT left) built 2026-12-23, not released. Stock count (step 6, part 2) built 2026-12-23, not released. Suppliers and purchases (step 6, part 1) built 2026-12-23, not released: receive in parts, average cost, what you owe. Counter sales (step 9) built 2026-12-23, not released: page, payments, receipt, cash drawer, returns, barcode labels. Specifications improved 2026-12-23, not released: one or several answers, dates, groups, required, and Table answers that replace size charts (nutrition facts too). Upstream 1.3.0 merged. Product import from CSV built 2026-12-22, not released (step 5). Own order labels, cancel reasons, top menu and home page sections built 2026-12-22, not released (step 4b complete); shops that grow into other goods checked. The shop's own questions (checkout and products) and own words built 2026-12-22, not released (step 4b, items 1–3). Shop setup guide with examples, module switches, Toys and Clothing demo shops built 2026-12-22, not released (step 4). Better variations (photo per colour, colour circles, size charts, stock history) built 2026-12-22, not released (step 3). Courier cash matching built 2026-12-22, not released (step 2). Product details and filters (age, brand, size, RAM…) built 2026-12-22, not released: step 1 of [SHOP_TYPES_PLAN.md](SHOP_TYPES_PLAN.md). Public demo (D-063): README links a demo shop + admin (admin / admin) running as a separate demo-mode copy on the test server, admin fully view-only since 2026-12-20 (only looking around, no saving), data reset every few hours. Public launch 2026-12-15: open-source repo `hellosquare`, release v1.1.0. Open-core switch (D-061/D-062): AGPL-3.0-only licence with NOTICE, TRADEMARKS and CLA; README rewritten; add-on system (`app/Addons`, guide in docs/ADDONS.md); office phone, five designed landing templates and 26 print designs moved to private Pro add-ons (separate repo, not in this one). Earlier: admin redesign (1:1 design kit), bell read state, sign-out to admin login, phone-keyboard fix and floating-label sign-in boxes merged to `main` and deployed 2026-12-12 (879 Pest tests pass). Local, not committed (2026-12-14): storefront builder (D-054: drag-and-drop home sections, product page and footer options, custom CSS with safe mode) and the admin menu keeping its scroll place.
**Overall:** 🟢 v1.0.0 — all 14 phases done. Installer verified on a real VPS. Live integration accounts remain (owner action, see NEXT_STEPS.md).

| Phase | Status |
|---|---|
| 1. Requirements, architecture, repo, docs | ✅ Done; owner answered Q1–Q4 |
| 2. Foundation (auth, roles, settings, admin shell) | ✅ Done — PR #1 |
| 3. Catalog, inventory, storefront | ✅ Done — PR #2 |
| 4. Cart, checkout, orders, customers | ✅ Done — PR #3 (140 Pest + 4 Playwright tests) |
| 5. Landing pages, bundles, coupons | ✅ Done — PR #4 (159 Pest + 6 Playwright tests) |
| 6. Fraud detection & incomplete checkouts | ✅ Done — PR #5 (178 Pest + 8 Playwright tests) |
| 7. Courier integration | ✅ Done — PR #6 (198 Pest tests); Carrybee waits for official docs |
| 8. Payment gateways | ✅ Done — PR #7 (212 Pest + 8 Playwright tests); real gateways untested without sandbox credentials |
| 9. SMS notifications | ✅ Done — PR #8 (218 Pest tests); own list of providers with failover since 2026-12-24; needs a real test (R3) |
| 10. Advertising & analytics tracking | ✅ Done — PR #9 (230 Pest + 8 Playwright tests); real pixels untested without owner IDs/tokens |
| 11. Reviews, CMS, SEO, order tracking | ✅ Done — PR #10 (254 Pest + 14 Playwright tests) |
| 12. AI product recommendations (optional) | ✅ Done — PR #11 (263 Pest + 14 Playwright tests); real Claude/OpenAI calls untested without an owner API key |
| 13. Security hardening, performance, full testing | ✅ Done — PR #12 (271 Pest + 22 Playwright tests); real-VPS load test pending |
| 14. Installation, deployment, open-source release | ✅ Done — PR #13, v1.0.0; installer/updater verified on a real 1 GB Alibaba Cloud server (v1.0.1 fixes) |

## What exists right now
- 2026-12-22: **bugs B1–B11 fixed** (stock on save, refunds, coupons, courier weight and more; KNOWN_ISSUES.md). Not released yet.
- 2026-12-22 (before those fixes): **code scan, documents only**. 10 open bugs, 2 of them high (KNOWN_ISSUES.md), no serious security hole
  found, and a list of what is missing to suit any kind of shop (same file, "Gaps"). Nothing fixed or built yet.
- **Release 1.3.0 (2026-12-22):** **production check, second round** (orders placed in the same second, abuse limits, permissions sweep, payments that need a review, all shop texts in Bangla) and the **Resource usage** page. See the log.
- **Release 1.2.1 (2026-12-22):** 1.2.0 plus dependency security updates; README shows screenshots; the demo shop shows an own-AI landing page, view-only.
- **Release 1.2.0 (2026-12-22):** everything below up to the production check is on `main` and released; 1214 Pest and 37 browser tests pass.
- 2026-12-22: **own-AI landing design made safe**
  (allow-list check, order form outside the design, sealed saved design, limits; D-064) and **ad tracking for every
  shop event** on Meta, Google and TikTok (18 events, browser + server, table in INTEGRATIONS.md). Not yet checked
  against real ad accounts. The production check is not finished: see NEXT_STEPS.
- 2026-12-22: **landing pages, second round**.
  The landing order form works in a browser again (it had not since 2026-12-06: totals did not follow the quantity
  and typed details never reached the server). New: "New landing page" as its own screen, top bar colour, per-block
  font / size / colour / alignment / animation, four new blocks, and a page designed by the owner's own AI with
  photo places (D-064). The order-form fix is in 1.2.0.
- 2026-12-21: **production check, first round**.
  Safer online payments (repeated gateway notices, late confirmations, "Money to give back" list and bell item,
  unpaid orders cancelled by status), landing order form that keeps working while the page is edited, own sign-in
  details only on Profile, "Forgot password" without hints, courier parcel record never lost. See the log.
- Local, on `feature/admin-redesign` (not committed yet, 2026-12-15): **product page design + short links** (D-060).
  Products → product → "Design this product's page": text, picture, HTML code and order-button blocks, CSS, placement
  (instead of / under the description / under the photos), per-product hiding of reviews, related products etc.
  Drawn in an isolated box (shadow DOM) so it cannot break the shop; `?safe-mode=1` shows the default page. Optional
  short link per product (shop.com/eid-panjabi); old slugs and short links redirect. Guide: docs/guides/PRODUCT_PAGES.md.
- Local, on `feature/admin-redesign` (not committed yet): **office phone (PBX), D-057**. Settings → Phone (PBX):
  switch on, paste the PBX's WSS address + SIP domain, give staff their lines (extension + PIN, encrypted). Staff get
  a phone button on every admin page; Call buttons dial through the PBX; incoming calls show the caller's orders;
  every call is saved (attempts + note on the order, talk time timed by the server, recordings); Calls page with
  missed → call back. Works with any WebRTC PBX. Tried with the demo phone
  only (no real PBX yet). Now a Pro add-on (guide in the add-on).
- Local, on `feature/admin-redesign` (not committed yet): **server-side tracking choice** (D-058): Settings →
  Tracking → Built in (default) / Built in + Cloudflare Google tag gateway / Stape or own server GTM / Off; TikTok
  shop events and better GA4 purchases from the server; hashed shopper details for Google. **AI assistants and
  agents** (D-059): open ordering API `/agent/v1` + MCP `/agent/mcp` (cash on delivery, same fraud checks, "AI
  agent" badge in Orders), `/llms.txt`, Markdown product pages, AI rules in robots.txt, richer product structured
  data. Tried locally only; no real ad accounts, Stape, Cloudflare or assistant yet. Guide: docs/guides/AI_AGENTS.md.
- Local, on `feature/admin-redesign` (not committed yet): **bKash works end to end in the sandbox** (pay, confirm,
  refund tested for real) and **no cash on delivery for low delivery success** (D-055): Fraud rules → "No cash on
  delivery below (%)"; checkout greys out COD for such numbers and asks for the bKash advance first; no order and no
  Purchase without a confirmed payment. Live bKash keys: owner sends them, they go only on the server (never git).
- Local, not committed: **drag-and-drop landing page builder** with live preview, a Design tab on every block,
  6 new blocks (reviews, trust badges, offer strip, before/after, call/WhatsApp, space), video upload and
  5 new Bangladeshi-style templates with previews.
- Local, on `feature/admin-redesign` (not committed yet): **page buttons on every list** (banners, pages, roles,
  categories, a customer's orders and the shop's My account orders added; five lists moved to the admin pager) and
  **friendly error pages** (404/500/503 …, English + Bangla); home page sections fail on their own. 984 Pest tests pass.
- Local, on `feature/admin-redesign` (not committed yet): **printing**: 15 invoice + 20 sticker designs at real
  paper sizes, Settings → Printing (per-courier designs, shipping note, SKU prefix), Print menu on the orders list,
  picking list, delivery sheet, printed / not printed mark.
- Local, on `feature/admin-redesign` (not committed yet): **orders list**: status tabs reordered (Processing
  retired, Incomplete after Pending, no tab scroll bar) and six row layouts, Table by default, picked per staff
  member from the Layout menu (source logo, product photos with quantities, area check, Hold, success ring with
  orders/cancelled/Pathao/reports). Pathao shows its parcel count beside its rating when the shop's Pathao
  account gets counts, else "Count not available" (2026-12-15).
- Merged and released:
  **whole admin redesigned from the owner's design kit (D-050)** — every screen in the new look (light/dark,
  desktop/tablet/phone), plus the features the design showed: exports, trusted numbers, per-product delivery
  charge, staff SMS, checkout recovery tracking, landing templates, required two-step, signed-in devices,
  role descriptions/permission grid, shop closed mode, SEO/indexing, storefront options, auto-block, AI limits.
  Owner decisions waiting: see NEXT_STEPS.md.
- Merged and released: **EcomDrive connection (D-049)**.
  Settings → EcomDrive: paste business ID + key, Connect (tested first). Orders go to EcomDrive's Web orders
  (online-payment ones once paid), incomplete checkouts as leads; EcomDrive's signed webhook plus an hourly
  catch-up move the status here; orders it runs are locked here (status, edit, courier); Purchase waits for its
  approval; every product/variation gets a SKU. Disconnect is one button: orders unlock and keep their status.
  Owner guide: docs/guides/ECOMDRIVE.md. Not yet tried against a real EcomDrive account. Product/stock sync = phase 2.
- Local, committed on `feature/storefront-redesign` (not deployed): whole-project security review 2026-12-07 with
  fixes and new tests (644 Pest tests pass), packages updated to current security releases. Open owner
  decisions (git history clean-up, setup key, signed updates) are in docs/KNOWN_ISSUES.md.
- Local, committed on `feature/storefront-redesign` (not deployed): parcel booking with Steadfast, Pathao and
  Carrybee from the order page ("Confirm & send" on new orders, courier logos, Set up links) and from the orders
  list ("Send to <courier>" per row, courier choice for bulk). Steadfast and Pathao drivers checked against their
  official guides; Carrybee driver built from its official v2 guide (book, track, cancel, stores, webhooks).
  Settings → Couriers lists the pickup stores after "Test connection". Steadfast keys work locally (balance read);
  Pathao and Carrybee need the owner's keys; Pathao's sandbox did not answer from here.
- Local, committed: admin look changed again to a clean shadcn-style look (white, DM Sans, grey sidebar with
  sections, rounded cards), replacing the Seller Central look; dashboard without the order table (To do rows open
  the matching order list), sales bar chart; Fraud check with "Paste & search" (finds the mobile number in pasted
  text), courier logos, report table, and a shake / phone vibration for risky numbers.
- Deployed 2026-12-06: orders list redesigned (cards on phones/tablets, table on wide screens) with product photos and
  quantities, call/WhatsApp buttons, address, delivery charge and a courier success ring (Carrybee name, Pathao rating,
  Steadfast record, fraud reports) with "Check record" right on the row; orders edited on the order page itself;
  checkout saves an incomplete checkout as soon as a full phone number is typed; courier records now Steadfast,
  Pathao and Carrybee only (RedX and Paperfly removed, D-047); clearer "not reachable" messages.
- Deployed 2026-12-06: new admin look in the Amazon Seller Central style (navy header with search, slate menu bar)
  and a new dashboard: Actions counts that filter a most-urgent-first order table, sales summary, order flow,
  courier performance, payments, inventory; each role sees only what its permissions allow. Store visitors are
  counted per day (from 2026-12-06). "Fraud check" is back in the main menu and in the header search dropdown.
- Deployed 2026-12-06 (D-048): 18 BD order statuses in workflow order with follow-up reminders, good/damaged returns
  and status correction; order editing before the courier; reviews need sign-in; shopper profile pictures.
- Product questions (ask on the product page, answer in admin), admin view of signed-in shoppers' carts and
  wishlists, back-in-stock SMS sign-ups, pre-orders (coming-soon waitlist or 50%/100% advance) on products and
  landing pages (D-047); checkout for every screen size, live search, WhatsApp order message,
  shoppers stay signed in 400 days — all deployed 2026-12-06.
- Installs: VPS one command (`scripts/get.sh`, sslip.io address, "Connect your own domain" in admin via `scripts/server-helper.sh`); shared hosting web setup at `/setup` (`bootstrap/first-run.php`, `App\Domain\Setup`, `App\Livewire\Setup\Wizard`, root `.htaccess`), guide docs/guides/SHARED_HOSTING.md.
- Release tooling: `scripts/install.sh` (Debian 12/13), `scripts/deploy.sh`, `scripts/backup.sh`, `scripts/loadtest.sh`; beginner guides in `docs/`.
- Owner configuration: no business details, keys or pixels are built in; everything is set per shop in the admin panel (secrets encrypted) or `.env` (`.env.example` lists every variable). Demo texts load only with demo data.
- Hardening & performance: CSP structural rules, security checklist updated, `ecom:benchmark`, query budgets per page, `docs/PERFORMANCE.md`, `scripts/loadtest.sh`.
- Recommendations: "You may also like" from products bought together in real orders (no AI needed); optional "Ask us" shopping assistant on the home page (Claude via the official Anthropic PHP SDK, any OpenAI-compatible provider, or a demo assistant), database-grounded, cached, rate limited and capped per month (Admin → Settings → AI assistant).
- Content & SEO: product reviews (photos, verified-purchase badge, moderation, shop replies, star ratings on cards, sample reviews hidden in production), 8 starter information pages (Bangla/English templates) in the footer, home banners (slider + promo row with dates), Storefront settings page, robots.txt (blocks everything in demo mode), sitemap.xml, Meta/Google product feed at `/feeds/products.xml`, customer order tracking page (order number + phone, optional SMS code, secret link from the thank-you page).
- Tracking: Meta Pixel + Conversions API, GA4 + Measurement Protocol, Google Ads conversion, GTM dataLayer, TikTok Pixel + Events API, Microsoft Clarity. Shared event IDs (no double counting), server outbox with retries and a log in admin, optional consent banner, Purchase only for real/verified orders. Never loads or sends in demo mode.
- SMS: queued customer notifications (6 events, Bangla/English templates, toggles), SMS settings with test send, balance and log.
- Payments: bKash, SSLCommerz, aamarPay, manual Send Money, demo gateway; secure callbacks/IPN; reconciliation; refunds; payment settings; order payment page; advance payments from fraud rules.
- Couriers: Steadfast + Pathao drivers (booking, tracking, webhooks), demo courier; courier settings with test connection and webhook URLs; order page booking panel; bulk send; 30-min sync. Untested against real courier accounts (needs owner credentials).
- Fraud protection: risk score per checkout (own history, Steadfast official score, blocklist, velocity, value), configurable bands, SMS OTP, on-hold orders, fraud rules admin with a test tool; hourly retention pruning. SMS through the owner's own list of providers (untested with a real account).
- Marketing: drag-and-drop landing page builder with live preview (17 block types, design options, 10 templates, offer prices, free delivery, auto coupon, countdown), combo/tier bundle offers, coupons; one PricingEngine for every total.
- Storefront (Bangla): home, categories, product pages, search, cart, one-page COD checkout, thank-you page.
- Admin: orders (filters, bulk status, calls, notes, assignment, invoices), phone orders, customers (block, notes), incomplete checkouts (Orders → Incomplete tab: call, confirm or mark), products/categories/stock, delivery zones & checkout settings.
- 545 thanas/upazilas + 3 delivery zones seeded on install.
- Admin panel at `/admin`: staff login (+2FA), employees, roles & permissions (escalation-safe), business settings, audit log, profile.
- Commands: `ecom:install`, `ecom:doctor`, `ecom:sync-permissions`.
- Demo staff (demo mode only): `<role>@demo.ecom.test` / `demo-password` (e.g. `super-admin@demo.ecom.test`).
- ⚠️ CI workflow file exists locally but is not pushed: the GitHub token needs the `workflow` scope (`gh auth refresh -h github.com -s workflow`).
- Laravel 13.44.1 skeleton, committed.
- Installed: Livewire 4.4, spatie/laravel-permission 8.5, Fortify 1.44, Pest 4.7 + Laravel plugin, Larastan 3.15.
- Research: `docs/research/{couriers,payments,tracking,sms}.md`.
- Architecture, plan, decisions, risks: `docs/`.

## Local development environment (maintainer machine)
- Windows 11, PHP 8.3.36 (winget), Composer 2.11.3 (`%USERPROFILE%\tools\bin`), Node 24.22 / npm 11.19.
- MariaDB 11.8.10 portable at `%USERPROFILE%\tools\mariadb-11.8.10-winx64`, data in `%USERPROFILE%\tools\mariadb-data`, port 3306, localhost only. Databases: `ecom`, `ecom_test`, `ecom_e2e` (browser tests, wiped each run).
- Start DB: `& "$env:USERPROFILE\tools\mariadb-11.8.10-winx64\bin\mariadbd.exe" --datadir="$env:USERPROFILE\tools\mariadb-data" --port=3306 --bind-address=127.0.0.1`
