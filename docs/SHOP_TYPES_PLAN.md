# Plan: one system for any kind of shop

Written 2026-12-22 from reading the code. **Built so far: steps 1 and 2.** It covers what a shop *sells* and how a shop is
*run*. Gap numbers (G1–G8) are explained in [KNOWN_ISSUES.md](KNOWN_ISSUES.md#gaps-making-e-commerce-kit-fit-any-kind-of-shop).

## 1. How one system can cover everything and stay simple
| Layer | What is in it | Who sees it |
|---|---|---|
| **Core** | What every shop needs: products, orders, courier, customers, stock, money | Everyone |
| **Modules** | What some shops need: counter sales, restaurant, branches… Each has one on/off switch | Only shops that switch it on |
| **Connections** | What other software does better: accounting, salary | Export or API |

- Owners build their own shop. A **shop type** (Toys, Clothing…) is only a list of examples to copy from, item by item.
  A shop can sell toys *and* clothes.
- The code never asks "is this a toy shop?". It asks "does this product have an age?" or "is this module on?".
- Switching a module off hides it and keeps its data.

## 2. The whole map
✅ works today · 🔨 planned, with its step · 🧩 planned as a module · ➡️ left to other software

| Area | ✅ Today | To come |
|---|---|---|
| **Products** | Variations, bundles, pre-orders, video, brand, page design, details such as age or RAM, photo per colour, size charts and nutrition tables (Table specifications) | 🔨 CSV import (5) · 🧩 expiry dates, digital products, bookings (12) |
| **Finding products** | Categories, search, filters for price, brand, size, colour, age and other details, in stock | – |
| **Selling** | Website, landing pages, phone orders, AI agents | 🧩 Counter sales (9) · restaurant (10) · wholesale (12) |
| **Orders** | Confirmation calls, editing, holds, printing, fraud checks | 🔨 Customer cancels, returns, exchanges (8) |
| **Delivery** | Steadfast, Pathao, Carrybee, tracking, charges by area | Pickup, delivery times and own delivery staff (built) |
| **Taking money** | Cash on delivery, bKash, SSLCommerz, aamarPay, Send Money, refunds, courier cash matching | 🧩 cash drawer (9) · due payments (12) |
| **Stock** | Counts, low-stock warning, back-in-stock SMS | 🔨 Stock history (3) · suppliers, purchases, stock count (6) · 🧩 barcode labels and scanning (9) · 🔨 branches (11) |
| **Costs and profit** | Cost price is saved | 🔨 Expenses, profit, VAT (7) · ➡️ full accounting |
| **Customers** | Accounts, history, reviews, questions, wishlists | 🔨 E-mails, warranty (8) · 🧩 points, store credit, groups (12) |
| **Marketing** | Coupons, offers, banners, ad tracking | 🔨 Gift wrap and message (8) |
| **Staff** | Roles, permissions, activity log | 🧩 Sales per cashier (9) · ➡️ salary, attendance |
| **Setup** | Install wizard, setup guide with examples, module switches, demo shops | – |

## 3. Decisions to make right now, so nothing is rebuilt later
Each is built with the first step that needs it, not before.

| Decision | Why: what the code does today | First needed |
|---|---|---|
| **Save the cost price on each order line when it is sold** | Done in step 1. Orders placed before it have no cost, so their profit stays unknown | 1 ✅ |
| **Cash from couriers and the counter is a payment record**, like bKash | Done for couriers in step 2 (`PaymentService::recordCourierCash`). The counter must do the same | 2 ✅, 9 |
| **A module switch in the admin** | Done in step 4 (`ShopTypes/Modules`, route middleware `module:<key>`). Each later module adds itself to that list | 4 ✅ |
| **An order says how it is handed over**: courier, pickup, counter or table | Every order needs a customer, phone and address, which a walk-in buyer does not give | 9 |
| **A cart line is known by product + variation + choices** | The database allows one line per product and variation, so a gift-wrapped toy and the same toy unwrapped would merge | 8 |
| **Stock belongs to a place** | There is one stock number per product. Done: the product's number is the main branch's, other branches use `branch_stock`; only `InventoryService` changes either | 11 |

## 4. Steps
Each can be released alone. Steps 1–8 are core; 9–12 are modules. Step 9 is built after step 5, because some shops need it
early and the switch from step 4 is then ready. The numbers are only names.

### Release A: sell better, lose no money
**1. Product details and filters** (G3, G4) — ✅ built 2026-12-22, not released
- The owner makes details (choice, number with unit, yes/no, text), per category if wanted, so toys do not ask for RAM.
- A details table on the product page; filters on category, shop and search pages, showing only what matches something.
- Filters use saved choices, so "Red" and "red" cannot become two filters.
- Neutral hints instead of "1 Ltr", "Mustard oil" and "expired product". Cost price saved on order lines.
- *Done when:* a parent on a phone opens Toys, picks "3–5 years" and a brand, and sees only matching toys in stock;
  5,000 products stay inside the limits in PERFORMANCE.md.

**2. Courier cash matching** — ✅ built 2026-12-22, not released; not yet tried with a real payout file
- Each parcel already stores the cash to collect and, when the courier returns it, the fee. New: enter or upload the
  courier's payout list, match it by parcel number, and see paid, short, late and unknown parcels.
- A list "money couriers owe you", by courier and age. Nothing is marked paid without a payout line.
- Needs a real payout file from each courier; their format is not known yet.
- *Done when:* the total of a real payout equals the matched parcels, minus fees, to the poisha.

### Release B: quick to start
**3. Better variations** — ✅ built 2026-12-22, not released: photo per variation that the gallery and cart follow, colour circles, size charts, cost,
weight and low-stock warning per variation, stock history page.

**4. Shop setup guide and module switches** (G1) — ✅ built 2026-12-22, not released. Owner's decision: shops make their own
categories, details and size charts, so nothing is added automatically. Settings → Shop setup guides them, with examples to
copy from (tick what you want, nothing is ticked beforehand) and a switch per module. Demo shops for Food, Toys, Clothing (one toy shop since 2026-12-25, D-069).

**4b. Make it your own** — ✅ built 2026-12-22, not released. Added 2026-12-22 on the owner's wish that everything can be customised. In this order:
(1) own checkout questions, (2) questions on a product, such as a name to print or a gift message, (3) own words in the shop,
in Bangla and English, (4) own order labels on top of the fixed order steps, (5) own cancel reasons, (6) own top menu,
(7) own home page sections. Fixed on purpose: totals, stock, refunds, payment checks and the main order steps.

**5. Product import** ✅ built 2026-12-22 (G2) — CSV with a preview and errors per row, then in the background. Updates by SKU. Stock changes
only if the file has a stock column. Photo addresses inside the network are refused.

### Release C: sell at a counter too (module)
**9. Counter sales (POS)** — some shops have a counter and some do not, so this is **off by default**. It is switched on in
Settings → Shop setup; installing the shop asks nothing new.
- Off: no counter menu, page, permission or report is shown, and the online shop works exactly as before.
- On: scan or search, walk-in customer, cash/bKash/card, change, receipt, cash drawer opened and closed per cashier,
  returns at the counter, barcode labels, and scanning with a phone or USB scanner.
- The counter and the website share one stock, so the last piece cannot be sold twice.
- Needs internet; selling offline is a separate decision.
- *Done when:* the same tests pass with the module on and off, and a counter sale lowers the website's stock at once.
- 🔨 **Part 1 built 2026-12-23, not released:** the switch, the "Sell at the counter" permission, the Counter page
  (scan or search, walk-in buyer with or without a phone, cash/bKash/Nagad/card, change, staff discount), payment
  records, a 58/80 mm receipt. Part 2: cash drawer per cashier with the difference and a drawer list. Part 3:
  returns at the counter (all or part, money back by hand). Part 4: barcode labels. Step 9 is built, with its
  follow-ups (managers close forgotten drawers; returns come off the sales figures).

### Release D: know your profit
**6. Buying and stock control** — suppliers, purchases (ordered → received, also partly), what you owe, average cost after
each purchase, stock count with a list of differences (by scanner when counter sales is on).
*Part 1 built 2026-12-23:* suppliers, purchases received in parts, average cost, payments and what is owed.
*Part 2 built 2026-12-23:* stock count by category, for all products or by scanner, with a list of differences.

**7. Expenses, profit and VAT** (G5, G6) — expenses by kind (ads, rent, packaging), profit per order, product and month:
sales − goods − courier − returns − expenses. VAT per product. **Ask an accountant for the VAT rules first.**
*Part 1 built 2026-12-23:* expenses and profit. *Part 2 built 2026-12-23:* VAT inside the prices, with rates the owner enters (check them with an accountant).

### Release E: after the sale
**8. Returns, gifts and messages** (G7, G8; part 1, cancel / return / exchange, part 2, e-mails / reorder, part 3, gift wrap, and part 4, warranty and serial numbers, built 2026-12-23: step 8 is done) — cancel before confirmation, return or exchange request with a photo, reorder;
serial number and warranty end date; order e-mails; gift wrap (price added by the server), gift message, invoice
without prices.

### Release F: modules for other ways of selling
**10. Restaurant** (built 2026-12-23) — choices and add-ons per item, notes, opening hours, "sold out today", pickup, tables, delivery slots,
own delivery staff, a short order flow, a kitchen screen.

**11. Branches and warehouses** (built 2026-12-23) — stock per place, transfers, staff limited to their branch, reports per branch.

**12. Smaller modules, each when a real shop asks** — ✅ wholesale prices and customer groups · ✅ due payments (buying on account) · ✅ expiry dates and batches · ✅ digital products · ✅ bookings · ✅ age-restricted goods.

## 5. What each shop uses
| Shop | Details and filters | Suggested modules | Ready after |
|---|---|---|---|
| **Toys** | Age, brand, material, battery, small parts warning | Counter sales | Release A (gift wrap: E) |
| Clothing, shoes | Size, colour, fabric, fit | Counter sales | Release B |
| Cosmetics | Brand, skin type, shade, volume | Expiry dates | Release B |
| Electronics | Brand, RAM, warranty | Counter sales | Release E |
| Books, stationery | Author, language, class | Counter sales | Release A |
| Food, grocery | Weight, origin | Expiry dates | Works today |
| Furniture | Size, material, colour | – | Release B (big parcels need another courier) |
| Wholesale | As the goods | Wholesale, due payments | Step 12 |
| Restaurant | Spice level, portion | Restaurant | Step 10 |
| Shop with several branches | As the goods | Branches, counter sales | Step 11 |

## 6. Left out on purpose
| Not built | Why | Instead |
|---|---|---|
| Points and store credit | Owner's decision 2026-12-23: not needed | Coupons |
| Many sellers in one shop (like Daraz) | Seller payouts, disputes and seller accounts: a different product | – |
| Full accounting, tax returns | Rules change and mistakes are costly | Export for an accountant |
| Salary and attendance | Not part of selling | Other software |
| Factory production | Very different per factory | Other software |
| Countries outside Bangladesh | Phones, districts, couriers, payments and money are all Bangladeshi: a major rebuild | Owner may decide otherwise |
| Medicine with prescriptions | Needs a licence and legal advice | – |

## 7. Checking that nothing is forgotten
Before each release, walk through one working day of five sample shops (toys, clothing, electronics, a shop with a counter,
a restaurant): goods arrive → priced → sold → packed → delivered → money received → returned → profit read. Every moment
where the owner needs paper or Excel goes into the map in section 2.

## 8. Rules for every step
- Existing shops see no change until the owner uses the new feature. Database changes only add.
- Server-side prices, a permission on every action, Bangla and English, [the admin design](design/ADMIN-DESIGN-SYSTEM.md).
- Tests, browser tests and docs with each step. Modules must also be tested switched off.

## 9. Questions for the owner
| # | Question | Used if no answer |
|---|---|---|
| 1 | Counter sales? **Answered 2026-12-22:** some shops have one, some do not → a switch, off by default, built after step 5 | – |
| 2 | Bangladesh only? | Yes |
| 3 | Which modules are free and which are paid? | Decide before step 9 |
| 4 | Can you get one real payout file per courier? | Step 2 starts with typing amounts in |
