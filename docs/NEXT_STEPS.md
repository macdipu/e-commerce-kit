# Next Steps

## Now (written 2026-12-25)
- Sending limits (D-072): run `php artisan migrate` after updating. Add the real accounts, set their limits, send one test through each and
  compare the count with the company's own page after a few days.
- Customer app API (D-071) is built, not released: run `composer install` and `php artisan migrate` after updating. When an app is
  planned, decide first: Google sign-in, push messages, returns and home page banners are not in it. Try one real bKash payment through it.
- The demo shop is new (D-069). Load it again on the public demo, and take new screenshots for the README.
- The shop window (D-068) is live on store.macdipu.com, not released yet. Take new screenshots before a release.
- Give the kitchen test that travels to 2026-12-24 a date that does not run out (`tests/Feature/Riders/KitchenAndRidersTest.php`).

## First (written 2026-12-24)
- Look through the new design (D-067) and take new pictures for `docs/screenshots`.
- Push the rename and licence credit to GitHub **before** installing on a server: the installer downloads the code from there.
- Try `scripts/get.sh` on a fresh Debian 12 or 13 server (install without a release, SSH on another port): not tried on a real server yet.
- Add your SMS providers and email accounts (Settings → SMS, Settings → Email) and send one real test through each.
- Keep `LICENSE` and `NOTICE`. The credit on the shop pages was removed with the author's permission, as reported by the owner (D-070).
- Run the Playwright suite: checkout phone box, order numbers (EK-) and delivery fields changed.

## Start here next session (written 2026-12-22)
> 2026-12-23: Specifications reworked (see DEVELOPMENT_LOG) and upstream 1.3.0 merged on `main`, not pushed. Size charts
> are Table specifications now. Later, once every shop has migrated: drop the unused `size_charts` table and the two
> `size_chart_id` columns.
>
> **Step 9 is built** (Counter page, payments, receipt, cash drawer, returns, barcode labels). Follow-ups done too.
> Playwright suite passed 2026-12-23 with the module on and off (51 passed, 17 skipped by design, each; installed Chrome).
> `back-office.spec.js` covers a counter sale with a return, a purchase, a stock count, an expense in Profit,
> and a customer's cancel and return.
> Before release: a real USB scanner and receipt printer test.
> **Step 6 is built** (suppliers, purchases, average cost, what you owe, stock count).
> **Step 7 part 1 is built** (expenses, profit by month, product and order). Part 2 (VAT) too.
> **Step 8 part 1 is built** (customers cancel, return, exchange; items that came back). **Part 2 is built** (order e-mails,
> order again). Before release: one real e-mail through SMTP. **Part 3 is built** (gift wrap,
> message, slip without prices). **Part 4 is built** (warranty, serial numbers), so step 8 is done.
> Owner's decision 2026-12-23: build all planned features first, release after. 10 (restaurant) and 11 (branches) are done. Step 12: done (no points or store credit: owner said not needed). VAT is built too (inside the prices; rates to check with an accountant). The small leftovers are built. B12–B15 fixed 2026-12-24 (KNOWN_ISSUES.md); run the browser tests again before release. **Next: release preparation** (practice update from the last release, code review, release notes).
> Bookings, not built: reminders by SMS, a choice of staff member, closed days (remove the times instead). Online products, not built: a different code for each buyer.
> Buying on account, not built: SMS reminders, statements to print, and cash from these customers in a counter drawer.
> Branches, not built: a transfer that waits until the other branch confirms it, and website orders sent from another branch.

State: shop plan steps 1–5 and 4b are committed on `main`, **not released**. Check `git status` for what is not pushed yet. 1,385 Pest tests pass.

**Next to build: step 9, counter sales** ([SHOP_TYPES_PLAN.md](SHOP_TYPES_PLAN.md), Release C). Suggested order:
1. A `counter` module, off by default, in `ShopTypes/Modules::LIST`, switched on in Settings → Shop setup. The
   installation wizard asks nothing new. Off: no menu, page or permission is shown.
2. How an order is handed over (courier, pickup, counter), so a walk-in sale needs no name, phone or address. Check
   everything that expects them: couriers, SMS, fraud check, customer list, invoices, ad tracking, reports.
3. Counter screen: search or scan an SKU, cart, discount, cash / bKash / card, change to give back, receipt. Prices,
   discounts and stock are worked out on the server, from the same stock as the website.
4. Counter money saved as payment records, as `PaymentService::recordCourierCash` does for couriers.
5. Cash drawer: opened and closed by each cashier, with the difference shown. Then returns at the counter and barcode labels.

Done when the same tests pass with the module on and off, and a counter sale lowers the website's stock at once.
It needs internet; selling offline is a separate, bigger job. After it: steps 6, 7, 8, then 10–12.

**Before a release:** back up; run the Playwright suite again (last run was before product import); try one real bKash
notice, one real refund, and one real payout file from each courier.

**Keep to these owner decisions:** setup stays short; examples are optional and nobody should feel stuck with them;
one shop can sell mixed goods and add more kinds each year; everything the customer sees can be changed.

## Bugs first, then "a shop for any business" (added 2026-12-22)
- B1–B11 in [KNOWN_ISSUES.md](KNOWN_ISSUES.md) fixed 2026-12-22, not released yet. The browser tests passed 2026-12-22 (before
  product import was added): run them again on the release version, and try one bKash notice and one refund with the live account.
- [SHOP_TYPES_PLAN.md](SHOP_TYPES_PLAN.md): steps 1 (product details and filters), 2 (courier cash), 3 (better
  variations) and 4 (setup guide and switches) built 2026-12-22, not released, and step 4b (own questions, words, order labels, cancel reasons, top menu, home page sections).
  Step 5 (product import) built 2026-12-22, not released. Next: step 9, counter sales. Questions for the owner are at the
  end of the plan.
- Courier cash: try one real payout file each from Steadfast, Pathao and Carrybee and add their column names to
  `PayoutList::WORDS`. Not covered: orders whose courier is booked in EcomDrive (no parcel is stored here).

## Production check (started 2026-12-21)
Goal: the shop is safe to install for a paying shop owner. Done so far: baseline, and the first round of fixes
(payments, landing order form, staff accounts, courier booking; see DEVELOPMENT_LOG).
- Done 2026-12-22, second round: random walk, real parallel requests, every admin action without permission, abuse
  limits, Bangla texts, speed with many orders, and the Resource usage page (see the log).
- Resource usage, still open: see it on a real VPS and a real shared hosting account (load, memory and cron there).
- Landing pages, done 2026-12-22: new page as its own screen, top bar colour, fonts / sizes / colours / alignment /
  animation per block, Headline / Testimonials / Colours and sizes / Photo with text blocks, and a page designed by
  the owner's own AI (D-064). Still open: try D-064 with real files from ChatGPT, Claude and Gemini and tune the
  prompt; a crop tool for photo places; package cards and a size / colour choice on the order form, an
  "inside / outside Dhaka" delivery choice, a thank-you step per page; a cap on the quantity of one offer.
- Own-AI design, safety pass done 2026-12-22 (see D-064 for the eight rules and the reason for each).
- Ad tracking, done 2026-12-22: every shop event goes to Meta, GA4 / Google Ads and TikTok from the browser and the
  server (table in INTEGRATIONS.md). Still open: a live check with the owner's Meta pixel, token and test event
  code (then Google, then TikTok), reading Event Match Quality in Events Manager after a day of real traffic;
  connecting Meta's own Ads MCP server for that check; Google Ads offline conversion upload for orders confirmed
  later.
- Browser journeys: the Playwright suite runs again (2026-12-22) and found a real defect (shared request limits).
  It must run before every release. Still to add: an own-AI design journey, a landing order with quantity changes,
  tablet size, English pass. Shoppers behind one mobile network address share request limits per route: watch
  the 429 count in the web server log once a shop runs ads.
- Needs the owner's accounts, one at a time: a real SMS, then Meta test events, a courier test parcel, e-mail,
  an install on the kind of hosting a shop owner would use.
- Open questions for the owner: should Pathao's webhook secret be required once a secret is saved (today a call
  without the header is accepted); should outgoing e-mail and site address settings be Super Admin only; should
  cash collected for cash-on-delivery orders be recorded; a "possible duplicate" mark for two orders from one
  number within minutes.

## Open-core launch (D-061, D-062)
- Done: WhatsApp and Facebook contact in README.md ("Not technical? We can set it up").
- Done 2026-12-15: public repo `e-commerce-kit` (fresh history), release v1.1.0 with the install ZIP, secret scanning + push protection, `main` protected. Development continues in a private repo; each public update goes through a secret and wording check first.
- Public demo (D-063): admin made fully view-only 2026-12-20; deploy it to the demo copy on the VPS when the owner asks. Move it to its own domain later (README links + nginx + certificate); watch server memory with the second copy.
- Done: CLA check on pull requests (`.github/workflows/cla.yml`, signatures on the `cla-signatures` branch).
- **Owner:** GitHub Actions did not start (account notice about billing); once fixed, CI and the release workflow run on their own.
- Build an admin "Add-ons" page: upload a licensed add-on ZIP, turn add-ons on/off (today: copy the folder into `storage/app/addons/`).
- Hosted Fraud API (Pro service) and Cloudflare tracking setup guide (sold as a setup service).
- Ask a lawyer to check the NOTICE credit term (AGPL section 7(b)) before launch.
- Pro add-ons live in a separate private repo; in development they are linked into `storage/app/addons/`.

## Immediately next (after v1.0.0)
- **Product page design + short links (local, not committed, D-060):** owner opens
  http://127.0.0.1:8080/wild-honey-offer (demo honey with a sample design) and
  http://127.0.0.1:8080/admin/products/sundarbans-wild-honey/page, tries blocks, a picture, CSS and the three
  placements, then a short link on another product. Not built yet: live preview before saving, drag-and-drop
  ordering (Up/Down for now), reusable design templates across products, a "Design page" item in the products list menu.
- **Office phone / PBX (local, not committed, D-057):** owner tries it with the demo phone at
  http://127.0.0.1:8080/admin/settings/phone (already on locally with line 101 for the owner account): Call on an
  order, the phone panel, hang up, then the order page ("Office phone calls", attempts) and menu → Calls; in the phone
  panel "Pretend a customer is calling". Then a real test: ask the PBX provider for its **WSS address**
  (or use another PBX), add one staff line, make one call to your own mobile. Not built yet: server-started
  click-to-call, transfer, ring groups/queues from the admin, a "called 0/1/2/3+ times" filter on the orders list,
  missed-call badge on the bell.
- **Server-side tracking + AI agents (local, not committed, D-058, D-059):** owner opens Settings → Tracking &
  pixels and looks at the new "Server-side tracking" card (Built in / Cloudflare / Stape / Off) on computer and
  phone; then Settings → Website & domain → "AI assistants and agents". Try http://127.0.0.1:8080/agent/v1 and
  /llms.txt (llms.txt and robots rules only show in production mode). On the live shop: paste the Meta, GA4 and
  TikTok tokens with each platform's test code and check Events Manager / GA4 DebugView / TikTok test events; if
  the domain is on Cloudflare, switch on Google tag gateway there and pick "Built in + Cloudflare"; add
  https://<shop>/agent/mcp as a custom connector in Claude or ChatGPT and place a test order (it should show the
  purple "AI agent" badge). Not built: checking an agent's signature (Web Bot Auth), Google Ads server-side (Data
  Manager API), a Google Merchant Center free-listing check for Bangladesh, WebMCP form attributes, delivery
  time / return policy in product structured data (no such settings yet).
- **bKash + no cash on delivery (local, not committed, D-055):** owner opens Settings → Fraud rules, sets "No cash on
  delivery below (%)" (e.g. 50) and what they pay first, then tries checkout with a low-success number: COD is
  greyed out, the button says "Pay ৳X with bKash"; pay with sandbox wallet 01929918378, code 123456, PIN 12121.
  Also pick bKash for a normal order and pay all of it: the order should show Confirmed at once (D-056).
  Then: owner sends the **live bKash keys** (username, password, app key, app secret and the live URL bKash gives).
  They go ONLY into the server's admin (Settings → Payments, stored encrypted) or the server's `.env`, never into
  git. Press Test connection there. Ask bKash support to switch on the IPN for
  https://<shop>/webhooks/payments/bkash/ipn (optional safety net). SSLCommerz/aamarPay sandboxes did not answer
  from here or from the Jakarta server: try them from a Bangladeshi connection or with the owner's own store IDs.
- **Landing page builder (local, not committed):** owner tries Marketing → Landing pages → New landing page → a
  template → Preview, then drags blocks, changes a background, uploads a video and checks the live preview on
  computer, tablet and phone. Server needs nothing new (videos go in pieces under the 8 MB limit).
- **Order activity log (local, not committed):** owner opens an order with many updates and checks 10 / 7 / 5 rows on
  desktop / tablet / phone with See more, and that courier updates appear there after a real Steadfast/Pathao/Carrybee
  webhook (not yet tried with a live courier account).
- **Page buttons + error pages (local, not committed):** owner opens Banners, Pages, Roles, Categories and a
  customer with many orders, and checks "Showing X of Y" with Previous / 1 2 3 / Next under each list; opens a wrong
  link (e.g. /abc-xyz) to see the friendly "Page not found" page. Not done: the product pickers inside the Coupon and
  Offer forms still list every product (fine for a few hundred; a search box would be needed for thousands).
- **Admin menu keeps its place (local, not committed):** owner scrolls the left menu down, clicks e.g. Audit log or
  a Settings page, and checks the menu stays where it was, on phone (☰ drawer), tablet and desktop; also moves
  between two fold-out groups: owner checked this with the "Test drawer" (works), then had it hidden again (only
  the browser tests turn it on, via `HS_TEST_MENU` in playwright.config.js). Also open: the mobile Orders filter
  popup sits 30px off its button (browser test fails; not caused by the menu change). The storefront `/` 6px
  sideways scroll is fixed (carousel arrows, see the storefront builder entry).
- **Storefront builder (local, not committed, D-054):** owner opens Settings → Storefront and tries: drag the home
  sections (also with a finger on a phone) or use ↑ ↓, switch some off, rename "All Products", pick 2 best sellers,
  Save, then opens the shop; Product page buttons (Buy now only / Add to cart only) and blocks; Footer & buttons
  (simple footer keeps the credit); Custom CSS with "Open shop in safe mode"; **Preview** before saving (Phone /
  Tablet / Desktop). Possible next: reorder the product-page
  blocks too, more home sections (New arrivals, Newsletter signup are still "Coming soon"), a live preview beside
  the list.
- **Incomplete checkouts (local, not committed):** now the Orders → Incomplete tab (no own page). Owner checks:
  call a lead, "Confirm order", fill what is missing, save → it appears under Confirmed; "No answer" / "Not
  interested" behave as expected. Not built: bulk actions on incomplete rows (one by one for now).
- **Printing (local, not committed):** owner opens http://127.0.0.1:8080/admin/settings/printing, picks the
  invoice and sticker designs (and per courier if wanted), then selects orders → Print → Invoices / Stickers and
  prints a real sticker on the label printer (margins "None", scale 100%) to confirm the size and that the courier
  scanner reads the barcode. Not built: the drag-and-drop template builder (owner chose not to).
- **Orders list layouts (local, not committed):** owner tries http://127.0.0.1:8080/admin/orders: the Table
  layout (option 2) is the default; the Layout menu offers Compact list, Action rail, Call centre, Labelled strip
  and Risk colour edge (options 10–14), saved per staff member. Check on a phone too. Possible next: a shop-wide
  default layout for new staff (today every new staff member starts on Table).
- **Admin redesign (branch `feature/admin-redesign`, local only, D-050):** owner looks through
  http://127.0.0.1:8080/admin in light and dark, on a phone too, and confirms these choices: (1) staff SMS uses
  "manage customers" — add a separate "send SMS" permission? (2) a fixed product delivery charge is not waived by
  free delivery over ৳X; (3) guest carts are not listed in Carts & wishlists; (4) "Abandoned today" counts checkouts
  still being typed; (5) a landing page's "no tracking" does not cover the shared thank-you page; (6) invoice PDF is
  the browser's Print → Save as PDF; (7) signed-in staff can still browse the shop while it is closed; (8) auto-block
  of repeat returners only adds to the blocklist and is off by default; (9) the AI daily limit counts per IP;
  (10) the admin language switch only changes the translated parts (most screens are English). Then merge and
  deploy when asked. Shown as "Coming soon" in the rebuilt admin (no backend yet): courier choice on create/edit
  order, bulk SMS from orders, order-number start, order workflow switches, cancellation reasons, returns window,
  invoice switches, New arrivals/Newsletter sections, Nagad online, COD advance for high risk, fraud % thresholds,
  same-device blocking, customer e-mails, extra Telegram alerts. Later: per-event tracking switches, customer e-mails, a Nagad gateway, location for devices.
- **EcomDrive connection (branch `feature/ecomdrive-connector`, local only, D-049):** owner tries it with a real
  EcomDrive account: create a website key (`ecds_…`) in EcomDrive → Settings → Integrations → External API,
  connect in Settings → EcomDrive, place a test order and check it appears in Web orders; on the live server add
  the webhook (needs a public https address) and confirm a status change comes back. Watch for: SKU matching,
  district/area names EcomDrive accepts, duplicate customer SMS (switch one side off). Then merge and deploy when
  asked. Phase 2: product and stock sync (push products/SKUs, read EcomDrive stock), courier status track.
- **Security review fixes (local, committed, not deployed, 2026-12-07):** before launch the owner decides on
  (1) cleaning personal data out of the git history, (2) asking for the setup key always on shared hosting,
  (3) signing releases. Then try `scripts/install.sh` / `deploy.sh` on a fresh Debian 12 and 13 server (helper,
  backup copy, automatic updates, HTTPS on Debian 12) and cut a release so shops get Livewire 4.4.11. Update the
  local PHP to 8.3.37 (`winget upgrade PHP.PHP.8.3`). Details: docs/KNOWN_ISSUES.md and DEVELOPMENT_LOG.md.
- **Courier booking (local, committed, not deployed):** owner adds Pathao (client secret + login email/password) and
  Carrybee (Client ID / Secret / Context) keys in Settings → Couriers, presses Test connection and picks the pickup
  store. Steadfast is set as the default courier and is real: demo orders would become real parcels, so use
  "Demo courier" for trials. On the live server: paste each webhook URL in the courier panel (Carrybee also needs
  its webhook secret saved first). Next ideas: Carrybee/Pathao delivery price before booking, bulk endpoints.
- **New admin look + dashboard (local only, not deployed):** owner tries http://127.0.0.1:8080/admin as owner and
  as sales staff. Next: bring the other admin pages (orders list, products, settings forms) into the same Seller
  Central style; demo data should set realistic dates so "waiting" times and courier bookings look real.
- **Order statuses, order editing, sign-in reviews, profile pictures (local only, not deployed, D-048):** owner
  tries Admin → Orders (status tabs, Scheduled date, Returned good/damaged, "Wrong status? Correct it", Edit order),
  the product page reviews (sign in first) and the account page picture. Deploy only when asked. Possible later:
  item-level "which items came back" for partly delivered orders, an Exchange status.
- **Questions, carts & wishlists, back-in-stock, pre-orders (local only, not deployed, D-047):** owner tries them
  locally (product page "Questions" tab, Admin → Product questions, Admin → Carts & wishlists, product form →
  Pre-order, landing page → Pre-order page). Real SMS needs a provider in Settings → SMS. Deploy only when asked.
- **Steadfast accounts (local only, not deployed):** owner adds their Steadfast account(s) in Settings → Courier
  records and checks two known numbers after midnight (today's 14 checks are used). Then try the other
  couriers' sign-ins, and deploy when the owner asks.
- **1–2 step installs built, local only (not deployed):** try `scripts/get.sh` on a fresh Debian VPS (needs a
  release ZIP on GitHub Releases) and "Connect your own domain"; try the `/setup` wizard on a real cPanel host
  (Apache `.htaccess`, cron line, folder-link fallback). Then roadmap Phase 4: customise guide and `custom/` folder.
- ✅ Deployed to the test VPS 2026-12-06 (main 48bebef): product video, mobile menu/search, customer sign-in
  choices, courier check + courier records, SMS code limits. Deploy again only when the owner asks.
- ✅ Courier records tried with real logins 2026-12-06: Steadfast, Pathao (rating only, counts hidden by Pathao) and
  Carrybee work; RedX and Paperfly removed (D-047). Local PHP needed curl.cainfo (cacert.pem) for HTTPS.
- 2026-12-15: Pathao counts per account. Some Pathao merchant accounts get parcel counts, others only a rating.
  Counts now show wherever the account gets them; otherwise "Count not available" + the rating. Settings → Courier
  records says which kind the saved Pathao login is after its first check. **To do:** try a Pathao login that gets
  counts (owner said several do) and confirm the numbers match the Pathao panel.
0. **Storefront redesign (branch `feature/storefront-redesign`, not merged/deployed yet)** (D-044). Done: home, header/footer, product page, cart drawer, checkout,
   category filters, sign in, wishlist, WhatsApp order, tuned phone header/product/home pages (2026-12-06),
   frequently bought together, footer payment logos. Still to do: fine-tuning pass of category page, cart drawer,
   checkout, account, search/track-order/info pages at phone, tablet and desktop widths; then merge to develop →
   main and deploy only when the owner says so.
1. ✅ Installer, updater and a load test verified on a real 1 GB Debian 12 server (Alibaba Cloud) — 3 installer bugs fixed. Still to try: Debian 13, and Cloudflare in front.
2. Test each integration with real sandbox/live accounts (bKash, SSLCommerz, aamarPay, Steadfast, Pathao, SMS providers, Meta, GA4, TikTok, AI).
3. Make the repository public (the footer credit links to it) and push the CI workflow.
4. Later ideas: Carrybee courier (when docs are public), Nagad/Rocket gateways, visual landing-page editor, staff mobile app.

## Owner action needed
- Run `gh auth refresh -h github.com -s workflow` so the CI workflow can be pushed.

## Questions for the owner
| # | Question | Default if no answer |
|---|---|---|
| ~~Q1–Q4~~ | Answered 2026-12-01: name **HelloSquare**, license **MIT with Attribution**, **private** GitHub repo now, **all extra features accepted** (D-015, D-016). | — |
| Q5 | Debian version on the VPS (12 or 13)? SSH access for performance testing? | Assume Debian 13 |
| Q6 | Default storefront language: Bangla or English? | Bangla UI + English admin, switchable |
| Q7 | Default delivery charges (Inside Dhaka / Dhaka suburbs / Outside Dhaka)? | ৳70 / ৳100 / ৳130 (demo values) |
| Q8 | Brand colours / logo for the demo store? | Original neutral green palette, text logo |

## Credentials & documents needed later (never commit them; give them to me only when that phase starts)
| Needed for | What | Phase |
|---|---|---|
| SMS provider(s) | API page, API key, sender ID (masking or non-masking), confirmation that server IP is whitelisted | 6 / 9 |
| Steadfast | API key + secret key (merchant panel → API) | 6 / 7 |
| Pathao | Sandbox/live client ID, client secret, merchant username/password, store ID; official docs PDF if available | 7 |
| Carrybee | Official API documentation + Client-ID / Client-Secret / Client-Context | 7 |
| bKash | Tokenized checkout sandbox credentials (username, password, app key, app secret) from bKash | 8 |
| SSLCommerz | Sandbox store ID + store password (free signup at developer.sslcommerz.com) | 8 |
| aamarPay | Public sandbox credentials work; live store ID + signature key later | 8 |
| Meta | Pixel ID, CAPI access token, test event code | 10 |
| Google | GA4 measurement ID + MP API secret, Ads conversion ID/label, GTM ID (optional) | 10 |
| TikTok | Pixel code + Events API access token | 10 |
| AI (optional) | LLM API key | 12 |
| Server | SSH access (key-based) to a test VPS | 13 / 14 |
