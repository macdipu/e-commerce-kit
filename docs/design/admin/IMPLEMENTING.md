# HelloSquare admin: new look, implementation notes

Design lives in the Claude Design canvas "HelloSquare admin panel" (9 screens + Sidebar + Top bar).
`hs-admin.css` is the shared stylesheet used by every screen: copy it, it is the spec.

## 1. Drop-in
1. Copy `hs-admin.css` to `resources/css/admin.css` and `@import './admin.css';` at the end of `resources/css/app.css`
   (or load it only in `layouts/admin.blade.php` through Vite).
2. In `layouts/admin.blade.php` add class `hs` to the wrapper (replace `hs-admin`), plus `dark` when dark mode is on.
3. Font: Inter (400/500/600) with Hind Siliguri fallback for Bangla. Replace the DM Sans link.
4. Brand colour: the CSS already reads `--brand` and `--accent`. Remove the hard-coded `--brand:#3B59E4`
   / `--accent:#FE974A` lines from `.hs{}` so `x-brand-style` (Settings > Business) wins. Derived colours
   (navy card, tints, active nav) use `color-mix()` so any owner colour stays readable.
5. Dark mode: toggle `dark` on the `.hs` wrapper from Alpine (`x-data="{dark: localStorage.hsDark==='1'}"`), save to localStorage.

## 2. Class map (design name -> use)
card, card-h, card-b · btn btn-primary/outline/ghost/danger (btn-sm) · icon-btn · input, select, search, field, cb, sw (switch)
tabs/tab(.on) · chip c-{pending,hold,confirmed,processing,ready,shipped,delivered,cancelled,failed,returned,paid,unpaid,active,blocked,draft}
risk (low default, .med, .high) · tile t-brand/orange/green/violet/soft · delta (.neg) · navy (hero stat card)
tbl (tables, wrap in .scroll-x) · ocard/ocard-h/ocard-b (order cards) · bar-sel (bulk bar) · tl/tl-i/tl-dot (timeline)
side (.col = collapsed), nav-i(.on), sub-nav, lbl-caps, topbar, ava, thumb, crumb, drop, modal-bg.

## 3. Screens -> existing Livewire views
| Design | View |
|---|---|
| Dashboard | livewire/admin/dashboard.blade.php |
| Orders | livewire/admin/orders/index.blade.php (status tabs = the 10 statuses + counts) |
| Order details | livewire/admin/orders/show.blade.php |
| Products / Add product | livewire/admin/products/index + form |
| Categories | livewire/admin/categories/index (modal = existing edit form) |
| Customers / Customer details | livewire/admin/customers/index + show |
| Fraud check | livewire/admin/customers/courier-check |
| Sidebar / Top bar | layouts/admin.blade.php + layouts/partials/admin-sidebar.blade.php |

Sidebar nav is the real HelloSquare nav (same groups/labels), not the reference kit's. Keep filtering items with `@can`
and keep the pending-orders count badge. Keep "Powered by HelloSquare".

## 4. Rules to keep
- Every block still needs its permission check; the dashboard "Needs your attention" cards must only show what the user can act on.
- Phones: below ~1024px the sidebar becomes the existing drawer (the canvas stacks it only to stay simple). Tables get `.scroll-x`.
- Money is integer poisha in the DB; format as ৳ with Indian grouping (1,25,000) in views.
- All numbers in the design are sample data.


## 5. All pages (added)
Each page exists as desktop, tablet and phone on the canvas, in light and dark (sun/moon button).
| Design board | HelloSquare view |
|---|---|
| Login, Forgot password, Reset password, Two-step check, Confirm password | admin/auth/* |
| Setup wizard | livewire/setup/wizard |
| Create order / Edit order / Invoice | orders/create, orders/edit, admin/invoice |
| Incomplete checkouts, Carts & wishlists | checkouts/index, customers/carts-wishlists |
| Reviews, Product questions | reviews/index, questions/index |
| Landing pages / Edit landing page | landing/index, landing/edit |
| Bundle offers, Coupons | marketing/offers, marketing/coupons |
| Banners, Pages | content/banners, content/pages |
| Employees / Edit employee | employees/index, employees/form |
| Roles / Edit role (permission grid) | roles/index, roles/edit |
| Audit log, My profile | audit-logs/index, profile |
| Settings: Business, Website, Storefront, Delivery, Order management, Payments, Couriers, Courier records, Fraud rules, SMS, Email, Telegram, Customer sign-in, AI, Tracking, Updates | settings/* and system/updates |

## 6. Responsive rules (in hs-admin.css)
- Desktop: full sidebar. Tablet (under about 1100 px): sidebar becomes an icon rail. Phone (under 700 px): sidebar hidden,
  the menu button in the top bar opens it as a slide-in drawer, page padding 16 px, order cards become one column.
- In the design these use container queries on `.hs-root` so each artboard answers to its own width. In Laravel you can keep
  `@container` or swap to normal `@media (max-width: ...)` with the same numbers.
- Toggles use `<label class="swl"><input type="checkbox"><span class="sw"></span></label>`: works without JS; bind with wire:model.
- Tables sit in `.scroll-x`; never let a table force the page to scroll sideways.
