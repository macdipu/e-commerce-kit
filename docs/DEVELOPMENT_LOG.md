# Development Log

Newest entries at the top.

## 2026-12-26 — Guided setup for SMS and email companies (D-073)
- New: `SendingCompanies` (the list), `HasCompanies` (the drop-down), components `company-steps` and `technical-details`.
- Tests: `tests/Feature/Settings/SendingCompaniesTest.php`. Not tried: a real account at any of the companies.

## 2026-12-26 — Sending limits and SMS budget (D-072)
- New: `SendingLimits`, `LimitedTransport`, `SmsParts`, `ecom:send-waiting` (every 5 minutes), tables `sending_usage` and
  `sending_alerts`. Settings → SMS and Email have the fields, the use of each account and, for SMS, "Suggested savings".
- Message statuses `waiting` and `limited` are new. English SMS write "Tk" instead of "৳".
- Tests: `tests/Feature/Messaging/SendingLimitsTest.php` (28). Also 8 processes at once against a limit of 50: exactly 50 passed.
- Not tried: real Brevo, Resend or Green Web accounts. Whole suite: only the known `KitchenAndRidersTest` date test fails.

## 2026-12-26 — Example phone number
- Hints, messages and guides show `01XXXXXXXXX` instead of a number that could belong to a real person. Tests keep valid numbers.

## 2026-12-26 — REST API for a customer mobile app (D-071)
- New: `/api/v1` (38 addresses, `routes/api.php`, `app/Http/Controllers/Api/V1`, `app/Domain/CustomerApi`), off until switched on in
  Settings → Website & domain → Mobile app. Guide for app builders: `docs/guides/CUSTOMER_API.md`.
- New package `laravel/sanctum`, new table `personal_access_tokens`. Expired tokens are removed by `ecom:prune`.
- Orders from the app show "Mobile app". What to pay first (`purposeFor`) moved from the payment page to `PaymentService`, unchanged.
- Tests: `tests/Feature/Api/CustomerApiTest.php` (26). Also tried over HTTP on a demo shop. Not tried: a real app, real payment companies.
- Whole suite: only the known `KitchenAndRidersTest` date test fails.

## 2026-12-26 — Software credit removed from the shop pages (D-070)
- Footer and "coming soon" page: the credit line and the source code link are gone, with `x-attribution`, `ecom.attribution` and `ECOM_SOURCE_URL`.
- The owner reports the author's permission; `NOTICE` now says so. The author's own notice and `LICENSE` are unchanged.

## 2026-12-25 — One demo shop, taken from Kiddoze (D-069)
- The food, toys and clothing demo shops and their photos are gone, and so is `DEMO_SHOP`. The demo shop is now a small copy of the
  live toy shop: 70 products with real names, codes and prices, 21 categories, 4 gift bundles, its name and colours.
- Made up as before: customers, 28 orders over four weeks, courier parcels, reviews, a coupon, two offers, two landing pages, stock and cost prices.
- No photos: 17 drawings (`DemoDrawings`; new: doll, book, robot, guitar, teapot, cube). Products with the same look share one picture.
- All content is in `database/seeders/Demo/DemoShop.php`. Speed Cube and Fruit Cube join three live products each, so the demo also shows sizes and colours.
- `ecom:demo-fill` uses toy words. The browser tests order toys instead of food.

## 2026-12-25 — Shop window on the home page (D-068)
- Header: wide search box, and as many menu links as fit in their own row. Phones: a search box that is always there and stays while scrolling.
- Home page: the headline is smaller; next to it four products stand on a shelf, in tabs (our picks, under a price, gift bundles).
  Logic in `app/Domain/Content/ShopWindow.php`, view in `storefront/home/window.blade.php`. It is a home section of its own (after the categories; the owner can move it), so the page opens with the banner slider.
- Settings → Storefront: on/off and place in the list of sections; the products and the price under Shop window. The offer "beside the slider" now shows only when the window is off or empty.
- Known: `KitchenAndRidersTest` ("keeps orders for later…") travels to 2026-12-24 and fails from 2026-12-25 on. Not touched here.

## 2026-12-24 — New look for the shop and the admin (D-067)
- Shop: new header, product cards, home sections, filters, product page, cart, checkout, account pages and phone bar.
  Awning, shelf, price tag and receipt are plain CSS (`.shop-awning`, `.shop-board`, `.shop-tag`, `.shop-receipt`).
  Shared classes in `resources/css/shop.css`, colour names in `resources/css/app.css`.
- Admin: new values in `resources/css/admin.css`, side menu in groups, dashboard order changed.
- Fixed on the way: a checkout field drops its error once corrected; the filter panel no longer flashes while a phone page loads.
- The floating cart shows on computers only: on phones it covered the buttons.
- Checkout: the SMS code box no longer closes by itself (B16).
- Home page: the banner "beside the slider" looked like a stuck slide. It is now a framed offer next to the headline (computers
  only, as before), and the slider uses the full width.
- Tests also pass on MySQL (it returns JSON keys in its own order) and from a copy without `.git`. Running parts of the suite at the
  same time needs a different `TEST_TOKEN` and database for each part, or they delete each other's fake files.

## 2026-12-24 — Own list of SMS providers and email accounts (D-066)
- Settings → SMS and Settings → Email: add any number of accounts (20 at most), order them, switch them, delete them; the next one
  takes over when one fails. No SMS company is built in any more: the Bulk SMS BD code and its .env keys are removed.
- New: `AccountList`, `SmsProviders`, `MailAccounts`, `HttpSmsGateway`, `HasAccountList`, `<x-admin.account-list>`.
- An email account saved before keeps working (it becomes the first of the list). SMS settings saved before must be entered again.
- Tests: `SmsProvidersTest`, `EmailAccountsTest`. No real SMS or email was sent.

## 2026-12-24 — Named E-Commerce Kit, licence credit back, install gaps closed
- The repository is now `macdipu/e-commerce-kit`; the product name, links, demo shops and add-on test namespace follow it, also in older
  entries of this log. New order numbers start with `EK-`; saved orders keep theirs. Technical names stay `ecom`.
- Licence: `NOTICE` holds the original HelloSquare notice again, `composer.json` its licence, and the shop footer and "coming soon" page
  credit it (`x-attribution`) with a source code link (`ECOM_SOURCE_URL`). Owner's choice: nowhere else, so not in the admin or on printouts.
- `scripts/get.sh`: a public repository without a release installs its newest code instead of stopping.
- `scripts/install.sh`: the firewall also opens the port SSH really uses, so nobody is locked out.
- Counter returns: a receipt number typed without its letters is found again (it only tried the old `HS-`).

## 2026-12-24 — Bangladesh by default (D-065), other currencies possible, rest of the rebrand
- Currency: `Money::SYMBOLS` is the only list; CSV headings, print designs and gateways use the shop or payment currency.
  bKash, SSLCommerz and aamarPay are offered only in a BDT shop (`PaymentGateway::currencies()`).
- Fixed from the previous commit: "12 00" in a courier payout was read as 1200; "1250Tk" was refused; a pasted address or a date counted
  as a phone number; checkout showed a fixed "88" and could save half a number while typing; WhatsApp links put 88 before every
  number; the product export's "Price (USD)" could not be imported; choice prices with a symbol such as KSh were not read.
- A more general version (country setting, US dollars, UTC) was built first and dropped the same day: the owner sells only in Bangladesh.
- Order numbers start with the same letters everywhere (EK since the rename above).
- HelloSquare replaced by E-Commerce Kit in guides, add-on docs, design templates and comments. Kept: history (this log, CHANGELOG, DECISIONS,
  research) and the source notes of pictures and location data. `.github/FUNDING.yml` (the original author's page) removed.
- Tests: `tests/Feature/Settings/CurrencyAndAreasTest.php`. Browser tests not run.

## 2026-12-24 — Shop name E-Commerce Kit, `config/ecom.php`
- `APP_NAME` and the demo shops are named E-Commerce Kit. `ecom.attribution.customised_by` adds a line above the licence credit, which stays.
- Technical names are now `ecom`: `config/ecom.php`, `ECOM_*` in `.env`, `php artisan ecom:…`, `/.well-known/ecom`, server files,
  databases and release ZIPs. The software is called E-Commerce Kit in the admin, installer and messages.
- **Only for new installs.** A shop installed with the old names cannot be updated to this version: its `.env`, cron, Nginx and ZIP names differ.
- Updates and `scripts/get.sh` use `macdipu/e-commerce-kit`. It has no release yet, so install with `ECOM_GIT` until one is published.
- Kept: LICENSE, NOTICE, TRADEMARKS, CLA, the "Powered by HelloSquare" credit and the links to the original project.

## 2026-12-24 — Four bugs from a code scan (B12–B15 in KNOWN_ISSUES)
- Counter sales change only through `Counter\CounterReturns`: `OrderStatusService` and `PaymentService::refund` refuse them, `Order::nextSteps()` is empty.
- `Purchasing::receive`: a line whose variation was deleted (its link is emptied, `variant_title` stays) no longer moves the product's stock or cost.
- Product form: `shownCost` / `keep_cost`, like `shownStock` / `stock_change`, so an unchanged cost is not saved over a new average.
- AI agents: pre-orders answer 409 `payment_required`, like products sent online; product and quote name the advance.
- Tests in `CounterSalesTest`, `PurchasingTest`, `StockOnSaveTest` and `AgentShopTest`. Browser tests not run.

## 2026-12-23 — The small leftovers (all planned features are now built)
- Count sheet on paper (`stock-counts.sheet`); it leaves the expected stock out on purpose.
- Expenses: `monthly` and `copied_from` (migration `2027_01_17_000100`). Nothing is added by itself: the next month offers it and staff click.
  CSV of a month on Expenses and Profit.
- `review_request` e-mail (off): `hellosquare:ask-for-reviews`, hourly from 9:00 to 21:00, only orders delivered 3 to 6 days ago
  ("mail.review_days"), once, not after a return or request; at most half of the day's e-mails. Own texts: "mail.text_<event>", plain text.
- Gift wrap on landing pages, brand link on the product page (also shown when a product has no other specifications), warranty in the import.
- Tests: `tests/Feature/SmallFeaturesTest.php`.

## 2026-12-23 — Step 7, part 2: VAT
- Module `vat`, off by default. **Prices include VAT; no total ever changes.** `Finance\Vat` works out the part that is VAT. Migration
  `2027_01_16_000100`: a rate on products (empty = the shop's rate), copied to `order_items.vat_rate` and `orders.charges_vat_rate`
  (delivery and gift wrap), so a new rate never changes an old order.
- Shown on invoices, receipts and the Profit page (taken off the profit, and listed by rate). An order discount or money given back lowers
  the VAT in proportion.
- Not built, on purpose until an accountant has looked: prices without VAT, official VAT papers, VAT paid when buying goods.
- Tests: `tests/Feature/Finance/VatTest.php`.

## 2026-12-23 — Step 12, part 3: products sent online, bookings, age limits (step 12 done)
- Modules `digital`, `bookings`, `age`, all off by default. Migration `2027_01_15_000100`: `products.kind` (goods / online / booking) and
  settings, `product_files`, `booking_times`, times on order lines, `orders.min_age`. Page: product → "How it is sold" (`Products\Kind`).
  While its module is off, an online or booking product cannot be bought.
- `Handover::forLines()`: an order with nothing to send is `online` or `visit`, without address, charge or courier. The server decides
  this from the goods in `PlaceOrder`, whatever the form sent.
- `Digital\DigitalGoods` decides who may download: paid, on account, or handed over; never while a payment waits for a review or after a
  refund. Files are on the private disk (`storage/app/private/product-files`: **include it in backups**), only sent as a download, and the
  link needs the order's secret key. No cash on delivery for an order that is only sent online.
- `Bookings\Bookings`: the time travels as `answers['booking']`, so the cart, landing pages, staff orders and AI agents carry it. Places are
  counted while the product row is locked. Staff may leave the time open and set it on the Bookings page. No message is sent when it changes.
- Found by the browser journey: when the fraud check asked for an advance, an e-book order took only ৳100 and never opened. An order that is
  only sent online now always asks for the full price (`OrderPayment::purposeFor`).
- Browser suite: 51 passed, 17 skipped by design, counter on and off. The test shop now allows 200 orders an hour from one address.
- `Media\ChunkedUpload`: the upload in pieces, now shared by landing page videos and product files.
- Tests: `tests/Feature/Kinds`, `tests/Feature/Expiry`, and journeys in `back-office.spec.js`.

## 2026-12-23 — Step 12, part 2: expiry dates and batches
- Module `expiry`, off by default. Migration `2027_01_14_000100`: `stock_batches`. No new permission: "Adjust stock".
- `Expiry\ExpiryDates`: a batch describes stock, it never changes it. What is left is worked out from the stock number (goods
  without a date go first, then the first to expire), so selling needs no extra step and batches cannot add up to more than the
  stock. `InventoryService::adjust()` writes down what is left before new goods come in; goods of a cancelled or returned order
  go back into the batches. A transfer to another branch takes the dates along.
- Selling expired goods is not blocked: which units are on the shelf is only an estimate.
- Tests: `tests/Feature/Expiry/ExpiryDatesTest.php`.

## 2026-12-23 — Step 12, part 1: wholesale prices and buying on account
- Modules `wholesale` and `due`, both off by default. Migration `2027_01_13_000100`: `customer_groups`, `group_prices`,
  `customers.customer_group_id` and `credit_limit` (empty = may not buy on account), `orders.owed_off`, `customer_payments`.
  Permissions `wholesale.manage` and `credit.manage`: Super Admin and Admin have them.
- `Wholesale\Wholesale` decides whose prices apply. In the shop only the signed-in customer counts, never a typed number.
  Staff orders, counter sales and order edits go by the customer's number. `CartService::price(group: …)` marks the line
  `wholesale`, and `PricingEngine` leaves those lines out of offers and coupons. Never above the usual price.
  Product feeds, SEO data and admin lists keep the usual price. Most units in a line: 5,000 instead of 50.
- An order on account has `payment_method = 'account'`. `amountDue()` is 0, so couriers, delivery staff and online payment ask
  for nothing; what is left is `Order::owed()` = total − `owed_off` − `paid_amount`. EcomDrive gets the total as advance.
- `Credit\CustomerCredit` checks the limit with the customer row locked, takes payments (oldest orders first, one Payment row
  for each order) and undoes them. Returned goods come off the bill first; only what was then paid too much goes back.
- Profit counts a delivered order on account as sold, also while it is not paid yet.
- `pick()` in `back-office.spec.js` waits until the product is on the page: once "Create order" got to the server first.
  "Add at least one product" now goes away when a product is added.
- Tests: `tests/Feature/Wholesale`, and a journey in `back-office.spec.js`.

## 2026-12-23 — Step 11: branches and warehouses
- Module `branches`, off by default. Migration `2027_01_12_000100`: `branches`, `branch_stock`, `stock_transfers` (+ items), and `branch_id`
  on orders, drawers, stock counts, stock history and users. The stock on a product or variation stays the main branch's, so the website,
  cart and checkout did not change. An empty `branch_id` means the main branch; on a user it means all branches.
- `InventoryService::adjust(branch: …)` is still the only writer of stock. Orders give and take stock in their own branch. A counter return
  goes into the branch of the drawer that takes it back, because the goods are there.
- A transfer is one step (reason `transfer`): out of one branch and into the other, or nothing. It never goes below zero.
- The average cost price counts the stock of all branches. A product has one cost price, not one for each branch.
- `Order::seenBy($user)` limits someone who works in one branch: order pages, search, printing, requests, customers' orders, kitchen,
  delivery staff, dashboard and bell. Use it in every new admin page that shows orders. It does nothing while the module is off.
  Profit, courier cash and the couriers part of the dashboard stay for the whole shop: do not give those permissions to branch staff.
- Tests: `tests/Feature/Branches/BranchesTest.php`, and a journey in `back-office.spec.js`. 1,666 Pest tests passed; Playwright with
  counter on and off: 49 passed, 15 skipped by design, each.

## 2026-12-23 — Step 10, part 3: kitchen screen and own delivery staff (step 10 done)
- Migration `2027_01_11_000100`: `orders.rider_id`, `rider_cash` (taken / handed in, rows never changed; what someone holds is the
  difference). New permissions `kitchen.use`, `deliveries.own`, `riders.manage`; module `riders`. Admin and Manager get the kitchen and
  delivery staff pages, Sales the kitchen. Nobody but Super Admin can deliver until the owner makes a role for it.
- `Riders\Deliveries` is the only writer of the rider and their cash. An order is with a rider or a courier, never both
  (`ShipmentService::book()` refuses). Delivered = cash payment on the order + a `rider_cash` row + the status, in one transaction.
- Kitchen: Pending → Confirmed → Ready to ship, last 24 hours only, looks for new orders every 10 seconds. A cook without
  `orders.update-status` can hand over paid orders only. No phone numbers on the board.
- A delivery person sees the full phone number of their own orders, without `customers.view-phone`: they need it to deliver.
- `StaffHome`: people without the dashboard land on the kitchen or My deliveries after signing in.
- Profit does not ask for a courier charge on these orders; what the shop pays its delivery staff goes in Expenses.
- `Handover\GiveToCustomer` is the "take the money and hand over" step, shared by the order page and the kitchen.
- Tests: 1,651 Pest tests passed and 1 failed (the permission grid test did not switch on the new modules); that file passes after the
  fix. Playwright, counter on and off: 48 passed, 14 skipped by design, each.

## 2026-12-23 — Step 10, part 2: pickup, opening hours, sold out today, tables and times
- Modules `pickup`, `slots`, `restaurant`, all off by default. `app/Domain/Handover`: `Handover` (delivery, pickup, table), `OpeningHours`,
  `TimeSlots` (locks the time, so its limit holds), `AtTable` (the scanned table, kept in the session for 4 hours). Migrations
  `2027_01_09_000100` (`orders.handover`) and `2027_01_10_000100` (`dining_tables`, `time_slots`, columns on orders and products).
- An order keeps the table's name and the chosen time, so changing or deleting a table or time does not alter it.
- Opening hours stop customers only: staff can always add an order, and a chosen later time is accepted while closed. No hours saved = always open.
- "Sold out today" (`products.sold_out_until`, next 5 am) never changes the stock number. `Product::isSoldOutToday()` is checked in the
  cart, checkout, product feed, agents and lists.
- A table order asks for name and phone like any other, sends no SMS and has no courier. A guest can only choose a table after scanning.
- `PaymentService::recordCash()` and "Take ৳… and hand over" on the order page: the money and the last status in one step.
- Fixed, from part 1: a box ticked while the page was still answering the one before was lost at "Buy now". Livewire had no value to
  compare with, so forms now start with every box unticked (`OrderQuestions::blank()`). The add-ons browser journey found it.
- 1,641 Pest tests pass. Playwright, counter on and off: 46 passed, 13 skipped by design, and the new table and pickup journey failed on
  a message that never showed ("Order handed over."). After the fix the back-office journeys passed (10 of 10, counter on).

## 2026-12-23 — Step 10, part 1: add-ons with a price
- Built on the order questions (step 4b), for every shop, not behind a module switch: they already travel through cart, checkout and
  orders. Migration `2027_01_08_000100_add_prices_to_order_questions`: `prices` (choice => poisha), `max_choices`; new kind `multi`.
- `OrderQuestions::extra()` is the only place that adds add-ons up; `CartService::price()` puts them in the unit price and keeps the
  amount in `CartLine::$extra`. `PricingEngine` leaves it out of combo and quantity offers (it kept one price per product, so two
  pizzas with different toppings would have mixed up). Coupons count the whole amount.
- The saved answer shows what it cost; `value` keeps the choice itself, for "Order again". Editing the text of an answer on an order
  does not change its price: staff change the price in its own box.
- The cost of an add-on is not known, so Profit counts its price as profit.

## 2026-12-23 — Step 8, part 4: warranty and serial numbers (step 8 done)
- Migration `2027_01_07_000100_add_warranty_and_serial_numbers`: `products.warranty_months`, `products.has_serials`,
  `order_items.warranty_months` (copied when sold, so a later change does not alter old sales), table `serial_numbers`.
- `Warranty\Warranty` (length and last day, counted from delivery) and `Warranty\SerialNumbers` (the only writer). One number of a
  product cannot be with two customers; after a cancel, a return or "It came back" it may be sold again.
- Order page card (also for counter sales), Admin → Warranty check, product form, product page, Track order, invoice, gift slip,
  counter receipt. An order cannot be edited to fewer units than it has serial numbers.
- Numbers are written on the order page, also for counter sales; the Counter page does not ask for them. No warranty in CSV import.
- Orders placed before this have no warranty length.
- `hellosquare:prune` now also clears the customer e-mail log after the same number of days as the SMS log.
- Also fixed: a storefront preview closed while still loading could come back for that staff member (`StorefrontPreview`: the late
  request saved the old session). The menu browser test now allows for the counter being switched off by another journey.
- 1,596 Pest tests pass. Playwright: counter on 45 passed, 11 skipped by design; off 44 passed and the menu test failed for
  the reason above. After the fix that test and the back-office journeys passed together (11 of 11).

## 2026-12-23 — Step 8, part 3: gift wrap, message and gift slip
- Migration `2027_01_06_000100_add_gift_to_orders_table`: `orders.is_gift`, `gift_charge` (poisha, part of `total`), `gift_message`.
- `Checkout\GiftWrap` (switch and price: `checkout.gift_wrap`, off; `checkout.gift_price`). `PricingEngine::quote(gift:)` adds
  the price once per order; no coupon or offer touches it. The browser only says yes or no.
- Checkout, staff orders and order editing. An edited order keeps the price the wrapping was sold at.
- Total = subtotal − discount + delivery + gift charge. Shown on the thank-you and tracking pages, e-mails, invoices, stickers, CSV.
  Not part of what returned goods are worth, nor of a product's own profit. EcomDrive gets it as a product line.
- Print → Gift slips (A5, `type=gift`): message and items in the shop's language, never prices, phone or payment.
- `SiteSettings::shopLocale()`: admin pages change `app.locale` for staff, so a mail sent at once could use the wrong language.
- Not built: gift wrap on landing pages and for AI agents.
- 1,586 Pest tests pass. Playwright on fresh demo shops, counter off and on: 44 passed, 10 skipped by design, each. On a busy
  computer two runs failed once each (menu scroll; staff sign-in form arrived empty). Neither came back: the menu test passed
  5 times in a row and 27 sign-in forms all arrived (13 more tries met the sign-in limit). Watch for them.

## 2026-12-23 — Step 8, part 2: order e-mails and "Order again"
- Migration `2027_01_05_000100_create_email_messages_table`: log of automatic customer e-mails. A unique key means none is
  sent twice; the address is kept only as a hash.
- `Messaging\OrderEmails` (events, limits), `Jobs\SendOrderEmail`, `Mail\OrderMail`, `Listeners\QueueOrderEmails`, views
  `emails/order*`. Events: placed, sent, delivered, cancelled, answer to a request (`CustomerRequestAnswered`). Each has a
  switch in Settings → Email (`mail.notify_<event>`), **all off by default**. Sent in the shop's language.
- Addresses typed at checkout are not verified, so the e-mail holds nothing the buyer typed (name, address, answers). At most 3
  "order received" e-mails to one address a day, and `mail.daily_limit` (400) for the shop. No sending while mail only goes
  to the log file: the e-mail holds the private order link.
- The job reads settings again each time (`SettingsRepository::refresh`): a long-running worker keeps old ones in memory.
- `Cart\OrderAgain`: "Order again" on the tracking page and in the account. Today's price and stock; what is gone is named
  in the cart. Earlier answers to product questions are kept, except dates.
- Not built: review request after delivery, own texts for e-mails, SMS for the answer to a request.
- 1,579 Pest tests pass; Playwright 43 passed, 9 skipped by design, with the counter off and on. No real mail server tried.

## 2026-12-23 — Step 8, part 1: cancel, return and exchange requests
- Migration `2027_01_04_000100_create_customer_requests_and_order_returns`: `customer_requests` (+ items) and
  `order_returns` (+ items, units back and how many of them damaged).
- `App\Domain\Returns\CustomerRequests`: on the tracking page a customer cancels at once before the shop confirms, and
  asks after that until the order is sent. Returns and exchanges (up to 3 photos) within the return window. Settings →
  Order management: `orders.customer_cancel` (on), `orders.customer_returns` (off), `orders.return_days` (7).
- `App\Domain\Returns\ReturnedGoods`: staff record what came back, also without a request (partly delivered orders). Good
  units go into stock, damaged ones are a loss. All back = Returned, except after an exchange (the sale stays).
- `Orders\ReturnedUnits`: units that came back earlier are left out when a whole order is returned, cancelled or
  re-opened, so stock and sold units never move twice. This also covers counter returns.
- Profit: partly delivered orders cost only the goods kept once the items are recorded. Dashboard sales go down by the
  money given back.
- Admin: Customer requests (menu, bell), "Requests and returns" on the order page. No new permission: `orders.manage` to
  see, order status to answer, payment gateways to record money given back.
- Not built: SMS or e-mail when the shop answers (the customer reads it on the tracking page); a replacement order is
  made by hand; an order run by EcomDrive must be cancelled there.
- 1,566 Pest tests pass. Playwright on two fresh demo shops (counter off and on): 43 passed, 9 skipped by design, each.
  One full run places the 10 orders an hour the shop allows per connection: new browser journeys should use a staff order.

## 2026-12-23 — Browser tests for the counter, purchases, stock counts and profit
- `tests/Browser/back-office.spec.js`, desktop project only (shared stock, one drawer per cashier, one switch): counter
  sale → receipt → part return → drawer closed; purchase received in two parts; scanned stock count applied; expense
  added and deleted, with Profit following. Checks compare before and after, so it can run twice on the same shop.
- It switches Counter sales on if it is off, and back off at the end.
- Whole suite on two throwaway demo shops (counter off and on), installed Chrome: 41 passed, 7 skipped by design, each.
- No shop code changed, so the Pest suite was not run again.

## 2026-12-23 — Step 7, part 1: expenses and profit
- Migration `2027_01_03_000100_create_expenses_table`; permissions `profit.view` and `expenses.manage`, given to the
  super-admin and admin roles only (managers do not get them by default).
- `App\Domain\Finance\ProfitReport`: an order counts in the month it ended (delivered, partly delivered, returned, or
  cancelled after it was sent). Refunds and counter returns come off the sale. Courier charge = the confirmed payout's,
  else the booking's. Damaged returns, stock count differences and goods written off by hand are "damaged or missing".
- Unknown cost prices and courier charges count as 0 and are reported on the page ("not complete", "at most").
- Decided here: partly delivered orders count with the money received and the cost of all goods, because which items
  came back is not recorded; a counter return changes the month of the sale, not the month of the return.
- Admin: Profit (`/admin/profit`), Expenses (`/admin/expenses`). Tests: `tests/Feature/Finance/ProfitTest.php`.
- RES-005 now uses `fakeServer()`, so it no longer depends on the computer it runs on.

## 2026-12-23 — Step 6, part 2: stock count
- Migration `2027_01_02_000100_create_stock_counts`: `stock_counts` (SC-00001, open → applied / cancelled) and
  `stock_count_items` (counted, expected, cost at that moment, `applied_change`). Permission: `inventory.manage`.
- `Catalog\Services\StockCounting`: start (all, a category with its sub-categories, or an empty sheet to scan into),
  record, scan (+1 per SKU), zeroRest, apply, cancel. Each line keeps the system's stock when it was counted; apply
  moves the stock by the difference (`InventoryService::adjust`, reason "correction"), so sales, returns and purchases
  during the count stay right. Lines not counted are left alone.
- A line whose stock was changed by hand, or by another count, after it was counted (`movement_mark`) is cleared and must
  be counted again; otherwise it would be corrected twice.
- The sheet shows units sold in orders that have not been sent, because their stock is already taken off.
- Tests: `tests/Feature/Catalog/StockCountTest.php`. Tried in Chrome at 1366 and 390 px: 12 fast scans gave 12 units.

## 2026-12-23 — Step 6, part 1: suppliers and purchases
- Migration `2027_01_01_000100_create_purchasing_tables`: `suppliers`, `purchases` (PO-00001, ordered → partly_received →
  received, or closed short / cancelled), `purchase_items` (name, variation and SKU kept), `supplier_payments`; grants
  the new `purchases.manage` (`Permission::ManagePurchases`) to roles with `inventory.manage`.
- `App\Domain\Purchasing\Purchasing`: save (only while nothing came in), receive (units per line, never more than
  still to come; `InventoryService::adjust(..., 'restock', $purchase)` so back-in-stock SMS go out), close, pay.
  Average cost per variation or product: (stock before × cost + units × unit cost) / (stock before + units); stock
  below zero counts as none, an unknown cost takes the new one. Owed = received value − payments.
- Admin: Suppliers (list, add/edit, archive, owed), supplier page (purchases, payments), Purchases (To receive /
  Received / All), form with the product picker (`forPurchase`: drafts too, no component bundles), purchase page with
  Receive goods, Close short / Cancel, Record payment. Menu: Catalog → Purchases.
- Next: step 6 part 2, stock count with a list of differences.

## 2026-12-23 — Counter sales follow-ups
- `DashboardStats`: sales figures (strip, month, series) use `SALE_VALUE` = total − counter returns of the order;
  `rates()` and `parcelMoney()` delivered leave out `source = counter` (they are about parcels).
- `Counter\Drawers`: "Close" on an open drawer for staff who see reports; counted cash and a note are required;
  `closed_by` shows on the drawer report.

## 2026-12-23 — Counter sales, part 4: barcode labels
- `ProductLabelsController` (`/admin/products/labels?ids=&size=&copies[<product>-<variant>]=`, Manage products) and
  `print/product-labels.blade.php`: one label per active variation with the existing `Printing\Code128::svg()`,
  sizes 38×25, 50×30 (one label per page) and A4 3×8. Products without a SKU are listed with a link to give them one.
  "Print barcode labels" in the Products bulk bar. Tests: `tests/Feature/Catalog/ProductLabelsTest.php`.

## 2026-12-23 — Counter sales, part 3: returns at the counter
- Migration `2026_12_31_000300_create_counter_returns`: `counter_returns` (order, drawer, cashier, refund, method,
  amount, reason) and `counter_return_items` (order item, units).
- `App\Domain\Counter\CounterReturns`: part of a sale in several visits; money back = the units' share of what was
  paid (`line_total × units × total / subtotal`), or all that is left when everything comes back; a manual refund on
  the counter payment (`PaymentService::refund(manual: true)`). `StockAllocator::restoreItems` and
  `SalesCounter::removeItems` handle single lines. A sale brought back in full is set to Returned directly (stock and
  sold count were already moved per line; customer counters are adjusted), not through `OrderStatusService`.
- `CashDrawer::totals` subtracts cash given back. Counter page: "Return" dialog.
- Limits: a sale brought back in part still counts at its full total in the dashboard sales figures; returns need the
  cashier's own open drawer and the "Sell at the counter" permission.

## 2026-12-23 — Counter sales, part 2: cash drawer
- Migration `2026_12_31_000200_create_counter_drawers`: `counter_drawers` (one open per cashier through a unique
  `(user_id, is_open)` where closed drawers have `is_open` null) and `orders.counter_drawer_id`.
- `App\Domain\Counter\CashDrawer`: `open`, `totals` (counter payments by method of the drawer's orders), `close`
  (expected = opening cash + cash taken; a difference needs a note; audit-logged). `SellAtCounter` locks the cashier's
  open drawer first and refuses without one.
- Counter page: "Open your cash drawer" card, drawer chip, "Close drawer" dialog with the live difference.
  `Counter\Drawers` list (View reports) and `CounterDrawerReportController` (own drawer, or View reports).
- Not yet: refunds do not come out of the drawer (part 3, returns at the counter, will link them), and a manager cannot
  close a cashier's forgotten drawer for them.

## 2026-12-23 — Counter sales, part 1 (shop plan step 9)
- Module `counter` in `Modules::LIST` with its own default (off); `Modules::on()` reads it. Permission
  `counter.sell` (`P::SellAtCounter`, `module()` = counter): hidden on Roles & permissions while the module is off;
  migration `2026_12_31_000100_counter_sales` gives it to roles that hold `orders.create`.
- `App\Domain\Counter\SellAtCounter`: an order with source `counter`, status Delivered, paid, `delivery_charge` 0,
  one `Payment` (gateway `counter`, purpose `counter_<method>`). Same product lock order as `PlaceOrder`; stock never
  below zero; idempotent by token; offers apply, coupons do not. No phone → `customer_id` null (the migration makes it
  nullable), `shipping_phone`/`shipping_address` ''. `OrderPlaced` is not dispatched.
- `Order::isCounterSale()` stops SMS, Telegram alerts, order sync and ad conversion listeners (also on later status
  changes), `OrderSync::queueOrder`, and `OrderEditor::isEditable`. Orders list: null-safe customer counters, no
  call/WhatsApp buttons without a phone, a "Counter" source chip. Counter refunds are recorded as given by hand.
- Admin: `Counter\Sell` page (reuses `Orders\ProductPicker`; an exact SKU now shows only that row, so a scanner's
  Enter adds the right variation), `CounterReceiptController` (58/80 mm, `?print=1`).
- A map of everything that reads an order's phone, address or customer was made first. Couriers, payment gateways,
  reviews and order tracking still assume a phone; a counter sale reaches none of them.
- Not built yet: cash drawer, returns at the counter, barcode labels. Tests: `tests/Feature/Counter/CounterSalesTest.php`.

## 2026-12-23 — Table specifications replace size charts
- Migration `2026_12_30_000100_table_specifications`: `product_details.standard_table` (json: columns, rows, note) and
  `near_sizes`; `product_detail_values.table_value` (a product's own table). `SizeChartTables::copy()` turns every
  `size_charts` row into a Table specification for the categories that used it, and gives products with their own chart
  a copy. A chart without categories keeps only its size labels as standard, so it never shows on every product.
  `size_charts`, `categories.size_chart_id` and `products.size_chart_id` stay in the database, unused.
- The column is `standard_table`, not `table`: `table` is Eloquent's own property (the model's table name).
- `DetailKind::Table`: no filter, not from a product file. `ProductDetail::cleanTable()` (8 columns, 30 rows, 40
  characters) and `tableFilledIn()`. `Product::specTables()` picks the product's own table, else the standard one.
- Product page: the first filled-in `near_sizes` table is the "Size chart" pop-up; other tables are sections under
  the description. Product form: "Change for this product" / "Use the standard table".
- Removed: Size charts page, menu item, `SizeChart` model, the `size-charts` module (`Modules::LIST` is empty now, so
  Shop setup hides "Parts of your shop"), the chart pickers in Categories and the product form. Shop-type files list
  tables as specifications; clothing has Men’s, Women’s, Children’s and Shoe sizes, food has Nutrition facts.
- Tests: BetterVariationsTest, ShopSetupTest, DemoShopsTest rewritten for tables; 3 new in SpecificationBuilderTest.

## 2026-12-23 — Specifications, second round
- Migration `2026_12_29_000100_better_specifications`: `product_details.multiple` (old lists stay "several"; the admin
  starts new ones at one), `required`, `hint`, `group`; `product_detail_values.date_value`. Columns only, nothing removed.
- `DetailKind::Date` (not a filter). One-answer lists: radio buttons on the product form, the server keeps only the
  first, and switching a list to one answer is refused while a product has several. `Product::detailGroups()` feeds the
  grouped table on the product page; `detailRows()` stays flat for the feed, AI agents and SEO.
- Dialog: three numbered steps, answer types as cards with examples, "Paste a whole list", More options (filter,
  required, staff note, group with suggestions, categories), live preview of the product page row and the filter.
- A "Start from an example" picker was tried and removed at the owner's request.
- Tests: `tests/Feature/Catalog/SpecificationBuilderTest.php`.

## 2026-12-22 — "Product details" renamed to "Specifications"
- The owner found the page confusing next to variations (RAM, age or colour can be variations too). Renamed in the
  admin menu, page, product form, Shop setup and import message; the URL (`/admin/product-details`) and code names stay.
- The page now always shows "What is a specification?" with real examples (Organic, Origin, Fabric, Warranty). The shop's "Product information"
  table is unchanged. Admin, Settings, Access and Catalog tests pass.

## 2026-12-22 — Product import (shop plan, step 5) and browser suite
- Admin → Products → Import: CSV → preview (new, changes, mistakes per row, unused columns) → import in the background.
  `ImportFile` reads, `ImportPlanner` decides (used by both the preview and the import), `ImportRunner` saves each
  product in its own transaction together with the place in the file, so a repeated job never does one twice.
- Matching is by SKU (products and variations). Empty cells change nothing. New variations of an existing product are
  not added by file. The shop's own export can be read back.
- Photos from web addresses: `RemotePhoto` allows public addresses only, pins the checked address, checks every redirect.
- Needs manage + create + edit products; the stock column also needs manage inventory, new categories manage categories.
- Playwright suite run before this step: mobile 17 passed, 3 skipped (desktop only); desktop 20 passed. Three failures on
  the first run were timing in the tests (`sidebar`, `home-builder`), fixed there.
- Tried in a browser with a queue worker: 2,000 products in about 40 seconds.

## 2026-12-22 — Own order labels, cancel reasons, top menu and home sections (step 4b, items 4–7)
- Owner's wishes: no longer or harder setup, and nobody should feel stuck with the examples. The installer is unchanged.
  Settings → Shop setup puts “Make it your own” first; the examples are folded away and say they are only ideas.
- Settings → Order management: order labels and cancel reasons (`OrderWords`). Labels are kept on `orders.labels`, shown
  and filtered in the orders list and in its CSV; they never change status, stock or money. Cancelling from the order page
  asks for an optional reason, saved in the order history. Cancelling from the orders list does not ask.
- Settings → Top menu (`ShopMenu`): automatic (offers + first 12 main categories) until the owner makes their own.
- Settings → Storefront: own text, photo and chosen-product sections (`HomeBlocks`) in the same list and preview.
- Links typed by the owner go through `ShopLink` (shop page or http(s) only).
- Growing shops: a category page, its filter and home rows now include sub-categories at any depth
  (`Category::withSubs`); details copied from an example are only asked in that example's categories.
- Migration `2026_12_27_000100_add_labels_to_orders` (one nullable column). Not run: the Playwright suite.

## 2026-12-22 — Own questions and own words (step 4b, items 1–3)
- Settings → Order questions (`order_questions`, `OrderQuestions`): asked once at checkout or on products (all, or chosen
  categories and products). Short or long text, list, yes/no, date. Checked in `PlaceOrder` for the shop, landing pages,
  staff orders and AI agents; staff may leave required ones empty.
- Answers are copied with the question text onto `orders.answers` / `order_items.answers`, so later changes never touch an
  order. Staff can correct them while the order can be edited. Shown on orders, invoices, stickers and packing lists, and
  sent to Telegram and EcomDrive. Not sent to couriers.
- The same product with another answer is its own cart line. Quick add sends the shopper to the product page when the
  product has questions; bundle and “bought together” buttons refuse a product that must be answered first.
- Settings → Shop words (`ShopWords`): change any shop text, per language. “:count” style parts must stay.
- Not covered: questions on the products inside a bundle product, and answers in incomplete checkouts.
- Migration `2026_12_26_000100_create_order_questions` (new table, columns on orders, order_items, cart_items).

## 2026-12-22 — Shop setup guide, examples and module switches (step 4 of the shop types plan)
- Owner's decision: shops build their own catalogue, so nothing is added automatically and setup asks nothing new.
- Settings → Shop setup: a guide (categories, product details, size charts) and examples for six kinds of shops
  (`database/shop-types`). The owner ticks what to copy; what is already there, matched by name, is never changed.
- Example size charts have no measurements; customers see a chart only after it is filled in.
- Module switches (`ShopTypes/Modules`): off hides the menu item, pages and boxes, and deletes nothing. Only size charts
  use it so far; counter sales and the others join when they are built. Existing shops keep everything on.
- `DEMO_SHOP=food|toys|clothing` chooses the demo shop (demo mode only; food is the default).
- No migration. All 1,336 tests pass (with step 4b). Not run: the Playwright suite.
- Known: `hellosquare:demo-fill` still makes food-style products, whatever the demo shop is.

## 2026-12-22 — Better variations (step 3 of the shop types plan)
- Product form: each variation can have its own photo, cost, weight and low-stock alert (empty = the product's; an alert
  left empty means no separate warning). One photo can be set for all sizes of a colour, also a photo added just now.
- Colour circles on the product page and in the filters: guessed from English and Bangla names (`Catalog/ColourNames`),
  or chosen by the owner. The gallery, cart, checkout, order screens and invoices show the variation's photo.
- Admin → Size charts (permission: categories): picked on a category (sub-categories included) or on one product.
- Admin → Stock history (permission: adjust stock): every change, filtered by product, reason and date. The history of a
  removed variation is now kept, and its left-over stock is written off as “Variation removed”.
- Bundles without their own weight now use the weight of the variation inside.
- One migration: new columns and a table; it also changes the `inventory_movements` link to variations and copies their
  names. 1303 Pest tests pass, PHPStan clean, screens checked in Chromium. Playwright suite not run.

## 2026-12-22 — Courier cash matching (step 2 of the shop types plan)
- Admin → Courier cash (new permission `courier-payouts.manage`, given to Super Admin and Admin): what each courier owes,
  what is late (over 7 days), and the payouts. Setting `couriers.cash_from` leaves out parcels from before a chosen day.
- A payout is typed, pasted from Excel or read from a CSV by the browser, compared with the parcels, then confirmed.
  Only then is the cash recorded, as a `courier` payment on each order. It changes no order status and sends no alerts.
- Unknown parcels and parcels paid before never count. If the totals differ, a note is required. A payout can be undone
  unless money was already refunded. A short payment stays on the list until the rest arrives or staff accept it.
- Fixed: order links on Settings → Courier records gave "not found" (id instead of order number).
- One migration, only adds. 1,000 parcels confirm in 1 s; two overlapping payouts confirmed at the same moment recorded
  each parcel once. 1289 Pest tests pass, PHPStan clean, screens checked in Chromium. Playwright suite not run.

## 2026-12-22 — Product details and filters (step 1 of the shop types plan)
- Admin → Product details (permission: categories): the owner defines details such as Age, Material or RAM (choices,
  number with unit, yes / no, text), per category if wanted. The product form asks only for those of its categories.
- Shown on the product page, in the Markdown page, the product feed (`g:product_detail`) and to AI agents. The feed's
  `g:brand` is now the product's brand, with the shop name only when it has none.
- `Catalog/ProductFilters`, shared by the category, shop and search pages: brand, variation options, details and in
  stock, besides the old filters. Colour + size must match on the same variation. Values not offered are ignored.
- `order_items.cost_price`: what a unit cost when sold (bundles: the sum of their parts). Hidden from output; older
  orders stay empty.
- Food-only hints made neutral. The new starter return policy only applies to new shops.
- One migration, only adds. Measured with 5,000 products: 86–112 ms and 18–21 queries per list page.
- 1265 Pest tests pass, PHPStan clean, phone and desktop pages checked in Chromium. Playwright suite not run.

## 2026-12-22 — Plan for any kind of shop
- `docs/SHOP_TYPES_PLAN.md`: a map of everything a shop does, 12 steps (core first, then modules that can be switched
  on), and what is left out on purpose. No code changed.

## 2026-12-22 — Bugs B1–B11 fixed
- All bugs from the code scan, plus B11 (unanswered refunds counted as sent). List and new behaviour: `docs/KNOWN_ISSUES.md`.
- New: `CouponUsage`, `SalesCounter`, `ParcelWeight`, `PaymentService::settleRefund()` with two buttons on the order page.
- Rules chosen: a cancelled order gives its coupon back; the minimum order amount also applies to landing pages.
- No database change. New tests: `RefundSafetyTest`, `StockOnSaveTest`, `CancelledOrderBooksTest`, and one each in the
  landing, courier and settings tests. Browser tests not run.

## 2026-12-22 — Code scan: gaps for any kind of shop, bugs, security
- `docs/KNOWN_ISSUES.md`, new section "Gaps": what clothing, electronics, restaurant and other shops still miss, and an order to
  build it in.
- `docs/KNOWN_ISSUES.md`: bugs B1–B10 and the security result. B1–B7 were reproduced with a temporary test file, since
  removed. No application code changed.
- Before the scan: 1214 Pest tests pass. `composer audit`: one medium advisory (league/commonmark); `npm audit`: none.

## 2026-12-22 — Docker setup for local development
- `compose.yaml`, `docker/dev/` and a `Makefile` (`make up`): PHP 8.4, MariaDB 11.4, Vite, queue and scheduler.
  Development only; production still installs natively and the release package leaves these files out.

## 2026-12-22 — Production check, second round: parallel orders, limits, permissions sweep, Resource usage
- **Parallel orders.** `PlaceOrder` locks the products first (by id), then the customer, then the coupon, retries up
  to five times and answers "the shop is very busy" if every try lost its turn. Database connections use READ
  COMMITTED (`DB_ISOLATION_LEVEL`), so an order sees what others just saved. Order, stock and payment transactions
  retry too. `Customer::lockByPhone()` keeps one customer per new number. Checked with eight real processes at once:
  last stock, coupon limits, double submit, repeated callbacks, two payments, two staff, refunds, SMS codes.
- **Random walk** (`OrderRandomWalkTest`, ORD-090): random order steps; stock, money and customer counters are
  recalculated after every step. `WALK_SEEDS` and `WALK_STEPS` make it longer.
- **Permissions sweep** (`AdminActionSweepTest`): every admin page for every role, and every action after the
  permissions were taken away. A new action must check a permission or be listed as screen-only.
- **Limits** (`AbuseLimitsTest`): temporary uploads only for signed-in people, webhook size, page calls per visitor,
  SMS code counters in one step, stored gateway notices per payment, unfinished landing videos.
- **Payments that need a review** can be settled on the order page (PAY-078, PAY-079).
- **Resource usage** (`app/Domain/Resources`, permission `system.resources`): `MeasureUsage` adds each request to
  ten-minute rows after the answer was sent; `hellosquare:resource-sample` notes load, memory, disk and queue every
  five minutes. History is kept 35 days. The Admin role of an existing shop does not get the new permission by
  itself: the Super Admin ticks it in Roles & permissions.
- **Bangla**: all shop texts translated; `BanglaTextsTest` fails when one is missing.
- Page times with 340 products and 61,000 orders on a desktop PC: most pages 40 to 170 ms, dashboard about 0.5 s.

## 2026-12-21 — "New landing page" is a page of its own
- Marketing → Landing pages → New landing page opens `/landing-pages/new` (`App\Livewire\Admin\Landing\Create`)
  instead of a popup: 1. page title and the product it sells, 2. choose a design (or copy one of your pages), then
  the builder opens. The chosen product is put on the order form straight away: one line for a simple product, one
  line per size or colour for a product with variations. "Copy a page" opens the same page with that choice made.
- Creating and copying pages moved to `App\Domain\Landing\LandingPages`. Tests: LND-018, LND-019 in
  tests/Feature/Marketing/LandingPagesAdminTest.php.

## 2026-12-21 — Production check, first round: payments, landing order form, staff accounts, courier booking
Baseline before the changes: 1153 Pest tests, Pint and PHPStan all pass.
- **Payments.** A gateway notice that could not be confirmed is checked again when the gateway repeats it. A
  payment the gateway confirms after an early "failed" answer is counted (online gateways, for two days). An
  unreachable SSLCommerz check, or a made-up validation id, no longer closes a payment as failed. Money paid twice,
  or paid for a cancelled / duplicate / fake order, is recorded and shown: "Give back to customer" on the order, a
  "Money to give back" item in the bell, and the orders list `?queue=refund`; a refund clears it
  (`Order::refundDue()`, `scopeOwedRefund`). No new online payment once an order is closed or with the courier
  (`Order::acceptsOnlinePayment()`). Unpaid online orders are cancelled by status and time waited (counted from when
  the order entered "Payment pending"), no longer by the wording of a history note; orders on hold are left alone.
- **Landing order form.** Saving a landing page keeps the rows of products that stay, so shoppers who already have
  the page open can still order. If a chosen product was taken off the page, the form shows the new list and asks
  the shopper to look again. Draft or taken-down products are not offered. The order note box is shown.
- **Staff accounts.** The employee form no longer changes your own e-mail or password (Profile does, with the
  current password). "Forgot password" gives the same answer for known and unknown e-mails and allows five requests
  per ten minutes per connection (`LimitPasswordResetLinks`, `ResetLinkRequested`).
- **Courier booking.** If the courier accepts a parcel and updating the order fails, the parcel record is still
  saved, so it cannot be booked twice.
- Tests: tests/Feature/Payments/PaymentSafetyTest.php, tests/Feature/Marketing/LandingOrderSafetyTest.php, and new
  cases in StaffAccessHardeningTest, StaffAccountRecoveryTest and CourierTest. Test names start with a case ID
  (PAY-, LND-, ADM-, SHIP-).

## 2026-12-20 — Public demo admin is view-only
- On the public demo (`HELLOSQUARE_PUBLIC_DEMO=true`) the whole admin is now view-only (D-063 updated). Every admin
  Livewire action is refused on the server unless it is on the view-only allow-list in
  `PublicDemo::VIEW_ONLY_ACTIONS` (tabs, filters, pages, opening forms, CSV exports, storefront look preview). New
  buttons are refused until added there. Uploads (`_finishUpload`) and admin form posts (print marks, video uploads)
  are refused too; the bell's read markers still work. The shop keeps working for visitors.
- Admin shows a "Demo admin: view only" notice; refused actions show "Sorry, this is the demo admin…". Tests in
  tests/Feature/Security/PublicDemoTest.php.

## 2026-12-16 — Public demo
- `HELLOSQUARE_PUBLIC_DEMO=true` (only with `APP_MODE=demo`): sign-in page shows the admin / admin login with a
  "Fill in" button; the shop shows a demo bar; risky admin actions are refused on the server (D-063,
  `App\Domain\Settings\PublicDemo`, `PublicDemoLock` middleware). The demo seeder adds the `admin` login.
- README: "Live demo" section with shop and admin links. Tests: tests/Feature/Security/PublicDemoTest.php.

## 2026-12-16 — Support HelloSquare link
- Admin menu (bottom, above "View store"): "Support HelloSquare" opens the project's tea support page in a new tab.
  Address from `config('hellosquare.support_url')` / `HELLOSQUARE_SUPPORT_URL`; empty hides it. Test in AdminShellTest.
- README: support badge at the top and a "Support the project" section.

## 2026-12-15 — Public launch
New public repository `e-commerce-kit` started from one clean commit (no earlier history); release v1.1.0 with
the ready-to-run ZIP and checksum, so the one-line installer and in-app updates work. Secret scanning, push
protection and a protected `main` are on. Test and release workflows are now in the repository. `.gitignore` now
covers every `.env.*` (except `.env.example`) and key files. Wording in a few docs tidied before publishing.

## 2026-12-15 — Open-core: licence and add-ons
- Licence: AGPL-3.0-only; NOTICE keeps the "Powered by HelloSquare" credit (section 7(b)); TRADEMARKS.md, CLA.md, contributing terms; licence fields in composer.json and package.json.
- README rewritten: what the free core includes, setup service, Pro add-ons, licence summary.
- Add-on system: an add-on is a folder with `addon.json` and a service provider; hooks for permissions, admin menu items, page slots (`@addons`), landing templates and print designs; `/addon-assets` serves its built files; turn one off with `HELLOSQUARE_ADDONS_DISABLED`. Tests use a sample add-on in tests/Fixtures/addons/hello.
- Moved to Pro add-ons: office phone (calls, settings, order call list), five designed landing templates, 26 print designs. Free core keeps 5 landing templates and 9 print designs. `sip.js` dropped from the core.
- Storefront colours and sizes refreshed; docs reworded.

## 2026-12-15 — Pathao counts when the account gets them
- Owner: some Pathao merchant accounts get the customer's parcel counts, others only a rating; show counts when they
  come, "count not available" when they don't.
- Research: four open-source BD fraud checkers (AbiruzzamanMolla/Fraud-Checker-BD-Courier-Laravel,
  ShahariarAhmad courier-fraud-checker-bd, huzaifaalmesbah bd-courier-customer-delivery-stats, devrkb21/czbd-courier)
  all use POST merchant.pathao.com/api/v1/user/success {phone} and read `data.customer.total_delivery`,
  `data.customer.successful_delivery`, `data.customer_rating`. None handles hidden counts: they turn missing counts
  into 0/0, which looks like "no parcels".
- `PathaoMerchantLogin::parse`: counts are hidden when either number is missing, or both are 0 while
  `show_count` is false or the rating needs past parcels (excellent/good/regular/fraud). Real numbers are shown even
  with `show_count` false. Saves `raw.counts` = shown | hidden.
- Fraud check page says "Count not available" (tooltip explains); order list rows, the ring tooltip and the small
  record card show "Pathao: 9/10 · Good customer" (`CourierSummary` `pathaoCount`); Settings → Courier records
  tells whether the saved Pathao login gets counts.
- Tests: 5 new in `tests/Feature/Fraud/CourierRecordsTest.php`; fraud + orders suites 142 passed.

## 2026-12-15 — Product page design and short links (D-060)
- Owner asked for full freedom on a product's page (pictures, text, HTML, CSS) and a custom URL, without breaking
  the project.
- Migration `2026_12_23_000100`: `products.custom_path`, `products.page_design` (JSON), `product_redirects`, new
  permission `products.design-page` for roles that can edit products.
- `ProductPageDesign` (shape, cleaning, placement, hidden parts, safe mode), `ProductLinks` (short-link checks against
  every route word and public file, old-link memory), `CustomHtmlSanitizer` (wider HTML, embed allow-list).
- Shop: `<x-product-design>` draws the blocks in a declarative shadow root with `contain: layout paint`; product page
  places it by the owner's choice, gives the buy box `id="buy"`, hides parts per product; layout got
  `@stack('page-css')` after the shop's custom CSS; `Route::fallback` serves short links; `/products/<old>` 301s.
- Admin: `Admin\Products\PageDesign` at /admin/products/<slug>/page (blocks, picture upload, CSS, placement, hide);
  product form got the Short link field and a "Design this product's page" button.
- Tests: `tests/Feature/Catalog/ProductPageDesignTest.php` (28). Checked in the browser at phone width.
- Product form (owner): Save as draft / Cancel / Save moved from the bottom bar into a slim sticky head under the
  top bar (one row with title and completion; 57 px on computers, 87 px on phones, Cancel hidden on phones);
  Quick navigation and the preview column stay in place beside the cards (`.sticky-head`, `.sticky-cols`,
  `.sticky-col.at-800/.at-1100` in admin.css, container queries so phones are unaffected; heights from app.js).
- Products list (owner): "Featured" switch next to "Visible", a "Featured n/limit" counter and a Featured tab.
  Featured = first in the home page's "All products" grid, so at most as many as that grid shows
  (`FeaturedProducts::limit()` = HomeLayout count, 20 by default); enforced in the list and the product form. Tests:
  `tests/Feature/Catalog/FeaturedProductsTest.php`.
- Office phone button (owner): drag it anywhere (pointer events, works with a finger); the spot is remembered per
  browser (`hs-phone-pos`) and the panel opens towards the side with room. The whole phone is still switched off in
  Settings → Office phone (PBX); turned off locally at the owner's request.

## 2026-12-14 (late night) — Server-side tracking choice (D-058) and AI agents (D-059)
- Owner asked whether Stape or "free Cloudflare" server-side tracking is needed, and for the shop to be SEO-,
  AI-search- and agent-friendly with agent orders labelled. Researched both on vendor pages (results in
  `docs/research/tracking.md` §8 and D-059).
- Tracking: `ServerMode` (builtin / cloudflare / sgtm / off) chosen in Settings → Tracking; Google scripts load
  from the Cloudflare gateway path or the server container; `Ga4Session` (GS1/GS2 cookie) puts server purchases in
  the visitor's GA4 session with IP, browser and time; `SendTikTokEvent` copies shop events to TikTok;
  `GoogleUserData` gives Google hashed phone/e-mail/name; the browser no longer repeats a GA4 purchase the server
  sends. Built on top of the Meta match-quality work done by another session the same night.
- Agents: `app/Domain/Agents` (`AgentShop`, `AgentDetector`), `routes/agents.php` (`/agent/v1/*`, `/agent/mcp`),
  OpenAPI document, `/llms.txt`, `/products/<slug>.md`, robots.txt AI rules, Product JSON-LD with one Offer per
  option + reviews + breadcrumbs, WebSite search data on the home page, "AI agent" order source badge, three
  switches in Settings → Website & domain. Guide: `docs/guides/AI_AGENTS.md`.
- Installed six audit skills from github.com/AgriciDaniel/claude-seo (seo-agentic, seo-geo, seo-technical,
  seo-schema, seo-ecommerce, seo-audit) into the owner's `~/.claude/skills` after reading them; its installer,
  hooks and Python scripts were not installed.
- Tests: `tests/Feature/Tracking/ServerModeTest.php` (10) and `tests/Feature/Storefront/AgentShopTest.php` (13).
  Tried the agent API and MCP on the local demo shop. Not checked: the new settings cards in a browser at phone
  width; real Meta / TikTok / GA4 / Stape / Cloudflare accounts; a real assistant connecting to `/agent/mcp`.

## 2026-12-14 (late night) — Meta Pixel + Conversions API: highest Event Match Quality
- Source: Meta docs (Conversions API → Customer information parameters, fbp and fbc, Server event, Best practices,
  Parameter Builder), read 2026-12-14.
- `MetaUserData`: Meta normalisation and hashing.
  - Phone as 8801…, email, first and last name. BD name prefixes (Md., Mohammad, Mst., মোঃ…) send both first-name
    options. Bengali stays UTF-8.
  - City: district plus thana. State: division. Country bd always.
  - external_id: customer id plus the browser's own `hs_uid`.
  - IP (IPv6 kept), user agent, fbp, fbc.
- `TrackingCookies` middleware (live, Meta on, consent given, not a bot):
  - sets `_fbc` from `?fbclid` as Meta recommends (`fb.1.{ms}.{fbclid}`, 90 days, click id unchanged);
  - creates `_fbp` when missing and re-sends the pixel's `_fbp` once a session as a server cookie (Safari keeps it
    longer);
  - sets `hs_uid` (`hs_vid` was already taken by the visit counter).
  - fbc without a cookie is built from the remembered click with its first-seen time, no longer the order time.
- `Tracking::remember()`: what a shopper types at checkout or a landing page (incomplete checkout and order) stays in
  their own session, never for staff orders. `Tracking::context()` is shared by checkout and landing orders.
- Server copies: `ServerTracker::mirror()` sends ViewContent, AddToCart, InitiateCheckout, AddPaymentInfo and Search
  to the Conversions API right after the response (`SendMetaEvent`, no queue row), with the pixel's event id.
  - PageView only with the new switch (off by default).
  - Skipped for bots, without consent, in demo mode, and when "Also send shop events from the server" is off.
  - `Tracking::shopEvent()` handles AddToCart (product page, bundles, bought-together, quick add).
- Pixel: `fbq('init', id, …)` gets the hashed details (advanced matching; never the plain phone number). New
  "Contact" event on call, WhatsApp and Messenger taps. Browser events gain content_name and num_items.
- Purchase: event_time = when ordered (max 6 days back), contents with title and delivery_category, content_name,
  customer_segmentation (new or existing customer). Refunds: Meta custom "Refund" event (system_generated) besides
  the GA4 refund.
- Tests: `MetaMatchQualityTest` (7) and the updated refund test. 380/380 across Storefront, Checkout, Marketing,
  Settings, Orders and Tracking on a separate test database (`DB_DATABASE=test_hs_meta`, so other sessions' runs are
  not wiped).

## 2026-12-14 (late night) — Office phone (PBX) calling (D-057)
- Owner: every Call button now asks "Office phone (PBX)" or "My own phone" (small menu next to the button, kept on
  screen, Esc / click outside closes; the PBX choice is greyed out with the reason while the phone is not connected
  or a call is going on). Staff without a line still get the plain phone link.
- Office phone: a browser phone (SIP.js) for any standard WebRTC PBX (Asterisk/FreePBX), with call states and
  missed-call callbacks.
- New `app/Domain/Telephony` (contract, SIP + demo drivers, `CallLog`), tables `phone_extensions` (encrypted SIP
  password) and `phone_calls`, browser phone `resources/js/phone.js` (+ `sip.js` npm package, loaded on demand),
  floating phone widget on every admin page, Calls page (totals, history, recordings, missed → call back), Settings →
  Phone (PBX) (addresses, staff lines, call-record address), office-phone calls on the order page, every Call button
  (orders, customers, call-centre layout) dials through the PBX when the phone is on.
- 3 permissions (`phone.use`, `calls.view-all`, `phone.manage`). Now a Pro add-on (guide in the add-on). 15 Pest tests
  (`tests/Feature/Telephony`). Checked in the browser with the demo phone: outgoing call saved on the order,
  incoming caller screen with orders, Calls page, settings at 1920 and 390 wide.
- Found while testing: the WSS address check had a broken pattern (fixed); the phone button covered Save on
  settings pages (moved up); the settings "Ready" badge now follows what is typed.
- Note for other sessions: tests share the `hellosquare_test` database; running two suites at once wipes each
  other's tables. This session used its own `test_hs_phone` database (`DB_DATABASE=test_hs_phone`).

## 2026-12-14 (night) — No grey sub-line under admin page titles
- Owner: the small grey line under each admin page title is not needed. Removed from all 36 pages (settings, lists,
  forms). Edit pages that showed a name there now put it in the title: "Edit role: Manager", "Edit employee: Rahim",
  "Edit landing page: …". The dashboard keeps its date line on phones (a date, not a description).
- ADMIN-DESIGN-SYSTEM.md page skeleton updated. Admin/Settings/Access/Orders/Updates/Customers tests 341/341.

## 2026-12-14 (night, last) — bKash end to end, no cash on delivery for low delivery success (D-055)
- bKash sandbox tested for real with the PUBLIC sandbox account (`BkashGateway::SANDBOX_TEST_KEYS`, from bKash's own
  samples): v2 grant token, create, execute, query and refund all work. A risky number at checkout paid the ৳70
  advance with test wallet 01929918378 (code 123456, PIN 12121): order HS-U5HER6M8 went Payment pending → Pending,
  trx DLE40QL5QQ saved, then a ৳10 refund came back as DLE60QL5QS. The other public wallet (01770618575) is refused
  by the sandbox today (`status=failure`); the app correctly marked those tries failed and offered a retry.
- Settings → Payments → bKash: **Test connection** (logs in once, token kept so the 2-per-hour limit is safe) and
  **Fill sandbox test keys**; the test wallet is shown while the sandbox URL is used.
- Fraud rules: "No cash on delivery below (%)" + "Below it, the customer pays first" replace the "Coming soon" boxes
  (`fraud.no_cod_below`, `fraud.no_cod_action`; `RiskDecision::strictness()`).
- Checkout / landing order form: early check after the phone number (`GuardsCheckout::previewCod`), COD greyed out
  with the reason, "Pay ৳X with bKash" button, COD refused on submit; landing orders that must be paid go straight
  to the gateway (like the checkout). New Bangla texts in lang/bn.json.
- SSLCommerz (`testbox`/`qwerty`) and aamarPay (`aamarpaytest`) public sandboxes do not answer from this PC or from
  the Jakarta test server (connection times out), so they stay untested.
- Tests: tests/Feature/Fraud/NoCodTest.php (11); AbuseLimitsTest updated for the direct gateway redirect.
- Paid in full online → order Confirmed automatically + Purchase at once (D-056, `PaymentService::applyToOrder`,
  `PurchaseRules`); advance payments still go to Pending. 3 new tests in PaymentTest.

## 2026-12-14 (late night) — Drag-and-drop landing page builder, 5 Bangladeshi-style templates
- **Builder** (Marketing → Landing pages → Edit): three columns. Left: the page's blocks (drag the grip to reorder,
  up/down buttons, show/hide) and an "Add blocks" palette in five groups; drag a block into the list or onto the
  preview, or tap it (adds after the chosen block; phones use tapping). Middle: tabs Block (Content / Design) ·
  Products · Page settings. Right: **live preview** of the real page in an iframe, phone or computer size, showing
  unsaved edits (stored per person in the cache by `LandingDraft`, reloaded when `previewHash` changes); clicking a
  block in the preview opens it. Below 1440px the preview moves under the editor; below 1100px one column plus a
  floating Preview button.
- **New blocks:** offer strip (static or scrolling), before/after photos, customer reviews (approved reviews of the
  page's products + screenshots; never made-up ones), trust badges, call/WhatsApp, space. Photos: grid / carousel /
  full width stacked / one big photo, and the product photos when none are added. Video: YouTube, **Facebook** or an
  **uploaded MP4/WebM** (sent in pieces to `admin/landing-pages/videos`, checked by content, max
  `LANDING_VIDEO_MAX_MB`=50; unfinished pieces removed by `hellosquare:prune`), optional cover and muted autoplay.
  Hero: photo right/left/above/behind/none, alignment, price under the headline, product photo when none is added.
  Benefits: ticks / numbered steps / cards. Products: cards or one per row.
- **Design tab on every block:** background none/soft/brand/dark/colour/gradient (ready gradients)/photo with
  darkening, text colour, spacing, show on phones/computers only (`LandingDesign`, values checked again when shown).
  Page settings: button colour and page background colour.
- **Templates:** Health and herbal, Clothing and fashion, Gadgets and electronics, Organic food, Beauty and skin care,
  plus the four earlier ones (Bangla text, improved) and Blank page. Cards with a colour thumbnail and a **Preview**
  button (template shown with the shop's newest product). Prices, photos and reviews come from the connected product.
- Empty list rows (an unfilled benefit) no longer block saving; `SectionData` cleans every block before saving and
  before the preview. Old pages keep working (design defaults are added on load).
- Tests: `tests/Feature/Marketing/LandingBuilderTest.php` (8). Not yet tried by hand in a browser with drag on a
  touch screen.

## 2026-12-14 (night, later) — Create order: fraud check by the phone, faster product search, staff discounts
- Create order: the "Customer type" box became **Fraud check**, right next to the phone number. A full number
  asks the couriers at once (saved answers reused; same 30-a-minute guard and audit entry as Courier check), and
  the box shows the risk, "Delivered X of Y parcels", fraud reports, this shop's own orders and a "Check now"
  button when nothing came back. The separate Fraud check card is gone. Staff without the courier permission
  still see the plain Customer type.
- Layout (`.oc-form` / `.oc-col`, Create and Edit order): two columns from 1100px; below that one column, so
  Summary is as wide as the other cards on phones.
- Product search is its own component, `Admin\Orders\ProductPicker` (Create + Edit). Typing now runs only the
  search, not the whole order form. It shows each product's or variant's photo, SKU, stock and price, puts names
  starting with the text first, finds variant SKUs, has a spinner, handles Enter/arrow keys (Enter no longer
  submits the order) and has a phone layout. Picks reach the page through the `order-product-picked` event.
- Staff discount: new permission `orders.discount` ("Give a staff discount…"), given by migration
  `2026_12_21_400100` to roles that can create or edit orders. Orders get `staff_discount`, `staff_discount_by`,
  `edited_by` and `edited_at`.
  - `PlaceOrder` adds the staff discount (staff orders only) on top of offers and coupons, never more than what is
    left of the subtotal.
  - `OrderEditor` refuses a discount change from staff without the permission. Anything above the offer or coupon
    part is saved as staff discount, and every real change sets edited_by/edited_at.
  - The orders list shows "Staff discount ৳X · name" and "Edited by name" tags (compact layout: a tag under the
    total). The order page shows a separate Staff discount line.
- Tests: `CreateOrderQuickChecksTest` (8). Orders/Admin/Access/Security/Checkout/Promotions/Fraud/OrderSync:
  500/500.

## 2026-12-14 (night, late) — Add real reviews and questions from Facebook, WhatsApp, phone
- Owner first asked for staff-made fake reviews and questions; declined (misleads shoppers, illegal under the
  Consumer Rights Protection Act 2009, and the kit is shared). Agreed version: staff copy in **real** reviews and
  questions customers gave outside the website, and the shop always says where they came from.
- `FeedbackSource` enum (Facebook, Messenger, WhatsApp, Instagram, Phone call, In person, Other). Migration
  `2026_12_21_300100`: reviews get `source`, `source_link`, `screenshot` {thumb, large}, `avatar_path`, `added_by`;
  product_questions get nullable `customer_id`, `asker_name`, `source`, `added_by`.
- `ReviewService::addFromOutside`: published at once (staff are the moderators), photos (3) + screenshot + profile
  photo re-encoded to WebP, date the customer gave it (never future), "Verified purchase" only when the optional phone
  matches a delivered order with the product; rating cache refreshed; delete removes every file.
  `QuestionService::addFromOutside`: name + where asked + optional answer; no SMS (no account behind it).
- Admin: Reviews **Add review** popup and Questions **Add question** popup (same popup pattern as Offers/Coupons),
  "From Facebook" chip, "Added by …", screenshot and link to the original on the list. Permission checked in every
  action; audit `review.added` / `question.added`.
- Shop: "via Facebook" label (links the original when given), screenshot marked "Original", saved profile photo;
  questions show first name + "via WhatsApp"; home review cards show the label too. Bengali strings added.
- Tests: `tests/Feature/Reviews/OutsideFeedbackTest.php` (6). Reviews + Storefront + Admin + Security + Access:
  396/396 (`php -d memory_limit=1G vendor/bin/pest …`: `PhotoUploadsTest` needs more than PHP's default 128 MB because
  it builds a 5000×5000 test image). PHPStan 0, Pint clean. Not editable after adding yet (delete and add again).

## 2026-12-14 (night, builder) — Storefront builder: drag-and-drop home sections, product page, footer, custom CSS
- Owner: give non-coders as much control over the shop's look as possible (hero lower, categories first, both buy
  buttons, trim the footer…) like a simple drag-and-drop builder, without making the project heavy, and fully tested
  so a small mistake can never take the site down. Research answer: a section builder costs visitors nothing; a
  free-form (Elementor-style) builder would. Decision D-054.
- Home page: `HomeLayout` (8 sections: banner slider, categories, best sellers, shopping assistant, category rows,
  wide banner, all products, reviews). `home.blade.php` is now a loop over `storefront/home/*.blade.php` partials
  (same HTML as before). Order (`storefront.home_order`), headings (`home_titles`), counts (`home_counts`: best
  sellers 2/4/6/8, all products 10/20/30/40) and the existing on/off switches (+ new `home_assistant`,
  `home_wide_banner`). Saved values are cleaned on read; a missing section returns next to its default neighbour;
  a section that throws is logged and left out (thrown in tests). Changed: the wide "Home middle" banner is now its
  own section (default right after the category rows) instead of being slipped in after the 2nd row; only the first
  section's images load eagerly.
- Admin: Settings → Storefront → Homepage sections is a sortable list: drag handle (pointer events, so mouse and touch;
  the page scrolls near the edges; `hsSortable()` in app.js, the server checks every move), ↑ ↓ buttons, switch,
  heading box and count; Reset order; View home page. Applies on Save, like the rest of the page.
- Product page (`ProductPageOptions`): buy buttons both / Buy now only / Add to cart only; WhatsApp and Call order
  buttons, Frequently bought together, Bundle offers, Reviews tab (and the stars link), Questions tab, Related
  products on/off (related products are not even looked up when off; tabs open from a link only if shown).
- Footer & buttons (`ShopLayoutOptions`): full or simple footer (bottom line with copyright, payment marks and the
  HelloSquare credit always stays), each footer column, floating cart and back-to-top on/off. The phone bottom
  menu bar stays (it is the phone's main navigation).
- Custom CSS (`CustomCss`): own card and Save button, needs `settings.manage`, audited, "<" removed (cannot leave its
  `<style>`, also cleaned on output), 20,000 characters, on/off switch, `?safe-mode=1` shows the shop without it.
- Fixed on the way: shop carousel arrows stuck out 6px on phones/tablets (2px on laptops) and made the home page
  scroll sideways; they now sit flush with the edge (`components/carousel.blade.php`).
- Follow-up (owner: no way to see edits before saving): **Preview** button in the save bar opens the real shop in a
  window with Phone / Tablet / Desktop widths, showing this page's unsaved choices (also unsaved custom CSS for staff
  who may edit it). `StorefrontPreview` keeps the draft in the staff member's own session (never the database) and
  `SettingsRepository::get` uses it only for `storefront.*` (+ Facebook/Instagram links), only on shop pages and
  Livewire calls from shop pages, only for staff with `content.manage`, for 60 minutes; a blue "not saved, only you
  see it" bar shows on the shop (with Exit preview outside the window). Closing the window, Save, Discard or
  reopening the page ends it. Same validation as Save. Not previewed: a newly chosen hero picture (until uploaded).
- Tests: `StorefrontPreviewTest` (8: customers and staff without the right never see a draft, expiry, only allowed
  keys, admin pages unaffected, ends on save/close/exit, invalid values refused, CSS only with the settings right);
  browser preview test (frame shows the draft at phone width, a second browser sees the saved shop, close ends it).
- Tests: `HomeBuilderTest` (12), `ProductPageOptionsTest` (4), `ShopLayoutOptionsTest` (4), `CustomCssTest` (5);
  browser `home-builder.spec.js` (real drag at 390 and 1366px, arrows, own Bengali heading, save, shop follows, no
  sideways scroll).

## 2026-12-14 (night, end+) — One order activity log with courier updates; offer buttons lined up
- Owner: the order page Activity shows the newest 10 records on desktop, 7 on tablet, 5 on phone, then "See more".
  Courier updates (webhooks) go into this same log, matched by our order number AND the courier consignment ID.
- `Orders\Show::activity()`: newest first, to-do rows on top, plus every shipment event ("Steadfast: In transit · consignment
  … · sent by Steadfast" / "status check" / "by staff"). Booking events are skipped (shown as "Parcel booked with …"),
  and order status changes the courier caused are not listed twice. The Courier box no longer has its own list.
  Widths in admin.css "Activity log" (≥1100px 10, 700–1099px 7, ≤699px 5); "See more (N in all)" / "See less".
- `CourierWebhookController`: an update is written only when the consignment ID and the order number the courier sends
  back (Steadfast invoice, Pathao/Carrybee merchant_order_id) both match; otherwise it is logged and skipped (the
  30-minute status check still catches the parcel up). Steadfast `tracking_update` messages (where the parcel is) are now
  kept as events without changing the status; `delivery_status` keeps its tracking_message.
- Bundle offers list: Edit and Turn off/on sit in one centred row with icons (were out of line).
- Tests: 3 new in CourierTest. Full suite: 973 pass; the 17 others failed only because another session ran tests on
  the same test database at the same time (table already exists / deadlock); those files pass when run alone.

## 2026-12-14 (night, late) — Offers and coupons forms in a popup; Pages get a full-page editor
- Owner: the "New bundle" / "New coupon" cards beside the lists look odd; open them from a button instead. Pages:
  New page should open its own page (same tab) where the whole page can be edited.
- Offers and Coupons: the list now uses the full width; **New bundle** / **New coupon** (new header button) and
  Edit open the form in a popup (`formOpen`; Esc, ✕ and Cancel close it, saving closes it, a wrong value keeps it
  open with the message). Empty-state text updated.
- Pages: list is a full-width table (title + link, footer column, Live/Draft, updated, Edit / view / delete).
  New `PageEdit` component at `/admin/content/pages/new` and `/admin/content/pages/{id}/edit`: writing area with
  a tall editor on the left, Publish/footer and SEO cards on the right, Save and View at the top, Delete page.
  A new page moves to its own edit address after the first save. Sidebar "Pages" stays highlighted on both.
- Fixed on the way: saving a page with an empty title used to fill the link from the empty title and keep it.
- `.modal-bg` gets `grid-template-columns: minmax(0, 1fr)` so a wide field can never push a popup off screen.
- Tests: popup open/close for offers and coupons; pages list → editor, first save redirect, delete from both,
  Sales gets 403 on the editor.

## 2026-12-14 (night, late) — Carts & wishlists: SMS, call and WhatsApp side by side
- Owner: the Message button on Carts & wishlists should offer SMS, WhatsApp and phone call together.
- Both tabs now show `SMS` (the same server-sent SMS window as before) plus the call and WhatsApp buttons used on
  orders (`x-admin.contact-buttons`), from one partial `customers/partials/reach.blade.php`.
- Call and WhatsApp carry the number in the link, so they show only to staff with "View full customer phone
  numbers"; others still get SMS. Test in `QuestionsCartsWishlistsTest`.

## 2026-12-14 (night, end) — Page buttons on every list, friendly error pages
- Owner: every list (customers, products, carts & wishlists, reviews, questions, landing pages, offers, coupons,
  banners, pages, employees, roles … all of them) must show a set number per page with next-page buttons so no page
  grows huge, and errors must not take the whole site down.
- Checked every list. Already paged: orders, incomplete, products, customers, carts & wishlists, reviews, questions,
  landing pages, offers, coupons, employees, activity log, SMS log, tracking log, courier parcels, shop category/search.
- Newly paged: Banners (12 per tab page; tab counts now from one COUNT query instead of loading every banner),
  Pages (15), Roles & permissions (12), Categories (24 cards, cut from the ordered tree; search/sort go back to page 1),
  customer page order history (10, own `orders` page name; was a hard 50 limit), shop My account orders (10; was 50).
  Customer wishlist and a shopper's own unanswered questions got a safety cap (60 / 20).
- Activity log, employees, landing pages, coupons and offers used Laravel's default page links: now the admin
  `x-admin.list-pager` ("Showing X of Y" + Previous / numbers / Next) like every other list. The pager also handles a
  page past the end ("This page is empty … Go to page N").
- Errors: new `resources/views/errors/` pages (403, 404, 405, 419, 429, 500, 503) in English and Bangla, no database,
  no outside files, no error details (details stay in the log). `artisan down` during in-app updates uses the 503 one.
  Home page sections load through `rescue()`: a failing section is logged and left out, the page still opens.
- Tests: `tests/Feature/Admin/ListPaginationTest.php`, `tests/Feature/Storefront/ErrorPagesTest.php`; 984 Pest tests
  pass (run with `php -d memory_limit=2G vendor/bin/pest`; the parallel runner cannot create its test databases here).

## 2026-12-14 (night, final) — Admin menu keeps its scroll place
- Owner: the left menu is long; after clicking an item lower down, the next page showed the menu from the top again.
  It must stay where it was, on phone, tablet and desktop.
- The sidebar now scrolls on its own (window height, `overflow-y: auto`) instead of with the page (the old
  `--side-top` sticky trick is gone). `hsAdminShell()` saves its scroll in `sessionStorage` (one spot for the
  sidebar/rail, one for the phone/tablet drawer) and restores it after `wire:navigate`, a full reload and when the
  drawer opens; if the current page's item is still out of view it is scrolled into view.
- Follow-up (owner: Settings → Telegram still jumped to the top on desktop): the place was put back while the Settings
  fold was still hidden (menu shorter, browser cut the spot down and saved the cut value). Now: the clicked link's
  height on screen is remembered and put back on the next page (works when a fold opens or closes), restore waits
  until the folds are laid out and does not save meanwhile, the active fold renders open from the server (no
  x-cloak), and the active sub-item wins over its parent for "bring into view".
- Owner asked for a second fold-out group to test drawer-to-drawer moves: `HS_TEST_MENU=true` (config
  `hellosquare.test_menu`) adds a "Test drawer" group (New order, New product, New employee); set only by
  `playwright.config.js` and the local `.env`, never on a real shop. Only limit found: after a fold closes the menu can
  be too short to put the item at exactly the same height; it then sits as close as possible (menu at its end).
- Browser test `tests/Browser/sidebar.spec.js` (390, 820, 1366px; Audit log, Settings → Telegram, reload, Telegram →
  Test drawer → New product, back to Settings → Business; the clicked item must stay at the same screen height): passes. Unrelated failures seen in the same run
  (storefront `/` 6px sideways at 360/768px, order-confirm flow click timeout, mobile Orders filter popup 30px off its
  button) come from other open work, not from the menu.

## 2026-12-14 (night, final) — Open button on every order row; Steadfast searches-left counter
- Owner: opening an order only by clicking its number was awkward. Every order row, in all six layouts (table, compact,
  action rail, call centre, labelled strip, risk edge) and on phones, now ends with an **Open** button
  (`OrderRows::OPEN`, worded even among icon buttons, `.ol-open`). The plain "View order" buttons are folded into it.
  Compact and table action columns widened to fit. Test: every layout, with and without status rights.
- Owner: show how many Steadfast accounts and searches are left on the Fraud check page. A pill next to the title:
  "Steadfast · N accounts · left / total searches left today" (`SteadfastAccount::usageToday()`, from Steadfast's own
  last answers, no call made; an account not used today counts its full daily limit; unknown limits show "+"). Test added.

## 2026-12-14 (night, last) — Fraud check says when a result is from cache
- Owner: the courier check page should say when it shows a saved (cached) result, and offer a fresh check that skips the cache.
- `CourierCheck::summarise()` adds `cache` (how many couriers came from the saved copy, when it was saved, keep days).
  The "Record by courier" header shows a small chip next to **Fresh check**: "From cache" (saved answer; date on hover)
  or "New search" (asked live). Owner asked for just the chip, no long note. Check again renamed Fresh check. Test added.

## 2026-12-14 (night, later) — Incomplete checkouts move into the orders page
- Follow-up (owner): the Incomplete tab now uses the orders table itself (same columns: Order, Customer, Items, Amount,
  Payment, Success · Reports, Status · Action; same phone cards). What a checkout lacks stays blank (order number,
  payment, address, delivery until a district is picked). Rows come from `Admin\Orders\LeadRows` (product photos,
  area, delivery charge, shop history and saved courier record by phone); actions are icon buttons (✓ confirm, SMS,
  no answer, ✕ not interested, undo = bring back). New `leadCheckCourier` (needs checkouts + courier permissions).
- Owner: no separate page or sidebar item for incomplete checkouts; handle them in the order table. Staff call the
  customer, and if they want it, confirm the order; missing details must be filled in to confirm.
- Orders → **Incomplete** tab (count = to follow up) now lists the checkouts right there (`orders/incomplete.blade.php`,
  logic in `Admin\Orders\Index`): customer, products, cart value, where they stopped, last seen, and "Ask for: …"
  (what is missing: name, address, district, products; `CheckoutSession::missing()`).
- Row actions: **Confirm order** (opens the order form filled with what they typed, "Mark as confirmed" ticked; the
  form will not save until name, address, district and products are there; the checkout becomes that order even if
  staff fix the phone number), Call, and ⋯ Send SMS / **No answer** (stays, shows who called and when) /
  **Not interested** (new `declined` status; leaves the list, "Bring back" restores it; an order from that number
  later still closes it). Show filter: To follow up, Not called yet, Called or texted, Became an order, Not
  interested, All; plus Step and the date range. Export moved to the tab (needs Export customers).
- Removed `Admin\Checkouts\Index` and its view and the sidebar item. `/incomplete-checkouts` now redirects to the
  tab; the dashboard alert links there. Every action checks `ManageIncompleteCheckouts` on the server; audit
  entries `checkout.no_answer`, `checkout.declined`, `checkout.reopened`. Prune also removes old declined ones.
- Tests: IncompleteCheckoutsTest rewritten for the tab + 4 new (tab/redirect, follow-up states, confirm with missing
  details, declined then ordered).

## 2026-12-14 (late night) — Printing: 15 invoice and 20 sticker designs, picking list, delivery sheet
- Owner asked for every invoice and sticker design and size from their old order panel, "same layout, our style"
  (no builder). `App\Domain\Printing\PrintDesigns` lists them: Invoice 1–15 (A4, 200 × 148 mm half page,
  200 × 180 mm, A5 landscape, 7.8 × 2.6 in courier label) and 20 stickers (2 × 3 in, 3 × 4 in, 3 × 3 in, 50 × 75,
  70 × 88, 50 × 74, 75 × 100, 45 × 35, 38 × 25 mm, 80 mm POS roll, 2- and 3-inch rolls). Numbers follow the
  common panel numbering so a merchant finds "their" design. Views: `resources/views/print/designs/*`, sharing
  `print/parts/*` (product table, totals, footer + "Powered by HelloSquare" credit on every invoice).
- One print page (`print/document.blade.php`, standalone, no Vite needed) draws each sheet at its real size with an
  `@page` rule per design (label rolls measure their own length). Long orders continue on the next sheet with the
  totals on the last; picking stickers print one row per unit. Stickers are pure black for thermal printers.
- Barcodes: our own Code 128 SVG encoder (`Code128`, set C for even-length digits), checked bar-for-bar against
  JsBarcode. QR (tracking link, no key) via bacon/bacon-qr-code.
- Settings → Printing (ManageSettings): invoice and sticker design with live thumbnails, a different design per
  courier, shipping note (≤ 350), header line, SKU prefix. Audit-logged.
- Orders list: the bulk bar has a Print menu (Invoices, Stickers, Picking list, Delivery sheet). Closing the print
  window marks the orders printed (`orders.printed_at`, `print_count`; new migration) and rows being packed show
  "Printed" / "Not printed". Old `?type=label` links still work (= sticker).
- Checked: all 35 designs rendered and looked at; Pest (new PrintingTest, 13 tests), full suite 967 passed,
  PHPStan 0, Pint, build.
## 2026-12-14 (night) — Orders list: Table layout by default, five more layouts to pick from
- Owner picked option 2 (classic table) from `docs/design/order-table-options.html` as the default, and asked for
  options 10–14 as choices if they are cheap to keep. They are: every layout reads the same row facts from
  `App\Livewire\Admin\Orders\OrderRows` and the same small partials in `resources/views/livewire/admin/orders/row/`
  (source logo, product photo stack, address + area check, trust ring, buttons). A layout file
  (`orders/layouts/{table,compact,rail,call,strip,edge}.blade.php`) only arranges them, so a new fact or button is
  added once. CSS: the `ol-*` block at the end of `resources/css/admin.css` (container queries, so each layout fits
  desktop, tablet and phone).
- Layout menu next to Sort by; the choice is saved per staff member (`users.preferences` JSON, new migration).
  A made-up value falls back to Table.
- New on every row: where the order came from (`OrderSource`: Facebook/Instagram/Google/YouTube/TikTok/WhatsApp
  from the saved utm/click ids, paid vs organic by the same rule as the visitor cards; "Added by <staff>" for admin
  and phone orders), every product photo overlapping with its quantity, the **area check** (`AreaCheck`: the zone
  the order was charged for vs the zone of its thana/district; a mismatch shows "check address"), delivery charge,
  amount to collect, orders vs cancelled + Pathao's view + fraud reports beside the success ring (Steadfast count
  and the Carrybee name are in the ring's tooltip), and a **Hold** button next to Confirm and Cancel on new orders.
- Checked: all 6 layouts × desktop (1136 px list) / tablet (700) / phone (358) with demo orders: nothing spills out.
  Pest (new OrderListLayoutsTest), PHPStan 0 errors, Pint, build.

## 2026-12-14 (evening) — Orders: status tabs reordered, Processing retired, no tab scroll bar
- Order tabs, in the owner's order: All orders, Pending, Incomplete (unfinished checkouts, renamed from
  "Incomplete checkouts" and moved right after Pending), On hold, Confirmed, Ready to ship, Shipped, Delivered,
  Cancelled, Failed delivery, Returned (always last). The extra statuses (Call not received, Payment pending,
  Pre-order, Scheduled, Duplicate, Fraud, Partly delivered, Return on the way) appear beside their group only
  when they have orders.
- Processing is retired: Confirmed goes straight to Ready to ship (row button "Ready to ship" replaces
  "Mark packing"; Ready to ship can step back to Confirmed). The `processing` value stays in the enum so old
  orders and EcomDrive syncs still load; its tab shows only while such orders exist. Shipped orders can now be
  cancelled too (owner's rule). Demo data no longer makes Processing orders.
- Tabs wrap onto a new line instead of scrolling sideways (`.tabs` in admin.css, every admin page).
- Delivery success ring: "100%" now fits inside the circle (smaller size for three digits).
- Design exploration (not built yet): `docs/design/order-table-options.html`, 14 order-list layouts at
  desktop / tablet / phone, light and dark, offline. The owner picks one before the Orders list is rebuilt.

## 2026-12-14 (later) — Dashboard: visitor cards replace the order stage cards
- Owner's call: the Pending / Confirmed / With courier / Delivered / Returned cards repeated Order statistics.
  In their place, six visitor cards for the Period: total visitors, organic, from ads, time spent per visitor,
  clicks per visitor, page views per visitor (6 / 3 / 2 across on desktop / tablet / phone).
- Data: new table `store_visits`, one row per visitor per day (random id in a one-day cookie `hs_vid`; no name,
  phone, IP or device stored; rows deleted after 400 days by hellosquare:prune). Pages and source are counted by
  `CountStoreVisit`; clicks and seconds on screen come from the shop's JavaScript via `navigator.sendBeacon` to
  `POST /visit-beat` (CSRF-exempt: it only adds capped numbers, ≤300 clicks / ≤30 min per report, to the
  sender's own row; throttled; bots skipped). Logic: `App\Domain\Reports\StoreVisits`.
- "From ads" = the visit (that day) arrived with an ad click id (gclid, gbraid, wbraid, msclkid, ttclid, dclid)
  or a paid utm_medium (cpc, paid, paid_social, ads, boosted...). fbclid alone counts as organic, because
  Facebook adds it to posts too: Facebook/Instagram ads need `utm_medium=paid` (or cpc) in the ad's URL
  parameters to be counted as ads.
- Counting starts now: earlier days show 0. Tests: VisitorCardsTest.

## 2026-12-14 — Admin top bar: live order search, Bengali weekday, dashboard greeting only
- Top bar search now shows the 3 newest matching orders while typing (number, its ending, phone or name;
  2+ letters), with "See all N results" when more match. Arrow keys + Enter open a match; Enter alone opens the
  full Orders list as before. Endpoint `admin.orders.search` (ManageOrders, throttled; phones masked without
  ViewCustomerPhone). Matching rule moved to `Order::scopeMatching`, shared with the Orders list; `%`/`_` are
  no longer wildcards.
- Header date reads e.g. "14 Dec 2026 - সোমবার" (PC only, as before).
- Dashboard: the greeting ("Good afternoon, (name)") stays; the line under it is removed (owner's choice).
- Tests: HeaderOrderSearchTest.
- Dropdowns, whole project: every `<select>` (admin + shop, 75 of them) now opens the project's own list instead
  of the browser's (`resources/js/app.js`, styles `.hs-sel-*` in app.css): at least as wide as its box, kept on
  screen (flips above / shifts left on phones), chosen row ticked, keyboard (arrows, Enter, Esc, type-to-jump),
  search box from 10 options (districts, areas). The `<select>` stays and keeps its value, so wire:model,
  x-model, onchange and posts are unchanged; opt out with `data-native`. Admin filter buttons keep
  `x-admin.select-menu` (same look). Browser test: tests/Browser/dropdown.spec.js (phone + desktop).
- Popovers, whole admin: Filter, row "⋯" menus, notifications and account menu are kept on screen by one
  helper in app.js ("Keep every popover on screen", any `.pop` or `[data-fit]`). When one would run off the
  side it lines up with the other edge of its button; inside a table that would cut it off, or near the bottom
  of the window, it floats above the page (opening upwards when there is more room above). Checked with a
  script that opened every dropdown and menu on every admin and shop page at 360, 768 and 1366 px (683
  openings, none off screen or cut off). Long lists that nearly fit below get shorter and scroll instead.
  Browser test: "admin filter and row menus stay on screen".
- Known, not from this change: older browser tests look for Bengali button text the shop no longer shows
  (e.g. "এখনই কিনুন"), and the shop home page is 6px too wide at 360/768px.

## 2026-12-12 (later) — Photo uploads everywhere: fixed, safe, small (D-053)
- Bug: phone photos (3–8 MB) failed on the profile page (2 MB rule there; 6 MB temporary-upload limit; many
  hosts allow 2 MB). Fix: the browser shrinks every photo before upload (≤2560 px, WebP/JPEG, under 1.8 MB).
- One rule set for every upload (`App\Domain\Media\UploadRules`: JPG/PNG/WebP by content, 8 MB, 4000 px,
  count limits); Livewire temporary uploads accept only photos project-wide.
- Every stored photo is re-encoded: staff photo → 256 px WebP (was the raw file), logo → WebP ≤800 px,
  favicon → re-encoded PNG ≤512 px (any photo type accepted). Old files are removed when replaced.
- Profile: Save/Discard moved inside the Details card; signed-in devices show 3 with "Show all".
  Settings save bars stick to the bottom of the screen on long pages (one short row on phones).
- Tests: PhotoUploadsTest; Settings/Catalog reject tests now check refusal at the moment of choosing.

## 2026-12-12 (later) — Account safety for every kind of user (D-052)
- Shoppers: My account → Sign-in & security (name/email, change number with SMS code to the new number and guest
  orders merged in, set/change password with proof, disconnect Google only with another way in, sign out others,
  close account keeping orders). Signed-out browsers drop on their next visit (session fingerprint of the
  sign-in token). Blocked shoppers cannot change number; merges keep blocks.
- Password sign-in by email checks each record that shares an email; checkout never copies an email another
  account signs in with.
- Customer page: Change number (reason, audit), Sign out everywhere, "Signs in with".
- Staff: own password change signs out other devices; email change needs the password; admin-set password and
  email-link reset sign the person out everywhere; Employees → Reset two-step (own password, audit, not for a
  Super Admin by an Admin); forgot page warns when email cannot be sent; `hellosquare:rescue-admin` command.
- Guide: docs/guides/ACCOUNTS_AND_RECOVERY.md. Tests: CustomerAccountSecurityTest (14), StaffAccountRecoveryTest (10).

## 2026-12-12 (later) — Floating-label sign-in boxes (admin and shop)
- Owner asked for Instagram's sign-in boxes: the label sits inside the box and slides up small (brand colour) when
  tapped or filled; × clears a text box; eye shows/hides a password. Both buttons keep the phone keyboard open.
- One component `x-float-field` (kit admin/shop, light + dark); `x-account.field` now uses it. Applied to every
  sign-in screen: admin sign in, forgot/reset/confirm password, recovery code; shop sign in, register, forgot
  password, add mobile number.
- Tests: StaffAuthScreensTest and CustomerSignInTest check the new boxes and the error/old-value wiring.

## 2026-12-12 (later) — Phone keyboard: tapped boxes stay in view
- Sign-in pages (admin and shop) and every other form: on phones a tapped box is brought into clear view above the
  keyboard, like Instagram's sign-in. iPhones no longer zoom in (boxes are 16px on touch screens; desktop keeps 14px).
- Viewport tag `interactive-widget=resizes-content` on all layouts; full-screen heights use `100dvh`.
- Shop bottom bar, floating cart tab, WhatsApp/back-to-top buttons, landing order bar and checkout's floating
  Place-order button hide while typing (`data-kb-hide`).

## 2026-12-12 (later) — Bell read state, sign-out to admin login
- Bell: Mark all as read, ✓ per item, open marks read; red dot only for something new (D-051). Sidebar badges grey
  when read. Instant update without reload (forms still work without JavaScript). Phone: top bar menus full width.
- Sign out from the admin goes to the admin sign-in page.
- Tests: AttentionReadTest (8), StaffAuthScreensTest sign-out; 879 pass.

## 2026-12-12 (later) — Admin rebuilt 1:1 from the design templates
Owner asked for the exact design look (same colours, fonts, sizes). Every admin view was rebuilt from the design's
own HTML templates (markup, kit classes, inline sizes), with real data and actions; working extras that the design
does not draw sit below the design blocks in the same style (owner's choice); lists show 10 per page.
- Admin always uses the design colours (blue #3B59E4, orange #FE974A); the shop colour drives the storefront only.
- Kit CSS reset to the handoff's exact values; Lucide icons from the design; sidebar shows the whole menu.
- Made real for design controls: dashboard weekly/monthly chart, product Category/Sub category selects, bulk
  Confirm on orders, Browse products on create order, Meta server-events switch, "Show the assistant on the shop",
  per-courier on/off (switched-off couriers are not offered for booking), e-mail Reply-to, Updates save.
- Design controls with no backend yet are shown disabled with "Coming soon" (listed in NEXT_STEPS.md).
- Employee form has one Role dropdown like the design: choosing a role replaces the person's roles (warned first).
- 870 Pest tests pass; Pint and PHPStan clean.

## 2026-12-12 — Admin redesign from the owner's design kit (local, branch feature/admin-redesign)
The owner gave a complete admin design (Claude Design export + handoff kit). Every admin screen was rebuilt on it
and the features the design showed but HelloSquare lacked were built for real (D-050).
- **Foundation**: `resources/css/admin.css` (kit tokens, light/dark, responsive shell: rail at tablet, drawer on
  phone), new admin layout + sidebar (groups, badges, collapse), top bar (search, theme, bell, account menu),
  Inter font, `Attention` service (role-filtered counts, cached 30 s), `CsvDownload` (formula-safe CSV, audited),
  five export permissions + migration granting them to roles that manage settings.
- **Dashboard & orders**: period picker, donut, sparklines, sales growth, sources, recent orders, courier /
  payments / inventory cards; orders list with status tabs, date range, sort, risk filter, quick actions, export;
  order page timeline, print label (100×150 mm), invoice with BIN/footer; create order with coupon; trusted
  numbers (table `trusted_phones`) with undo.
- **Catalog**: product list/form redesign, brand, per-product delivery charge (`DeliveryCalculator::chargeFor`
  used by every quote), sold units, categories, reviews and questions screens.
- **Customers**: directory with segments, customer page with activity and staff SMS (`StaffSms`, limited and
  audited), incomplete checkouts with recovery tracking (`recovered_at`), carts & wishlists.
- **Marketing**: landing page templates, landing visit bot filter, per-page "no tracking", bundle offers shown on
  product pages, one-per-customer coupons, banners, pages, announcement bar link/switch.
- **Team**: employees (status, two-step badge, last sign-in), roles with description and permission grid,
  audit log filters + export, profile (photo, language, password, two-step, signed-in devices with sign out),
  required two-step per staff member; staff sign-in screens and setup wizard restyled.
- **Settings & updates**: all 15 settings pages as cards with a save bar and toasts; new: invoice name/BIN/footer,
  search-engine title/description/indexing, shop closed mode (`ShopClosed` middleware), storefront section and card
  options, free delivery over an amount, order note switch, delete delivery area, auto-block repeat returners,
  courier records parcels table + sync, AI tone/instructions/daily limit/WhatsApp handover.
- **Fixes found on the way**: declined tracking consent was dropped on normal checkout, so server Purchase events
  could be sent without consent (now kept, tested); trusted numbers no longer skip the repeat-order limit; Attention
  counts match the pages they link to; courier booking failures show as error toasts.
- Migrations `2026_12_20_000100` … `500100`. Built with parallel helpers, each on its own test database.

## 2026-12-09 — EcomDrive connection (local, branch feature/ecomdrive-connector)
Research first (how EcomDrive works, its External API and webhook guides), then a
connection so a shop can run its orders in EcomDrive and leave again with one button (D-049).
- `app/Domain/OrderSync`: contract + EcomDrive driver + demo driver; `OrderSync` service; jobs that send orders
  (retries with growing gaps; a clear refusal is shown with the reason and a Send again button) and incomplete
  checkouts (sent 5 minutes after the customer stops typing, never after the order); tables `order_syncs` and
  `order_sync_deliveries`.
- Webhook `POST /webhooks/order-sync/ecomdrive`: HMAC-SHA256 over `timestamp.rawBody`, 5-minute window, repeated
  deliveries and older updates (sequence / time) ignored, unknown orders answered OK. Hourly catch-up from
  EcomDrive's change list keeps its place when EcomDrive is down.
- Locks in the domain, not only the screen: `OrderStatusService`, `OrderEditor`, `ShipmentService::book` refuse
  changes to an order EcomDrive runs; payments are still recorded (status left to EcomDrive); order page shows an
  EcomDrive panel (invoice, status there, courier, tracking, cash to collect, errors).
- Purchase trigger forced to "confirmed" while connected. SKUs: made automatically (`SkuGenerator`), backfilled by
  the migration (paged by id), unique across products and variations in the product form.
- Settings → EcomDrive: connect (tested before switching on), webhook address to copy, send open orders when
  joining, pause, disconnect (keys erased, orders unlock). Permission `order-sync.manage`.
- Tests: `tests/Feature/OrderSync` (payload in taka, retries, signatures, replays, ordering, locks, leaving,
  pausing, joining, leads, catch-up, settings page, SKUs); full suite 690 tests pass (run with
  `php -d memory_limit=1G vendor/bin/pest`). Pixel/feed ids ignore automatic SKUs so existing ad catalogues keep
  their ids. Not yet tried against a real EcomDrive account.

## 2026-12-07 — Whole-project security review and fixes (local)
Eight read-only audits (login and roles, admin pages, checkout, payments and webhooks, installer and updater,
XSS and uploads, secrets and outbound calls, package versions against recent advisories), then fixes with tests.
Not found: SQL injection, price or total tampering, payment marked paid without the gateway, secrets in the
repository or its history, shopper-to-admin XSS. Fixed:
- Sign-in: customer password tries are counted per account however the number is typed (8 per 15 minutes) and
  per IP; SMS code tries are counted under a row lock; deactivated staff and demo accounts on a live shop fail
  every permission check and are signed out on Livewire requests too (`User::maySignIn()`); a staff member can
  only manage employees whose permissions they hold themselves.
- Demo mode fails safe: only `APP_MODE=demo` is demo; missing or misspelled means production. Codes are shown
  on screen only in demo mode with the practice SMS sender. `.env.example` ships with `APP_DEBUG=false`.
- Payments: SSLCommerz validation must name our attempt; one refund at a time per payment; only waiting manual
  payments can be rejected by hand; bKash and Pathao tokens are encrypted in the cache.
- Settings: a saved AI key, SMTP password or bKash login never follows a changed address (key removed / bKash
  hosts only); logo path locked; Business saves only its own fields; product form needs "Adjust stock" to
  change stock; order edit/create and the audit log hide full phone numbers without the phone permission.
- Storefront: order limits per IP (10/hour, 40/day) and per phone (5/day), order SMS caps (3 "order received"
  per phone per day, `sms.daily_limit` 2000), back-in-stock sign-up caps and alerts only on real restocks,
  pre-order carts cannot oversell normal products, unpaid pre-orders auto-cancel, landing orders respect
  "cash on delivery off", applied coupon code locked.
- Links: sitemap, product feed and the staff password-reset email use the saved shop address, not the request's
  Host name (`CanonicalUrl`). HSTS on HTTPS. CMS page placeholders are cleaned after filling in. Telegram bot
  token never reaches logs or the screen. Livewire temporary uploads go to the private disk (`config/livewire.php`).
- Setup and updates: database name/user/port strictly checked (a crafted name could point the shop at another
  server) and re-checked on Install; public update status shows fixed words only; update file lists with unsafe
  paths are refused; `public/storage/` protected.
- Server scripts: the root helper no longer writes or chowns inside the web user's folder (was a www-data → root
  path); root-owned backup script copy; no PHP under `/storage/`; automatic security updates
  (unattended-upgrades, incl. sury on Debian 12); PHP hardening lines; `npm ci --ignore-scripts`.
  Shell changes are syntax-checked only, not yet run on a server.
- Packages: Livewire 4.4.11 (security release), Laravel 13.45.0, Guzzle 8.6.4, Carbon 3.15.2, passkey libraries
  (feature off), commonmark, intervention/image, Anthropic SDK. `composer audit` and `npm audit`: 0 advisories.
- Test fixtures held a real address, phone numbers and one courier fraud report: replaced with made-up values.
- 644 Pest tests pass, PHPStan clean. Playwright not run this session.
  The full suite needs `php -d memory_limit=1G vendor/pestphp/pest/bin/pest` (128 MB runs out in the demo seeder).

## 2026-12-06 — Courier booking: Steadfast, Pathao, Carrybee; send from orders (local)
- Owner pasted the official API guides of Steadfast, Pathao and Carrybee.
- Steadfast (`SteadfastCourier`): guide limits, 11-digit phone, plain 403/422/429/5xx messages, failures inside a
  200, "retry is safe" (Steadfast refuses a duplicate invoice). Steadfast answers 401 both for wrong keys and for a
  parcel of another account, and locks an account for an hour after 10 refusals in 5 minutes: we pause our own
  calls for 15 minutes after 4. Owner's main-account keys saved in local settings only; ping + balance work.
- Pathao (`PathaoCourier`): login without a store ID (`hasLogin()`), `stores()`, refresh-token renewal, one
  re-login on 401, field errors. Pathao sandbox host timed out from this PC; tested with fakes.
- Carrybee (`CarrybeeCourier`): new driver from the v2 guide (three headers, grams, taka, cancel, webhook secret in
  `X-CB-Webhook-Integration-Header`, echoed with 202). `ShipmentStatus` maps "warehouse" to in transit.
- Settings → Couriers: Carrybee section, sandbox switches, pickup store list after Test connection.
- Order page: courier was hidden until "Confirmed" (owner: "order pages do not show any courier send option").
  Now a courier picker with logos and "Confirm & send"; orders list: "Send to <courier>" per confirmed row.
- Earlier the same day (commit cad26a0 and after): shadcn-style admin look, dashboard bar chart and To do links,
  Fraud check paste & search (`Phone::extractAll`), courier logos, report table, shake/vibrate alarm.

## 2026-12-06 — Courier records: real-login fixes, RedX and Paperfly removed (local)
- "Steadfast is not reachable" was local PHP with no certificate list (cURL error 60). Fixed php.ini locally;
  `ProviderUnavailable::unreachable()` now says so in plain words (and "did not answer in time" for timeouts).
- RedX answered one placeholder record for every phone (HTTP 400): removed with Paperfly (D-047). Only Steadfast,
  Pathao and Carrybee remain. Pathao gives a rating only when it hides counts.
- Courier check shows the customer's name from Carrybee. Orders list: new "Success rate" column (ring, Carrybee
  name, Pathao rating, Steadfast received/total, report count) from SAVED courier answers only
  (`CourierSummary`, no courier call), for staff with the courier-check permission. Phones: one card per order.
- Orders list and cards: product photos with ×quantity, delivery charge, address, and call / WhatsApp buttons
  (only for staff who may see phone numbers); order page: WhatsApp next to Call.
- Order page: edit in place (no separate page). "Edit order" / "Edit products" / "Edit" open the same
  OrderEditor form inside the page (`Edit` component with `inline`); save shows "Order saved.". A closed order says
  why it cannot be edited.
- Courier check page made short: no intro/"saved for 10 days" text, one-line verdict (name · number · advice),
  compact counts, short courier reasons ("Daily limit used up. Back tomorrow.", "Counts hidden", "5m ago").
  "Could not check right now" only when no courier answered at all.
- Orders list redesigned (larger readable type, admin neutral look): table from 1280px (Order · Customer · Products
  with names and quantities · Success rate · Amount · Status), cards below it (two across on tablets) with big
  call/WhatsApp buttons, product lines and the courier record in a soft band.
- Orders list "Check record" checks the couriers on the same page (`Index::checkCourier`); the ring appears in place.
- Checkout and landing-page order form: the phone is sent the moment it is a full valid number (no need to leave
  the box), so the incomplete checkout is saved at once; name, address and area then keep it up to date.

## 2026-12-06 — New admin look (Seller Central style) and dashboard (local)
- Owner compared 10 reference looks (.impeccable/mocks/admin-looks/) and picked the Amazon Seller Central style.
  Admin header: navy bar with shop name, search (dropdown: Orders / Fraud check), account; slate menu bar with
  grouped dropdowns; ☰ drawer on phones. Barlow font dropped; Arial-style system face.
- Dashboard (`App\Domain\Reports\DashboardStats`): Actions (to confirm, on hold, to book, failed, risky,
  incomplete checkouts, carts, reviews, questions) filter the "Manage orders" table, ranked by how long each order
  waited against its stage's limit (risky ×3). Sales summary with 14-day bars, order flow vs the same hour
  yesterday, courier success (30 days), payments (COD with couriers etc.), inventory. Today / 7 / 30 days.
  Sales staff see no money; moderators see only their queues; phones masked without the phone permission.
- Uses the new order statuses (pending/no answer to confirm; payment pending, pre-order, on hold, scheduled on
  hold; returning counts as a return; duplicate/fraud not counted as sales).
- Store visitors counted once a day per browser (`daily_visits`, `CountStoreVisit` middleware; skips admin, bots,
  Livewire requests).
- "Fraud check" (courier check page) is a main menu item again and a header search choice.
- Tests: 7 dashboard tests; admin + fraud + access suites 82/82 (run on DB `hellosquare_e2e` because another
  session used `hellosquare_test` at the same time). PHPStan clean on changed code.

## 2026-12-06 — Order statuses for BD shops, order editing, sign-in reviews, profile pictures (local)
- 18 order statuses in workflow order (D-048): Pending, Payment pending, Pre-order, Call not received, On hold,
  Scheduled (follow-up date), Confirmed, Processing, Ready to ship, Shipped, Failed delivery, Delivered, Partly
  delivered, Return on the way, Returned, Cancelled, Duplicate, Fraud / fake. "Incomplete" on the orders page links
  to incomplete checkouts (they are not orders). Scheduled orders come back to Pending on their date
  (`hellosquare:due-follow-ups`, every 5 min). Returned asks "good, back in stock" or "damaged" (logged as a loss in
  stock history, stock not added). Courier "returned" now = "Return on the way". Staff can correct any status.
  Waiting-for-payment orders start as Payment pending (old ones moved by the migration).
- Edit order (new permission "Edit orders", given to roles that create orders): products, quantities, customer,
  address, delivery charge, discount, until the parcel goes to the courier. Old items keep their price; totals and
  stock worked out on the server; history + audit log.
- Reviews: only signed-in shoppers (like questions); phone comes from the account.
- Profile pictures on the account page (256 px WebP), shown next to reviews.
- Order, payment, courier, fraud, tracking, messaging, checkout, storefront, review and admin suites pass; PHPStan
  clean on changed code. Another session's dashboard work (DashboardStats) was updated for the new statuses there.

## 2026-12-06 — Checkout for every screen size, live search, WhatsApp message, long sign-ins (deployed)
- Checkout tuned for phone / tablet / computer sizes: phones get a floating "Place order" button, a centred
  "login or register" box, smaller boxes, District + Thana side by side, and no footer or side cart; tablet and up
  keep the footer, the one-row login box and the button at the end. A failed "Place order" scrolls to the first
  field to fix.
- Live search: matching products drop down under the search box while typing (`/search/suggest`).
- Product "Order On WhatsApp" message lists shop, product, price, SKU and link.
- Shoppers stay signed in: always remembered for 400 days (the browser maximum), renewed daily while they visit
  (KeepCustomerSignedIn middleware). Staff sign-ins unchanged.
- Previous local work (questions, carts/wishlists, pre-orders, Steadfast accounts) deployed with this.
- 417 Pest tests pass, PHPStan clean.

## 2026-12-06 — Product questions, carts & wishlists in admin, back-in-stock SMS, pre-orders
- Product page "Questions" tab: signed-in shoppers ask; staff answer/edit/hide/delete in Admin → Product
  questions (new permission, given to roles that manage reviews); first answer texts the shopper; "My questions"
  in the account; sign-in returns to the product (same-site paths only).
- Admin → Carts & wishlists (and the customer page): carts and wishlists of signed-in shoppers; the wishlist is
  saved on the server for signed-in shoppers and merged across devices.
- Out of stock: "Tell me when it is back" → one SMS when stock is added.
- Pre-order: product setting off / coming soon (waitlist) / pre-order with 50% or 100% advance; same choice on
  landing pages. Advance worked out on the server, order held until paid; stock may go below zero (owed units).
  New editable SMS texts: back in stock, pre-order open, question answered (D-047).
- 412 Pest tests pass, PHPStan clean.

## 2026-12-06 — Steadfast accounts + 10-day courier records
- Steadfast accounts: the Steadfast app login can search `packzy.com/api/post/fraud/search`.
  Live investigation: one call returns delivery ratio, fraud reports with notes, and the account's daily limit
  (14/day per account, shared with the website; official API 10/day).
- Settings → Courier records → "Steadfast accounts": owner adds several email+password accounts (encrypted,
  checked by signing in). When one account's checks are used up it rests until midnight (Dhaka) and the next
  answers; then the official API, if on. Each account shows "X of 14 checks left today".
- Courier check page: fraud report notes and dates, "Be careful" when a number was reported, Steadfast checks
  left today, "saved answer from …".
- Courier answers kept 10 days (shown from the database every time), then deleted by hellosquare:prune.
- Removed HelloSquare's own 300-a-day courier-check limit (saved answers already keep checks low; the
  couriers' limits are the only ones). Shops on the old 7-day setting move to 10 days (migration).
  Courier check page: one 30-a-minute guard per staff member; the 10-an-hour "Check again now" limit is gone.
- Settings → Courier records simplified: one "Add a courier account" form with a courier dropdown (Steadfast,
  Pathao, RedX, Paperfly, Carrybee), a Steadfast note (about 14 searches a day per account, add more accounts
  for more), one "Your courier accounts" list (Test / Pause / Remove), and a folded "More settings".
  Accounts are saved only after a successful sign-in.
- Steadfast: each answer's own limit is read (e.g. 10/10, 15/15); a used-up account is skipped for 24 hours
  and the next account answers. The note no longer names a number.
- Courier check: old error cleared on a new check; "Could not check right now" when no courier answers.
- 398 Pest tests pass, PHPStan clean. Live: sign-in and the limit-reached path work with a real account.

## 2026-12-06 — 1–2 step installs: VPS one command + shared hosting web setup (local only)
- VPS: `curl … get.sh | sudo bash` downloads the checked release ZIP and installs with no questions; the shop
  opens on a free `IP.sslip.io` address with HTTPS. Admin → Settings → Website → "Connect your own domain" asks a
  small root helper (cron, root-owned config) to add the domain and certificate (a6371f9). Not yet tried on a
  real server.
- Shared hosting (cPanel): upload the release ZIP, open the site. The first visit writes a starter `.env`
  (`bootstrap/first-run.php`); every page then opens `/setup`: hosting check → database → shop & owner → done
  (admin address + the one cron line). The first browser owns the setup; others need the setup key from
  `storage/app/setup-key.txt`. Root `.htaccess` hides private files when everything sits in `public_html`.
  The cron line also runs queued jobs (`QUEUE_VIA_CRON`); photos go to `public/storage` where folder links
  are blocked (`PUBLIC_STORAGE_IN_PUBLIC`). Guide: docs/guides/SHARED_HOSTING.md.
- Installer run for real against a fresh database (tables, 64 districts, pages, Super Admin; safe to repeat).
  388 Pest tests pass, PHPStan clean. Not yet tried on a real cPanel host.

## 2026-12-06 — Courier check, courier records, SMS code limits (local only)
- Customers → Courier check: search any mobile number; plain verdict (Good / Be careful / High risk / No record),
  per-courier received vs refused, the shop's own history, "Check again now". New permission
  `customers.courier-check` (given to roles that manage customers).
- Settings → Courier records: Steadfast official API plus optional Pathao/RedX/Paperfly/Carrybee via the shop's
  own merchant login (D-045), with "Test sign-in", daily limit and cache. Pathao's "fraud customer" rating counts
  in the risk score even when counts are hidden.
- SMS code limits (Settings → Customer sign-in): per number per day (5), per connection per hour (10), shop
  sign-in codes per day (200), all codes per day (500); risky checkouts fall back to a confirmation call.
- Admin menu keeps its scroll position between pages.
- 369 Pest tests pass. Merged to main, pushed and deployed to the test VPS (backup 2026-12-06_0521).
  Merchant-login couriers not yet tried with real accounts.

## 2026-12-06 — Customer sign-in choices (local only)
- Simple sign-in page (`/account`): SMS code or password tabs, "Continue with Google", create account
  (`/account/register`, number confirmed by SMS code) and "Forgot password?" (`/account/forgot-password`).
- Admin → Settings → Customer sign-in: owner switches each way on/off; Google keys stored encrypted, with
  plain step-by-step help and the exact callback address. Guide: docs/guides/CUSTOMER_SIGN_IN.md.
- Shoppers now use a real `customer` auth guard (remember-me, logout regenerates the session) instead of a
  phone number in the session. Google users without a number add it once; it is merged with earlier orders.
- Also: product YouTube video, mobile menu and mobile search, even related-product cards.
- 356 Pest tests pass. Not deployed (owner: update the VPS later).

## 2026-12-06 — Self-serve settings, in-app updates, Telegram alerts; deployed
- Admin panel: shop address (domain) with reachability check, admin address, language, SMTP email.
- In-app updates from GitHub release ZIPs (VERSION 1.1.0): backup, verified download, rollback, "Safe auto"
  for patch releases. Copies installed with git keep using `scripts/deploy.sh`.
- Telegram group alerts (new order, payment, cancellation, return) — Settings → Telegram alerts.
- SMS: Bulk SMS BD stated as the only built-in provider (not sponsored; the one we tested), full guide in
  docs/guides/SMS.md, all error codes, OTP in the provider's required format.
- `feature/storefront-redesign` merged to `main` and deployed to the Alibaba test server. Fixed there:
  storage folders created by the scheduler (www-data) were not writable by the app user (ACL in install/deploy).
- 329 Pest tests pass.

## 2026-12-06 — Storefront redesign, part 3
- Phone header, product page, home page and product cards fine-tuned
  (owner's Chrome, phone 360 px and desktop 1905 px) and matched; product buttons in two equal columns.
- English storefront by default (`APP_LOCALE=en`), two-column mobile footer, pinned category bar on scroll.
- "Frequently bought together" on the product page: the shop picks up to 3 products per product (product form);
  otherwise products really ordered together at least twice; otherwise hidden. No AI/ML: hand-picked pairs work
  best for small shops. Server re-checks the offered list and prices when adding to the cart.
- "Pay With" footer row: owner ticks which methods to show (Settings → Payments; default follows the methods
  switched on), with each brand's logo (sources in public/images/payments/README.md) and Bangla QR.
- 294 Pest tests pass. Still local only on `feature/storefront-redesign`.

## 2026-12-02 — Storefront redesign, part 2
- Product page, cart drawer (+ WhatsApp order of the whole cart), checkout, category page with filters,
  customer sign in (mobile + SMS code) with My orders, browser-side wishlist, header icons with labels.
- Category illustrations drawn for HelloSquare; Pickles/Snacks/Organic demo categories (CC0 photos).
- Fixes: product "remove from cart" column name, mobile drawer under the bottom bar, category bar overflow,
  cart drawer queries on every page (now loads on open), /shop sideways scroll at 360 px.
- 284 Pest + 24 Playwright tests pass. Work is on `feature/storefront-redesign`, local only.

## 2026-12-01 — Storefront redesign (owner request)
- Rebuilt the storefront in the layout Bangladeshi shoppers know (D-044), with HelloSquare's own text and CC0 photos.
- One-click Add To Cart / Buy now (`/cart/quick-add`), Offer Zone, sub-category dropdowns, mobile bottom bar with search and menu.
- Fixed two real bugs found on the way: JSON-LD `@context` compiled as a Blade directive; Alpine missing on pages without Livewire components.
- `hellosquare:demo-fill` for load-test data; demo catalogue grown to 29 products / 11 categories.

## 2026-12-01 — Real-server verification (Alibaba Cloud)
- Owner opened an Alibaba Cloud Simple Application Server (Jakarta, Debian 12, 1 GB). SSH access added via the console's Command Assistant (key-based, no password shared); a read-only GitHub deploy key gives the server access to the private repo.
- Ran `scripts/install.sh` for real with a free `sslip.io` test address and a Let's Encrypt certificate. Found and fixed: (1) the random DB password (`tr | head`) aborted under `pipefail`; (2) a restrictive umask made apt keyrings unreadable → `umask 022` + `chmod 644`; (3) `deploy.sh` could not pull a private repo as the app user → installer copies the deploy key for that user.
- Added `HELLOSQUARE_ADMIN_PASSWORD` for unattended installs (+2 tests).
- Result: 23/23 health checks, HTTPS, re-running the installer is safe, `deploy.sh` updates successfully; load test recorded in PERFORMANCE.md.
- New beginner/video guide: `docs/guides/ALIBABA_CLOUD.md`.

## 2026-12-06 — Phase 9: SMS notifications
- SmsTemplates + SendOrderSms job + QueueOrderSms listener; admin SMS page.
- Fixed: OTP codes were stored in plaintext in sms_messages — now masked (logBody).

## 2026-12-06 — Phase 8: payments
- Implemented docs/research/payments.md §5.4 algorithm in PaymentService; gateways bKash / SSLCommerz / aamarPay / Manual / Mock.
- Removed the v1.2 `mode` field from bKash create (not in v2 docs).
- Livewire gotcha: `key` is reserved on <livewire:...> tags → payment page uses `secret`.

## 2026-12-05 — Phase 7: couriers
- CourierProvider contract; Steadfast, Pathao, Mock drivers; Carrybee stub (no official docs).
- ShipmentService (one active parcel per order, row lock), idempotent events, courier → order status path.
- Webhooks: secret URL token + courier check (Steadfast bearer); /webhooks outside web middleware.
- Removed unverified courier tracking-page URLs rather than guessing them.

## 2026-12-04 — Phase 6: fraud detection
- RiskEngine + CourierHistoryService (Steadfast official score API, cached, quota pause) + MockCourierHistory for demo.
- OTP (hashed, 5 min, 5 attempts, rate-limited) via new SmsService (Bulk SMS BD / demo log driver, dedupe keys).
- Checkout & landing forms ask for OTP when needed; held orders for confirmation/manual review.
- Found during E2E: per-IP limits would hurt customers behind carrier NAT → relaxed (D-029).

## 2026-12-02 — Phase 5: landing pages, offers, coupons
- PricingEngine (offers → coupon → delivery) used everywhere; coupon row locked at order time.
- Landing builder generated from SectionTypes registry; image fields restricted to processed `landing/*.webp` paths; rich text sanitised.
- Public /landing/{slug} with one-step order form; drafts previewable only by staff with permission.
- Demo Bangla landing page, combo + tier offers, WELCOME50 coupon.

## 2026-12-02 — Session 1 (cont.): Phases 3 and 4
**Done**
- Phase 3: catalog (simple/variable/bundle), inventory ledger, WebP pipeline, admin product/category/stock screens, Bangla storefront, FULLTEXT search, demo catalog with generated images.
- Phase 4: BD locations + delivery zones, cart (cookie), idempotent PlaceOrder with row-locked stock, order status machine with stock restore, incomplete checkouts, admin orders/customers/phone orders/invoices, delivery settings, demo orders.
- Playwright E2E (mobile + desktop) for the full COD journey.
- Bugs found and fixed while testing: price inputs with commas/Bangla digits rejected; invoice page crashed (Laravel 13 base controller has no authorize()); Eloquent collections refused from cache (D-021); two "Mirpur" thanas (Dhaka vs Kushtia) — lookups must be scoped to district; call-customer link leaked phone to staff without phone permission.

**Pending**
- CI workflow push still needs the `workflow` token scope.

## 2026-12-11 — Phase 14: Installation, deployment, release v1.0.0
**Done**
- `scripts/install.sh`: Debian 12/13 checks, PHP 8.4 / Node / Composer (installer checksum verified), swap, MariaDB tuned by RAM with a generated password, `.env` for production, permissions (code owned by the app user, web server writes only storage), app build, `hellosquare:install` (now also seeds starter pages), PHP-FPM pool + OPcache, Nginx (Let's Encrypt or Cloudflare origin certificate), queue worker, scheduler, nightly backup, firewall, doctor. Re-runnable.
- `scripts/deploy.sh` (backup → maintenance → ff-only pull → build → migrate → caches → reload → up, always brings the shop back), `scripts/backup.sh` (dump without exposing the password, uploads, .env, checksums, 14-day rotation).
- All shell scripts pass `bash -n` and ShellCheck 0.11 (info level).
- Guides: INSTALLATION, CONFIGURATION, INTEGRATIONS, CLOUDFLARE, DEPLOYMENT, BACKUP, TROUBLESHOOTING; README rewritten; docs index.

**Not verified**
- The scripts have not been run on a real Debian server (no VPS access from the development machine).

## 2026-12-10 — Phase 13: Security hardening, performance, full testing
**Done**
- Owner request: audited for hard-coded business data. No keys/pixels were built in; demo phone, address, tagline and home texts moved from `config/hellosquare.php` to the demo seeder; tracking + AI added to `.env` overrides and `.env.example`; `ORDER_NUMBER_PREFIX` env. Guard test `OwnerConfigurationTest`.
- Security: `composer audit` and `npm audit` clean; CSP structural rules (D-041); SECURITY_CHECKLIST rows for phases 7–12 updated; `SecurityHardeningTest`.
- Performance: `hellosquare:benchmark`; home page 36 → 18 queries (card relations loaded once for all rows); `PageBudgetTest`; `docs/PERFORMANCE.md` with a 1 GB memory plan; `scripts/loadtest.sh`.
- Playwright: staff confirm an order in the admin; no sideways scrolling at 360, 768 and 1920 px (22 browser tests).
- Bug found by benchmarking: an array-callable eager-load constraint returned 500 on the home page; fixed and covered by `PageBudgetTest`.

**Not done**
- Load test on a real 1 GB VPS (needs a server; owner action).

## 2026-12-09 — Phase 12: AI product recommendations (optional)
**Done**
- `RelatedProducts` (co-purchases from the last 180 days, then same-category best sellers; ids cached 6 h) now powers "You may also like".
- `LlmProvider` contract with `AnthropicProvider` (official `anthropic-ai/sdk` 1.15, structured JSON-schema output, low effort, refusal/timeout handling), `OpenAiCompatibleProvider` and demo-only `MockProvider`; `ProviderManager`; `ShoppingAssistant` with retrieval, validation, caching, monthly cap and fallback.
- Storefront "Ask us" widget (home page, hidden when off), Admin → Settings → AI assistant with test button and monthly usage.
- 9 new Pest tests, including the Claude request shape through a stubbed SDK transport (no network), invented-id filtering, refusal fallback, monthly cap, rate limits, encrypted key.

**Not verified**
- No live Claude or OpenAI-compatible call was made (no owner key). Run "Try it" in the admin after adding a key.

## 2026-12-08 — Phase 11: Reviews, CMS, SEO, order tracking
**Done**
- Reviews domain (`ReviewService`, guarded `Review` model, cached `rating_avg`/`review_count` on products), storefront review component with photo upload (re-encoded WebP), admin moderation with settings, demo reviews flagged `is_demo`.
- Content domain: `Page` (sanitised HTML, `{shop_name}`/`{phone}`/`{email}`/`{address}` tokens filled in escaped at render), `Banner` (date window, WebP sizes, safe links only); `ContentSeeder` with 8 original Bangla/English starter pages, run on every install without overwriting edits.
- Admin: Reviews, Banners, Pages, Settings → Storefront (announcement, hero texts/picture, WhatsApp button, tracking OTP switch).
- SEO: robots.txt route (static file removed), sitemap.xml, product feed with variant links (`?variant=` now preselects the variant), `aggregateRating` in production only.
- Order tracking page (`/track-order`) with rate limits, optional OTP, secret link from the thank-you page; SMS `{track_url}` now points to it.
- 24 new Pest tests (XSS in reviews/pages/shop name, permissions, IDOR/rate limits, sitemap/feed XML validity), 3 new Playwright journeys; screenshots checked at 390px and 1366px (fixed the admin pages table on mobile).

## 2026-12-07 — Phase 10: Advertising & analytics tracking
**Done**
- `Tracking` helpers (item ids shared with the future product feed, hashing, consent), `PurchaseRules`, `ServerTracker` outbox, `SendTrackingEvent` job, `TrackConversions` listener (OrderPlaced, OrderStatusChanged, PaymentReceived, RefundIssued).
- Browser layer: `<x-tracking.scripts />` (GTM, gtag GA4/Ads, Meta, TikTok, Clarity; IDs validated before printing), `<x-tracking.event />`, `window.hsTrack` with shared event ids; events on product, landing, search, checkout, payment and thank-you pages, AddToCart from Livewire.
- Admin → Settings → Tracking & pixels (permission `tracking.manage`): IDs, secret tokens (write-only), toggles, Purchase trigger, consent switch, server event log with resend.
- 12 new Pest tests (demo skip, production payloads with Http::fake, dedupe, prepaid waits for payment, confirmed trigger, refunds, consent, pixels hidden in demo, settings + permissions).
- Browser tests moved to an isolated `hellosquare_e2e` database on port 8001 (D-034) after the OTP test turned flaky from leftover dev orders (IP velocity) and verified phones.

**Not verified**
- No real Meta / GA4 / TikTok account: payload shapes follow official docs (docs/research/tracking.md); TikTok phone hashing format is marked unverified. Use each platform's test event code before going live.

## 2026-12-01 — Session 1 (cont.): Phase 2 Foundation
**Done**
- Owner decisions: name HelloSquare, MIT-with-attribution licence, private repo, extra BD features accepted.
- Private GitHub repo `hellosquare` with `main` + `develop`.
- Settings repository, AppMode guard, Fortify staff auth, Spatie permissions with AccessManager, audit log, admin shell (Livewire 4 class components), business settings with logo/favicon upload, profile with TOTP 2FA, install/doctor commands.
- 57 Pest tests on MariaDB; Pint + Larastan (level 5) clean; visual check with Playwright screenshots at 390px and 1366px (fixed mobile employees table).
- Found & fixed during testing: upload preview crashed on non-image files; factory missing attributes under strict mode.

**Blocked / pending**
- Pushing `.github/workflows/ci.yml` requires the GitHub token `workflow` scope (owner action).

## 2026-12-01 — Session 1: Phase 1 kick-off
**Done**
- Inspected environment: empty project folder (only `goal.txt`), no Git repo. PHP 8.3.36, Node 24.22, Git 2.56, GitHub CLI authenticated. Composer and MariaDB were missing.
- Installed Composer 2.11.3 (installer SHA-384 verified) and portable MariaDB 11.8.10 (SHA-256 verified) without admin rights.
- Verified package versions: Laravel 13.44.1, Livewire 4.4.10, spatie/laravel-permission 8.5.2, Fortify 1.44, Pest 5.3.7 (needs PHP 8.4 → chose Pest 4.7.8), Tailwind 4.3.5, Vite 8.4, Playwright 1.65.1, MariaDB 11.8 LTS.
- Created Laravel 13 skeleton, initialised Git (`main`), first commit.
- Research by four parallel agents → `docs/research/` (payments, couriers, tracking, SMS).
- Wrote ARCHITECTURE, IMPLEMENTATION_PLAN, DECISIONS (D-001…D-015), KNOWN_ISSUES (risks R1–R13), PROJECT_STATUS, NEXT_STEPS.

**Not done / blocked**
- Owner answers to open questions (NEXT_STEPS.md).
- GitHub remote not created (needs owner's go-ahead on name/visibility).
- Production server not inspected (no SSH access provided).

**Notes**
- `pest --init` prompts interactively; `tests/Pest.php` was created before it was stopped.

### 2026-12-15 — Order prices can be changed when editing an order
- Problem: staff could not change a product's price on an order (the price box was read-only and the server always kept the sold price), and the discount box was hidden behind "Edit products".
- Fix: staff with "Staff discounts & order prices" (`orders.discount`) can now change each product's price for that order only (the shop price stays). `OrderEditor` checks the permission and the amount on the server, works out totals again and writes the new prices into the order history. Others see the price read-only; a tampered value is refused.
- The order page button is now "Edit products & price", and the payment card has an "Add discount" / "Change discount" button.
- Tests: 3 new in `tests/Feature/Orders/OrderEditTest.php`; Orders + Security + Access 226/226.

### 2026-12-21 — Landing page top bar: colour and on/off
- The strip with the logo and phone number on a landing page was always white. It now takes the shop colour (Settings → Business) by default, and each page can set its own colour or switch the strip off: Landing pages → Edit → Page settings → "Top bar colour" and "Show the top bar".
- Text on the strip turns white or dark by itself so it stays readable. The colour is checked on the server (`#rrggbb` only) and shows in the live preview.
- Tests: LND-020 in `tests/Feature/Marketing/LandingBuilderTest.php`; Marketing 40/40.

### 2026-12-21 — Landing builder: text style, animation and four new blocks
- Every block's Design tab gained: font (six Bangla fonts served by the shop from `public/fonts/landing`, only the ones a page uses are loaded), heading size, text size, a custom text colour, a heading colour, alignment, and an animation when the block scrolls into view (fade, slide, zoom; off for visitors who ask for reduced motion, and blocks stay visible if the script does not run).
- New blocks: **Headline** (highlighted words, small line above), **Testimonials** (name, place, stars, photo; cards or carousel), **Colours and sizes** (photo cards or colour dots), **Photo with text**.
- Photos block: photo shape (square / tall / wide / as it is) and carousel speed.
- All new values go through `SectionTypes` rules and `SectionData::clean`; `LandingDesign::wrap` checks them again before they reach the page.
- Tests: LND-021, LND-022 in `tests/Feature/Marketing/LandingBuilderTest.php`; Marketing 42/42. Checked in a browser at 390 px and 1366 px: no sideways scroll, fonts load, animated blocks appear.

### 2026-12-22 — Landing order form did not work in a browser (fixed)
- Found while trying the new design screen in a real browser: on every landing page, pressing + changed the quantity but not the totals, and a typed name never reached the server.
- Cause: the form's view began with a Blade `@if`, so Livewire adopted only the product list as the component. The fields, the totals and the order button sat outside it. In the code since the pre-order change of 2026-12-06; server-side tests could not see it.
- Fix: one root element around the whole form. Regression test LND-066. Checked in a browser before and after.

### 2026-12-22 — Landing page from the owner's own AI (D-064)
- New start choice on "New landing page": **Design it with your own AI**. Screen `Admin\Landing\Design` (`/admin/landing-pages/{id}/design`, permission `landing.manage`), four steps: tell your AI (a few questions about photos, then a short prompt to copy), bring the file (choose the .html file or paste the code), add photos, preview and publish.
- `App\Domain\Landing\Design`: `DesignPrompt` (the prompt), `DesignChecker` (the trial run: refuses a file with no or several `{{order_form}}`, unknown markers, no order button, too big, not HTML; removes scripts, handlers, forms, inputs, frames, SVG, outside pictures, outside links and outside files in CSS, and tells the owner; writes a message the owner can send back to their AI), `DesignRenderer` (photos into photo places, markers into the shop's real product name, price and phone), `DesignDom`, `DesignReport`. Table `landing_page_designs`.
- Photos: the AI never places a photo. It leaves named photo places with a shape (square, tall, wide, as it is) and a description; the owner fills each one afterwards with an upload or a product photo. Empty places are hidden from shoppers (staff preview shows them as dashed boxes), and a heading left alone by an empty photo group is hidden too.
- The design is drawn in a shadow root with `contain: layout paint`; the shop's real order form is shown through the design's slot, so ordering, prices, stock, tracking and checkout rules are the same as on any landing page.
- The preview reports parts wider than the phone screen. A copied page copies its design.
- Tests: `tests/Feature/Marketing/LandingOwnDesignTest.php` (LND-100 to LND-106). Full suite 1202/1202, PHPStan 0, Pint clean. Tried end to end in a browser (broken file, good file, photos, preview, publish, shopper on a 390 px phone: no sideways scroll, order link scrolls to the form, quantity changes the total).
- Not done: a crop tool (photos are cut from the middle), choosing where the cut is centred, more than one video, and a try with real files from ChatGPT / Claude / Gemini (only a hand-written sample file was used).
- Also: a recommendation test that failed by chance in long runs (a product id containing "500") now ignores ids.

### 2026-12-22 — Own-AI landing design: safety pass (D-064)
- A set of hostile files was run against the checker. No way to run code was found, but four real gaps were: styles written on an element could still load a file from another site; CSS escapes and `image-set()` got past the address filter; design CSS could make its box cover the whole page; and one crafted file took 13 seconds to check.
- `DesignCss` (new): one cleaner for style sheets and for `style` attributes. Comments and backslash escapes are removed, every at-rule except `@media`, `@keyframes`, `@supports`, `@container` is switched off, and `url()` survives only for small inline pictures.
- `DesignChecker`: allow-list of elements and attributes; markers only in text; contact links listed for the owner; limits on size, tags, depth and photo places; `<style>` and `<body>` found by plain search (no slow patterns). Photo notes are plain labels.
- The order form left the design: `DesignRenderer::parts()` returns the design before and after the order place, each drawn in its own shadow root, with the real form between them. A guard rule in a cascade layer with a per-visit random name pins each piece.
- The saved design is sealed (`landing_page_designs.signature`, HMAC with the app key). A row changed outside the check is not shown, and the screen asks for the file again. Checks are limited to 20 a minute per staff member. The public demo refuses the screen's actions.
- Tests LND-107 to LND-110 (layout, 20 attack families and a hostile style sheet, 11 overload files, seal, rate limit, permission). Browser trial with a hostile design at 390 and 1366 px: both pieces stayed static with `contain: layout paint`, no request left the shop's address, no dialog, the order form kept its font and spacing and its first field was on top and usable.

### 2026-12-22 — Ad tracking: every shop event, on Meta, Google and TikTok
- Read against the platforms' current guides. What was already right: pixel + server event with one id, hashed phone / name / city / country / external ids, IP and browser, `_fbc` made by the server from the ad click and kept with the order, Purchase only for real orders, GA4 purchase inside the shopper's visit, Meta API version (v27.0 answers, checked).
- Gaps closed: a landing page reported only ViewContent and Purchase (now InitiateCheckout when the form is started and Lead on a valid phone number); the shop had no Lead, AddToWishlist, CompleteRegistration, CustomizeProduct, ViewCategory, ViewCart, RemoveFromCart, AddShippingInfo or OrderPlaced; Contact was browser-only; TikTok got only five event names from the server and the pixel was never told who the shopper is; Google was not told about consent; `gbraid` / `wbraid` were not kept.
- `Tracking::EVENTS` is the one list of events with their Meta / GA4 / TikTok names; the browser (`hsTrack`) and `ServerTracker::mirror` both read it. Meta names outside its standard set go as custom events.
- `POST /shop-event` (`TrackEventController`, 40 a minute): events that begin in the browser (heart, call / WhatsApp / Messenger). Only those two names are accepted; product name and price come from the shop's records.
- `Tracking::once()` sends an event once per visit and subject (Lead per phone number, InitiateCheckout per landing page, AddShippingInfo per cart, CustomizeProduct per product). `Tracking::nextPageEvent()` keeps the browser half of an event for the page after a redirect (sign-up).
- TikTok Purchase now carries the time the order was placed. Table of all events in INTEGRATIONS.md.
- Tests: `tests/Feature/Tracking/ShopEventsTest.php` (TRK-070 to TRK-076), with fake ids only.
- Not tested against real accounts: no pixel, token or test event code has been given yet. Meta offers its own Ads MCP server (hosted by Meta, sign-in with the ad account owner's Facebook login and a Meta app id); it can read dataset quality, so it is the tool for the live check, once the owner connects it.
- Not built: Google Ads offline conversion upload for orders confirmed later (Data Manager API); select_item on product cards; sign-up through Google sign-in is not reported as CompleteRegistration.

### 2026-12-22 — Release 1.2.1, README screenshots
- `laravel/fortify` 1.45 and `phpseclib` 4.0.5 (dependency advisories); `composer audit` clean again.
- Fortify's password-confirm and e-mail verification limits get their own counters (`config/fortify.php`), so S-130 holds.
- README: Screenshots section, images in `docs/screenshots/` (taken from the demo shop).

### 2026-12-22 — Browser suite run, request limits, release 1.2.0
- The Playwright suite was run for the first time in this check: 19 of 40 failed. Causes: the suite expects the Bangla shop but ran in the developer's language (now `APP_LOCALE=bn` in `playwright.config.js`); the order button had no Bangla text; the review test still expected the form for visitors (reviews need sign-in now); the menu test did not allow a menu held at the edge of a phone screen. Two workers, because one small PHP server answers every test.
- **Real defect found by it:** "Too many attempts" on the thank-you page. Every `throttle:N,M` route shared one counter per visitor address (or per signed-in staff member), so the dashboard beat, wishlist, search suggestions and account pages used up the allowance of the thank-you and payment pages. Each of the 31 limited routes now names its own counter (`throttle:N,M,name`); thank-you and payment allow 60 a minute. Test S-130 fails if a limited route has no counter of its own.
- Bangla texts added for the order button, pre-order messages, waitlist, Login / Register on checkout, "Sign in to review".
- Demo data: a second landing page drawn from an own-AI design (`database/seeders/Demo/files/own-design-sample.html`, through the same check as an upload), so the public demo shows the design screen with every step; the demo refuses every action of it except moving between steps.
- VERSION 1.2.0, CHANGELOG.

### 2026-12-22 — README list of shops, "Add my shop" form
- README: "Shops using HelloSquare". A shop is listed only after the project owner approves it and only while it shows the licence credit; it is removed on request.
- `.github/ISSUE_TEMPLATE/add-my-shop.yml`: shop owners ask to be listed with a short form (English and Bangla).
