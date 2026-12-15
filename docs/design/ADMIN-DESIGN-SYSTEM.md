# HelloSquare admin design system

Every admin screen follows the owner's design kit **exactly**: the design's colours, fonts, sizes and spacing.
Use this guide for every new admin page or feature, so new pages look like they came from the same design.

> **The one rule:** copy, don't interpret. If a board or template exists for what you build, mirror its markup
> 1:1 (same elements, classes, inline sizes, wording, icons) and connect real data. If none exists, build it from
> the patterns below. Ask the owner before you depart from the design.

## 1. Where things are

| What | Where |
|---|---|
| Kit CSS (source of truth for values) | `docs/design/admin/hs-admin.css` + `docs/design/admin/IMPLEMENTING.md` |
| Kit CSS in the app (kit + our additions) | `resources/css/admin.css` (scoped to `.hs`, dark mode = `.hs.dark`) |
| Design templates, one per screen | `docs/design/admin/templates/<board>.html` (`_Sidebar.html`, `_Topbar.html` = the app shell) |
| Design boards (how it must look, 1440 wide, dark) | `docs/design/admin/boards/<board>.jpg` |
| App shell | `resources/views/layouts/admin.blade.php`, `resources/views/layouts/partials/admin-sidebar.blade.php` |
| Shared admin components | `resources/views/components/admin/*` (section 5) |

**Reading a template.** Templates are the design tool's export: `{{x}}` is data, `<sc-for list="{{rows}}" as="o">`
is a loop, `sc-camel-on-click` is a click handler, `sc-camel-view-box` means `viewBox`, `<dc-import name="Sidebar">`
is the shell (already in the layout, do not repeat it). The script at the bottom shows sample data and how classes
are chosen (e.g. `secCls`).

## 2. Tokens (never hard-code colours)

The admin always uses the design's colours. The shop's own brand colour (Settings → Business) is for the
storefront only (D-050).

| Token | Light | Dark | Use |
|---|---|---|---|
| `--brand` | `#3B59E4` | same | primary buttons, active tab line, switches, focus ring |
| `--accent` | `#FE974A` | same | pending chip, highlights |
| `--good` / `--bad` | `#34BF87` / `#E5484D` | same | success / danger |
| `--bg` | `#F1F3F8` | `#0C0D0F` | page background |
| `--surface` / `--surface-2` | `#FFF` / `#F5F6FA` | `#1E2022` / `#282A2D` | cards / inputs, table heads |
| `--line` | `#E3E6EE` | `#2F3235` | borders, dividers |
| `--ink` / `--ink-2` / `--muted` | `#02061D` / `#444B5E` / `#636B7D` | `#F3F4F6` / `#C5C9D1` / `#9BA2AE` | text levels |
| `--hover` / `--active` | `#EDEFF6` / `#E7ECFE` | `#292C2F` / `#303338` | row hover / selected |
| `--link` | `#2D49CE` | `#8EA2FF` | links, outline buttons |
| `--good-ink` / `--bad-ink` | `#0B7A52` / `#C42B31` | `#4FD8A3` / `#FF8085` | coloured text |
| `--navy` | brand mixed with ink | | hero stat card (`.navy`) |

Write colours as `var(--muted)` etc. inside inline styles. Never use Tailwind greys (`text-stone-500`) or hex
values in new pages: they break dark mode.

**Type:** Inter (400/500/600), then Hind Siliguri for Bangla; self-hosted (no CDN). Base 14px / 1.45, numbers
tabular. `.h1` page title, `.h2` card title, `.sub` grey sub-line, `.k` small grey label, `.v` value text,
`.num` big number, `.lbl-caps` group label.

## 3. Page skeleton (every page)

A Livewire view has one root element. It reproduces the design's `<main>` spacing (dashboard uses `gap:24px`):

```blade
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <h1 class="h1">Customers</h1>
            {{-- No grey sub-line under the page title (owner, 2026-12-14). Put a name in the title instead, e.g. "Edit role: Manager". --}}
        </div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            @can(...)<button type="button" wire:click="export" class="btn btn-outline">…</button>@endcan
            <a href="…" wire:navigate class="btn btn-primary">… New order</a>
        </div>
    </div>
    {{-- page blocks --}}
</div>
```

- `data-page-head` stops the layout from adding a second title.
- Sub-pages put a breadcrumb above the title: `<nav class="crumb" aria-label="Breadcrumb"><a href="…">Home</a> (chevron svg) <a href="…">Orders</a> (chevron svg) <span>#HS-…</span></nav>`.
- Layout `main` already has 24px padding; no max-width.

## 4. Building blocks (kit classes)

| Need | Markup |
|---|---|
| Card | `<section class="card"><div class="card-h"><h2 class="h2">Title</h2><span class="sp">actions</span></div><div style="padding:20px">…</div></section>` |
| Stat tile | `<div class="card" style="padding:16px 20px"><p class="sub">Total</p><p class="num">606</p></div>`; colour icon box `.tile t-brand / t-orange / t-green / t-violet / t-red / t-soft` |
| Grid of cards | `style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px"` |
| Two columns (main + side) | outer `display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start`; main `flex:999 1 560px;min-width:0`; side `flex:1 1 340px` |
| Buttons | `.btn` + `.btn-primary` / `.btn-outline` / `.btn-ghost` / `.btn-danger` / `.btn-danger-solid` / `.btn-good` / `.btn-quiet`; sizes `.btn-sm`, `.btn-xs`; icon only `.icon-btn` / `.icon-btn-sm` |
| Inputs | `<input class="input">`, smaller `.input-sm`; field = `<label class="field"><span>Label</span><input class="input"></label>`, help `.help`, error `.err` |
| Search box | `<div class="search" style="flex:1 1 280px;max-width:420px"><input class="input" type="search"><svg class="i">…</svg></div>` |
| Select pill | `<x-admin.select-menu label="Sort by:" model="sort" :value="$sort" :options="[...]" />` |
| Checkbox / switch | `<input type="checkbox" class="cb">`; switch `<label class="swl"><input type="checkbox" …><span class="sw"></span></label>` |
| Tabs | `<div class="tabs" role="tablist"><button class="tab on">All orders <span class="muted">(613)</span></button>…</div>` (they wrap onto a new line, never a scroll bar) |
| Orders list | Six layouts, one set of row pieces: `orders/row/*.blade.php` partials + `OrderRows` data, arranged by `orders/layouts/*.blade.php`; CSS `.ol-*` (container queries). Add a new row fact once in OrderRows + a partial, then place it in each layout. The Incomplete tab swaps the list for `orders/incomplete.blade.php` (unfinished checkouts, not orders: Confirm order / Call / No answer / Not interested). |
| Printing | Print designs live outside the admin kit: `resources/views/print/` (own small CSS in `print/styles.blade.php`, mm sizes, `--pa` = shop brand colour on invoices, pure black on stickers). Add a design: an entry in `PrintDesigns` + a view in `print/designs/`, built from `print/parts/*`. |
| Status chip | `<span class="chip c-pending">Pending</span>`; also `c-confirmed c-processing c-ready c-shipped c-delivered c-cancelled c-returned c-failed c-hold c-paid c-unpaid c-active c-blocked c-draft c-info`. For orders use `$order->status->chipClass()` |
| Risk dot | `<span class="risk">Low fraud risk</span>`, `.risk.med`, `.risk.high` |
| Table | `<section class="card" style="overflow:hidden"><div class="scroll-x"><table class="tbl" style="min-width:900px">…` with column widths on `<th style="width:…%">` |
| Avatar / thumb | `.ava` (`.ava-sm`, `.ava-lg`) with initials or `<img>`; product `.thumb` / `.thumb-sm` |
| Menu (⋮) | wrapper `position:relative` + Alpine `x-data="{open:false}"`; `.icon-btn` trigger; `<div class="pop" x-show="open" x-cloak>` with `.pop-i` items |
| Modal | `<div class="modal-bg"><div class="modal">…</div></div>` (`.modal-lg` wider) |
| Count badge | `<span class="count">12</span>` (red = new); `.count.read` grey once read (sidebar, bell) |
| Top bar menu | `.pop.tb-pop`: under the top bar; on phones it becomes full width so it never goes off screen |
| Selection bar | `<div class="bar-sel"><strong>3 selected</strong> buttons…</div>` |
| Notice | `<div class="banner-note">…</div>`, colours `.banner-note.good` / `.warn` / `.bad` |
| Empty state | `<div class="empty">…</div>` |
| Timeline | `.tl`, `.tl-i`, `.tl-dot` (`.bad`) |
| Progress bar | `<div class="bar"><span style="width:48%"></span></div>` |
| Steps | `.step` / `.step.on` (setup wizard) |
| Order card (orders list) | `.ocard` > `.ocard-h` (customer line) + `.ocard-b` (5-column grid) |

**Icons.** Paste the template's inline SVG (`<svg class="i" width="18" height="18" viewBox="0 0 24 24">…</svg>`;
`.i` = 18px stroke icon, `.i-sm` 16px, `.i-lg`). Or use `<x-admin.lucide name="…" />` (design icons: dashboard,
cart, shield-check, shield, package, folder, users, clock, heart, star, question, file, bag, tag, megaphone, user,
archive, settings, store, menu, search, calendar, sun, moon, bell, chevron-*, chevrons-*, plus, wallet, truck,
arrow-up, arrow-down, phone, more, x, check, check-circle, info, logout, mail, lock, eye, printer, download, chart,
banknote) or `<x-icon name="…" class="i" />` (older Heroicon set).

## 5. Shared components

| Component | Use |
|---|---|
| `<x-admin.select-menu label="Sort by:" model="sort" :value="$sort" :options="$opts" placeholder="Filter" icon="filter" />` | The design's "Label: **Value** ⌄" pill; sets a Livewire property |
| `<x-admin.list-pager :paginator="$rows" noun="orders" one="order" />` | List footer: "Showing 10 of 248 orders" + Previous / pages / Next |
| `<x-admin.settings-card title="…" sub="…" :flush="true" pad="16px">` | Settings section card (`<x-slot:head>` for a custom header) |
| `<x-admin.settings-field label="…" for="id" help="…" :error="$errors->first('x')" as="div">` | Label + control + help + error |
| `<x-admin.settings-switch label="…" help="…" wire:model="x" />` | One on/off row |
| `<x-admin.settings-save-bar target="save" />` | "Changes apply to your shop right away. [Discard] [Save changes]" |
| `<x-float-field kit="admin" id="email" :label="__('Email')" type="email" name="email" :error="…" />` | Sign-in screens only: Instagram-style floating label (label inside the box, slides up on tap), × to clear, eye on passwords. Shop uses `kit="shop"` (or `x-account.field`). Normal admin forms keep `.field` + `.input` |
| `x-admin.order-items`, `contact-buttons`, `courier-mini`, `success-ring`, `whatsapp-icon` | Order list / order page pieces |

## 6. Page patterns

- **List page** (customers, products, coupons …): skeleton → optional stat tiles → toolbar (search left; select
  pills right with `margin-left:auto`) → optional `.bar-sel` when rows are ticked → table card → `list-pager`.
  **10 rows per page.** Reference: `resources/views/livewire/admin/customers/index.blade.php`.
- **Detail page** (order, customer): crumb + title row with chip and actions → two columns: main cards left
  (`flex:999 1 560px`), side cards right (`flex:1 1 340px`). Reference: `orders/show.blade.php`, `customers/show.blade.php`.
- **Form page** (product, landing page, employee): two columns of cards; completion/preview cards on the right;
  actions in the header and at the end. Reference: `products/form.blade.php`.
- **Settings page**: skeleton → two columns of `settings-card`s → `settings-save-bar` at the end (not sticky).
  Reference: `settings/business.blade.php`, `settings/fraud.blade.php`.
- **Dashboard-style overview**: grid of stat cards, `.navy` hero card, attention card, charts (inline SVG).

## 7. Rules that keep pages consistent

1. **Extras below.** A working feature that the design does not draw stays, in the same kit style, below the
   design's blocks or inside the card it belongs to (owner's choice). The top of the page is the design.
2. **Never fake.** A design control with no backend is shown disabled with `title="Coming soon"` and listed in
   `docs/NEXT_STEPS.md`; never show sample numbers.
3. **Permissions everywhere.** Hide buttons with `@can`, and still `$this->authorize()` inside every Livewire action.
4. **Responsive = the template's own rules** (flex-wrap, `auto-fit`, `.scroll-x`). No invented breakpoints. Check
   1440, 820 and 390 wide: the page must never scroll sideways; wide tables scroll inside their card.
5. **Dark and light** both work through tokens only. Theme is saved per browser (`hs-theme`).
6. **Alpine gotcha:** do not put `x-show` on an element whose `display` comes from an inline style (Alpine removes
   it, so `display:grid` becomes block). Wrap it in a plain `<div x-show>`.
7. **Blade gotcha:** text like `shop@endif` breaks Blade; keep a space or non-letter before `@`.
8. **No new Tailwind arbitrary classes** in admin pages; use kit classes + inline styles like the templates (so a
   CSS build is not needed for page work). Only change `resources/css/admin.css` for something every page needs.
9. **Phone keyboard (automatic, project-wide).** Every layout's viewport tag has `interactive-widget=resizes-content`;
   on phones/touch screens text boxes are 16px (so iPhones do not zoom) and `app.js` brings a tapped box into view
   above the keyboard. Anything fixed to the bottom of the screen (bottom bars, floating buttons) gets
   `data-kb-hide` so it steps aside while typing. Use `100dvh`, not `100vh`, for full-screen heights.
10. **Save where it belongs.** A long settings form uses `x-admin.settings-save-bar` (it sticks to the bottom of
   the screen). A page with several independent cards (like My profile) puts Save inside the card it saves.
   Long lists (devices, logs) show a few rows and a "Show all".
11. **Photo uploads:** `accept="image/png,image/jpeg,image/webp"` + `UploadRules::photo()` on the server +
   `ImageProcessor` to store. The browser shrinks photos automatically. Never accept SVG.
12. **Keep the credit:** the sidebar footer shows "Powered by HelloSquare" (licence).

## 8. Checking a new page

```sh
php artisan serve --port=8080            # local site
npm run build                            # only if admin.css changed
php artisan view:clear && php artisan test
```

Take a screenshot at 1440 dark and compare it side by side with the closest board in `docs/design/admin/boards/`
(header, spacing, sizes, colours, chips, buttons). Then light, 820 and 390.
