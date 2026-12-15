> Superseded by docs/design/ADMIN-DESIGN-SYSTEM.md (the admin was rebuilt 1:1 from the design templates). Kept for the history of the first pass.

# Admin redesign (2026-12-12): brief and gap list

Source: Claude Design canvas "HelloSquare admin panel" (owner's download, `admin-panel-design/`), 50 screens,
each in desktop/tablet/phone and light/dark. Handoff notes: `handoff/IMPLEMENTING.md` + `hs-admin.css`.
Design numbers are sample data.

## Already built (foundation, do not redo)
- `resources/css/admin.css`: the design kit under `.hs` (+ `.dark`), app shell, responsive rules
  (≥1100 full sidebar, 700–1099 icon rail + slide-over menu, <700 drawer), print rules, and an unlayered
  compatibility block mapping older classes (`hs-card`, `hs-input`, `text-stone-500`, `bg-white` …) to tokens.
- Inter font self-hosted (vite `bunny('Inter')`), owner brand colour from Settings → Business drives `--brand`.
- `layouts/admin.blade.php` + `layouts/partials/admin-sidebar.blade.php`: sidebar with sections, badges
  (pending orders, incomplete checkouts, reviews, questions), collapse to rail, top bar with search, date,
  view store, light/dark switch (saved in the browser, follows the device first), alerts bell, account menu,
  toast (`$this->dispatch('hs-toast', message: '…', error: false)`).
- `App\Domain\Reports\Attention`: permission-filtered "needs your attention" counts (bell, badges, dashboard).
  Its links expect: orders list `?status=pending`, `?status=failed_delivery`, `?risk=high`; products `?tab=low`.
- `OrderStatus::chipClass()` → `chip c-*` classes.
- Export permissions: `ExportOrders`, `ExportProducts`, `ExportCustomers`, `ExportMarketing`, `ExportAuditLog`
  (+ grant migration). `App\Support\Export\CsvDownload::make()` streams a safe CSV (formula-injection safe, BOM).
- Icons: `<x-icon name="…" class="i" />` (Heroicons). Added: bell sun moon download upload printer trash photo
  chevrons-left/right filter wallet dots link copy globe check-circle x-circle video grip key trend-down desktop.

## How a redesigned page is written
- Page header: `<div class="page-head" data-page-head><div><h1 class="h1">Title</h1><p class="sub">One line.</p></div><div class="page-actions">…</div></div>`
  (the `data-page-head` marker stops the layout's fallback title). Breadcrumb: `<nav class="crumb">`.
- Kit classes: card / card-h / card-b, btn btn-primary|outline|ghost|danger (btn-sm), icon-btn, input
  (also `select.input`, `textarea.input`), search (input + icon), select (pill: `<label class="select">Sort by: <select>`),
  field / help / err, cb, swl+sw switch, tabs/tab(.on or aria-current), chip c-*, risk(.med/.high), count, tag,
  tile t-brand|orange|green|violet|red|soft, delta(.neg), navy, stat, tbl inside .scroll-x, ocard, bar-sel, tl/tl-i/tl-dot,
  drop, row, step, swatch, stars, code, pm (permission grid), banner-note(.warn/.bad/.good), pop/pop-i, modal-bg/modal, empty, pager, bar.
- Light and dark must both read well: only use tokens (`var(--ink)`, `--muted`, `--surface`, `--line`, `--brand`, `--link`, …)
  or kit classes; no new hard-coded hex colours. Tailwind utilities for layout/spacing are fine.
- Money: integer poisha in DB; show ৳ with Indian grouping (`App\Domain\Support\Money::format($poisha)`).
- Phones: tables in `.scroll-x`; long lists may switch to cards under 700px.

## Non-negotiable (CLAUDE.md)
Server recomputes prices/totals/stock; every action re-checks its permission inside Livewire; no role-name checks;
secrets never sent to the browser or logged; purchase events only for real orders; keep "Powered by HelloSquare";
money as integer poisha; each feature = backend + validation + authorization + errors + Pest tests + responsive UI.
Exports: check the Export permission, write an audit log entry, mask nothing the user can already see.

## Gap list (design features the app did not have)
Verify each against the code before building; some may partly exist.

**Orders & dashboard**: dashboard period picker, sales-today navy card with month-to-date, order statistics donut
(delivered / in progress / cancelled+returned), orders today vs yesterday, delivery success 30 days + returns, "Needs your
attention" row (Attention), status count cards with 7-day sparklines, sales growth line (this week vs last week), where
orders come from (orders.source: web/landing/admin/phone), recent orders table. Orders list: export CSV, status tabs with
counts, date range, sort, per-status next action buttons, risk filter (`?risk=high`), card rows as in design. Order page:
basic details strip (source, courier), activity timeline, print label, notes. Create/edit order layout. Invoice: Download
PDF (print-to-PDF is fine), business invoice name/BIN/footer from Business settings. Fraud check: result ring, per-courier
table, "Block this number" / "Mark as trusted".

**Catalog**: products tabs (All/Active/Low stock/Out of stock/Drafts) with counts, category filter, sort, inline
visible toggle, sold count, export, row menu. Product form: quick navigation, brand, sub-category, tags, video link,
cost, low-stock alert, per-product delivery charge (shop default / free / fixed — must flow into the server PricingEngine),
completion %, save as draft, live shop preview. Categories: card grid with sub-category + product counts, export, sort,
add/edit modal. Reviews: Pending/Approved/Rejected tabs, reply, open order. Questions: Unanswered/Answered tabs.

**Customers**: stats (total, new this month, repeat buyers %, blocked), return rate column, sort/filter, export.
Customer page: total spent, orders, delivered + risk, activity timeline (orders, reviews, deliveries), Send SMS (custom
message through the SMS layer, logged), Block number. Incomplete checkouts: stats (abandoned today + value, recovered this
week + value, recovery rate 30 days), "stopped at" step (cart / address / payment / recovered), step + date filters,
Send SMS, Call, export. Carts & wishlists: tabs, Message (SMS), most wished products with stock.

**Marketing & content**: landing page cards with visits/orders/conversion, copy link, import/duplicate template; editor
with section list (toggle + order), per-page tracking choice. Bundle offers: start/end dates, scheduled status,
"show on product pages". Coupons: stats (active, used this month, discount given), usage limit, start/end, one use per
customer, export. Banners: tabs (homepage slider / wide banners / announcement bar), announcement bar message + link +
on/off shown on the storefront. Pages: list + editor side by side.

**Team**: employees with phone, last sign-in, active/suspended, require two-step verification, recent activity; roles
with description, member count, permission count, permission grid (rows = areas, columns View/Create/Edit/Delete/Export,
built from the existing granular permissions — do not replace them); audit log filters (user, action, date) + IP column +
export; profile with phone, language, photo, password, two-step, signed-in devices with sign-out. Auth screens and the
setup wizard in the new look (light/dark switch on auth pages too).

**Settings**: Business (currency, time zone, language, invoice name, BIN, invoice footer, favicon); Website (search
title/description, allow indexing, shop open / coming-soon message); Storefront (homepage section toggles, cards per row,
image shape, quick add, discount badge, stock-left, search bar, WhatsApp button, socials); Delivery (per-area delivery
time and free-over, checkout form toggles, minimum order, free delivery above); Order management (general: number prefix,
start from, auto-confirm paid/low-risk, hold high-risk, SMS on status change, cancellation reasons, return window, packing
slip prices, QR code on invoice) + the existing EcomDrive connection; Payments; Couriers (real ones: Steadfast, Pathao,
Carrybee — RedX was removed by D-047); Courier records (parcels sent with stats + Sync now, plus existing accounts);
Fraud rules (auto-block numbers with N+ returns, block by device/IP if feasible); SMS; Email (SMTP + which customer
emails); Telegram (which alerts); Customer sign-in; AI assistant (tone, extra instructions, per-customer daily limit,
WhatsApp hand-over); Tracking (event toggles, consent); Updates. Settings pages end with a sticky
"Changes apply to your shop right away. Discard / Save changes" bar.
