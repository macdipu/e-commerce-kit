# Changelog

All notable changes are documented here. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versioning: [SemVer](https://semver.org/).

## [Unreleased]

### Changed
- English SMS write "Tk" instead of "৳", which made them cost like Bangla ones.
- The shop footer and the "coming soon" page no longer show the software credit and source code link (D-070).
- The demo shop is now one toy shop with drawn pictures. The food, toys and clothing samples and the `DEMO_SHOP` setting are gone. Shops that already loaded a demo keep their data.
- New look for the shop, like a real shopfront: a signboard header with a striped awning, products on shelves with price tags, order totals as a paper receipt, all in the shop's own two colours. Visible labels at checkout, easier menus on phones.
- New look for the admin: calm teal, softer status labels, side menu in clear groups, "Needs your attention" first on the dashboard.
- SMS and email: make your own list of SMS providers (any company with a web API, local or global) and email accounts. Put them in
  order, switch them on or off, and let the next one take over when one fails.
- **Changed**: Bulk SMS BD is no longer built in and `BULKSMSBD_*` in `.env` is no longer read. Add your provider again in
  Settings → SMS ([guide](docs/guides/SMS.md)).
- The software is now called E-Commerce Kit. New order numbers start with `EK-`.
- The one-line installer works without a published release, and keeps SSH open when it uses another port than 22.
- The currency can be changed in Settings → Business (13 to choose from; taka by default). bKash, SSLCommerz and aamarPay are offered only when the shop sells in taka.
- Customers abroad can order with their own phone number, typed with the country code.
- Admin "Product details" is now "Specifications", with a short note on what a specification is.
- "Add specification" is a three-step dialog with a live preview: name, how it is answered (cards with examples), then choices or unit.
- Size charts are now Table specifications. Each old chart is copied for the same categories and products, with the "Size chart" button kept. The separate Size charts page, its menu item and the size chart pickers in Categories and the product form are gone. The old `size_charts` table is kept, unused.

### Added
- Guided setup: choose your SMS company (Green Web, Alpha SMS, Bulk SMS BD, Twilio) or email service (Brevo, Resend, SMTP2GO, Gmail, Zoho Mail) and follow its steps; the technical details are filled in. "Custom" works for any other.
- Sending limits: a limit a day, week and month for each SMS provider and email account, and a monthly budget for all SMS. The next account takes over when one is full, a part is kept for verification codes and password resets, and you are warned in time. Limits are optional and never set for you. "Suggested savings" picks the cheapest SMS choices ([guide](docs/guides/SENDING_LIMITS.md)). Run `php artisan migrate`.
- REST API for a customer mobile app (`/api/v1`): browse, sign in, cart, checkout, online payment, orders and wishlist. Off until you switch it on in Settings → Website & domain ([guide](docs/guides/CUSTOMER_API.md)).
- Stock counts: print a count sheet on paper, without the stock in the system on it.
- Expenses: tick "Every month" for costs such as rent, and add them again next month with one click. Expenses and Profit can be downloaded as a CSV file.
- Emails: ask customers for a review three days after delivery (off by default), and write your own words for each customer email.
- Landing pages offer gift wrap when it is switched on. The brand on a product page opens all products of that brand. The product import has a "Warranty (months)" column.
- VAT (Settings → Shop setup, off by default): enter your VAT rate in Settings → Business, or another one on a product. Prices and totals stay the same: invoices and receipts say how much of the total is VAT, and the Profit page takes it off and lists it by rate. Ask your accountant which rates apply.
- Products sent online (Settings → Shop setup, off by default): e-books, courses, software or designs. On the product, choose "How it is sold", add files (up to 200 MB each) or a text with a link. Customers pay online, give no address, and find everything on their order page as soon as they paid; the order is then delivered by itself.
- Bookings (Settings → Shop setup, off by default): services with a time. Set the days, times and places on the product; customers choose a free time. The Bookings page shows who comes when, and staff can change a time. The customer comes to you, or you go to them.
- Age limits (Settings → Shop setup, off by default): set an age on a product. Customers confirm it when they order, and the invoice says to check it.
- Expiry dates (Settings → Shop setup, off by default): enter the date and batch number when a purchase comes in, or later for goods in stock. The Expiry dates page and the bell show what has expired or will within 30 days, and "Throw away" takes goods out of stock as a loss. What is left of a batch is worked out from your stock, as if the goods that expire first are sold first.
- Wholesale prices (Settings → Shop setup, off by default): make groups of customers with a percentage off everything, or a price per product and from how many units. Customers see their prices after signing in; you also get them on phone orders and at the Counter. Offers and coupons do not come off wholesale prices. New permission "Set wholesale prices and who gets them".
- Buying on account (Settings → Shop setup, off by default): customers you approve take goods now and pay later, up to a limit you set, on the website, on phone orders and at the Counter. The Money owed page shows who owes what; record what they pay and it pays the oldest orders first. Goods that come back come off the bill. New permission "Let customers buy on account, and record what they pay".
- Branches and warehouses (Settings → Shop setup, off by default): each place has its own stock, and you move goods between them. The website sells from the main branch; counter sales, stock counts and purchases use the branch you choose. An employee can be limited to one branch and then sees only its orders and stock. The Branches page shows each branch's sales and profit.
- Kitchen screen (part of Restaurant): new, cooking and ready orders with their add-ons and notes, a sound for new orders, and orders for later kept apart.
- Own delivery staff (Settings → Shop setup, off by default): give orders to your own people. They see only their orders on their phone, with the address, a call button and the money to take. You see the cash each of them holds and record what they hand in.
- "Restaurant & fast food" in the example lists of Settings → Shop setup.
- Restaurant (Settings → Shop setup, off by default): opening hours with a "Stop taking orders" button, "Sold out today" in the Products list, which ends by itself the next morning, and tables with a printed QR code. Guests scan it and order, and the table shows on the order.
- Delivery and pickup times (Settings → Shop setup, off by default): customers choose a day and time from the ones you set, each with a limit on orders if you like. Staff can choose or change the time too.
- Collect from the shop (Settings → Shop setup, off by default): customers and staff can choose to collect an order, with no address, delivery charge or courier. Mark it ready, then take the money and hand it over in one step.
- Add-ons and choices with a price: in Settings → Order questions, a product question can offer several choices to tick, and any choice can cost extra ("Extra cheese = 50"). The product page shows the new price at once, and the server adds it on the website, landing pages, phone orders, the counter and AI agents. Bundle offers and quantity discounts are given on the product, not on its add-ons. You can now have 100 questions.
- The Counter asks the questions of a product, such as its add-ons.
- Warranty and serial numbers: set a warranty in months on a product, and tick "Has serial numbers" to write down the serial number or IMEI of each unit on the order. The warranty starts on the day of delivery. Customers see it on the product and Track order pages, and it prints on invoices and counter receipts. The new Warranty check page finds a sale by serial number, order number, mobile number or name.
- Gift wrap: customers can add wrapping, at a price you set or free, and a message at checkout. Print a gift slip with the message and items but no prices. Off until you switch it on in Settings → Delivery & checkout.
- Emails to customers about their order: received, sent, delivered, cancelled, and your answer to a request. All off until you switch them on in Settings → Email, which also needs "Send with SMTP". Only customers who give an email address get them.
- "Order again" on the Track order page and in My account puts the items of an earlier order in the cart, at today's prices.
- Customers can cancel, return or exchange from the Track order page. Before you confirm an order they cancel it at once; after that they ask, and you answer in the new Customer requests page. Returns and exchanges, with photos, are off until you switch them on in Settings → Order management, where you also set how many days customers have.
- Items that came back: on a delivered or partly delivered order, record which items returned, good or damaged, and the money you gave back. Stock, "Best selling", dashboard sales and Profit follow, so partly delivered orders now show their real profit.
- Counter sales (Settings → Shop setup, off by default): a Counter page to scan or search products, take cash, bKash, Nagad or card, show the change and print a 58 or 80 mm receipt. Sales use the website's stock and are saved as paid, delivered orders with a payment record; the buyer's phone is optional and no SMS, courier booking, order sync or ad event follows. New permission "Sell at the counter", given to roles that can create orders.
- Suppliers and purchases (Catalog → Purchases): record what you order from each supplier, receive the goods all at once or in parts, and stock goes up while the cost price becomes the average of old and new stock. Record what you pay each supplier and see what you still owe. New permission "Buy stock from suppliers", given to every role that can already adjust stock.
- Profit and Expenses: record what the shop spends (ads, rent, salaries, packaging and more), and see what it earned each month: sales, less the goods sold, courier charges, damaged or missing goods and expenses. Also by product and by order, with the last 6 months side by side. The page says so when a cost price or courier charge is missing. New permissions "See what the shop earns" and "Record expenses", given to Super Admin and Admin only. VAT is not worked out.
- Stock counts (Catalog → Stock counts): count every product, one category, or only what you scan. Type the numbers or scan barcodes, look at the list of differences, then correct the stock in one press. The shop can stay open: sales during the count are taken into account, and a product someone corrected in the meantime must be counted again. Uses the existing "Adjust stock" permission.
- Dashboard: money given back at the counter comes off the sales figures, and counter sales are left out of the delivery success rate and the courier money tiles. A manager can count and close a drawer a cashier forgot to close (Cash drawers).
- Barcode labels: tick products in the Products list and choose "Print barcode labels". Each variation gets a label with its name, price and SKU barcode, on a 38 × 25 or 50 × 30 mm roll or an A4 sheet, as many copies as you need. The Counter's search reads them when scanned.
- Returns at the counter: find a sale by its receipt number, take back all or part of it, and give back that part of what was paid by cash, bKash, Nagad or card. The goods go back into stock, cash comes out of the drawer, and a sale brought back in full becomes Returned.
- Cash drawer for each cashier: open it with the cash already in it, close it with the cash counted. The page shows what should be there and asks for a note when it differs. A drawer report prints on a receipt roll, and staff who see reports get a Cash drawers list with the cash missing in the last 30 days.
- Specifications: one or several answers per list, a whole list pasted at once, Date answers, a note for staff, "Must be filled in", and groups that become headings on the product page (Display, Battery…).
- Table answers for size charts, nutrition facts and similar: a standard table for its categories, which a product can change for itself. Size charts open from the "Size chart" button; other tables show under the description. Food examples include "Nutrition facts".
- Product import reads dates (2027-03-12 or 12/03/2027) and refuses two answers for a one-answer list.

### Fixed
- Checkout: the box for the SMS code no longer closes by itself when "Place order" is pressed quickly.
- Messages such as "Refund recorded." and "Status changed" on the order page, "Notes saved." on the customer page and the page design message now show at once. They used to appear only on the next page you opened.
- Ticking two add-ons quickly on a product page could lose the second one, so it was missing from the order.
- Closing the storefront preview while it was still loading could leave the preview on for the staff member who opened it. Customers never saw it.

## [1.3.0] - 2026-12-22

### Added
- Resource usage page in the admin: how full the hosting is, what uses the most, when it was busy with how many visitors, and plain advice. Works on shared hosting, cPanel and VPS.
- Staff with the payments permission can settle an online payment that "needs a review": record the amount that arrived, or close it.
- Bangla for 134 shop texts that were still English.

### Fixed
- Orders for the same product placed in the same second no longer fail with a database error; they wait for each other. Update if you run campaigns.
- Two payments for one order confirmed at the same moment are both recorded.
- A shopper who signed in with Google and has no number yet gets a message instead of an error when writing a review.

### Security
- Limits on photo uploads before sign-in, on the size of webhook calls, on page calls per visitor and on SMS codes requested at the same moment. Old carts and unused uploads are deleted.
- Updated the Markdown library to its fixed version (dependency advisory).

## [1.2.1] - 2026-12-22

### Security
- Updated the sign-in and encryption libraries to their fixed versions (dependency advisories).
- The password-confirm and e-mail verification limits count on their own counters.

## [1.2.0] - 2026-12-22

### Added
- Landing pages: "New landing page" is its own screen with the product chosen up front; the top bar takes the shop colour and can be recoloured or hidden per page; every block has font, text size, colours, alignment and an entry animation; new blocks Headline, Testimonials, Colours and sizes, Photo with text; six Bangla fonts (self-hosted).
- A landing page designed by the owner's own AI: the admin writes a short prompt, the owner brings back one HTML file, the shop checks it, the owner fills the photo places, previews and publishes. The order form, product name and price always come from the shop.
- Ad tracking reports every shop event to Meta, GA4 / Google Ads and TikTok from the browser and the server with one id: category and cart views, wishlist, option choice, lead (a valid phone number), delivery step, order placed, sign-up, contact taps, next to the existing page view, product view, search, add to cart, checkout, payment and purchase. Table in `docs/INTEGRATIONS.md`.
- A list of money to give back (payments that arrived for cancelled or already paid orders), with a bell item.
- The public demo admin is view-only: every screen can be opened, nothing can be changed. Demo data has a second landing page drawn from an own-AI design.
- Generated price, delivery, coupon and stock combinations in the test suite.

### Fixed
- The landing page order form did not work in a browser since 1.1.0: totals did not follow the quantity and the typed name, phone and address did not reach the server. Update if you use landing pages.
- Online payments: repeated gateway notices, late confirmations and an unreachable gateway no longer mark a real payment as failed or count it twice; unpaid orders are cancelled by status.
- A landing order form keeps working while its page is being edited.
- A booked courier parcel is never lost when the order update fails.
- Request limits: every limited page counted on one shared counter per visitor, so a shopper who browsed quickly (or several shoppers behind one mobile network address) could be shown "Too many attempts" on the thank-you or payment page after a real order. Each route now has its own counter; thank-you and payment pages allow 60 a minute.
- Bangla shop: the order button, pre-order texts and sign-in links on checkout and landing order forms were shown in English.

### Security
- Staff change their own e-mail and password only on the Profile page; "Forgot password" gives no hints and cannot be flooded.
- An own-AI landing design is checked against an allow-list, cannot load anything from another site, cannot cover or restyle the order form, is sealed when saved and is limited in size; see `docs/DECISIONS.md` D-064.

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
