---
version: 1
slug: "resources-views-livewire-admin-dashboard-blade-php"
primary_target: "resources/views/livewire/admin/dashboard.blade.php"
related_targets: ["resources/views/layouts/admin.blade.php"]
---

# Admin dashboard and admin shell

Scope: the admin shell (every admin page) and the dashboard route. Mode: Operate.
Audience: shop owner and staff with narrower permissions; each sees only what their permissions allow.
Job: know in one glance how today is going and work the most urgent open orders first.
Constraint: minimal, information-rich, no decoration (owner's standing preference); responsive to phones.

## Direction contract

THESIS: A seller-central home: an Actions list of counts on the left that filters the order table, sales and the most-urgent-first order table in the middle, the day's order flow, couriers and payments on the right. Dense, familiar, every number clickable to the work behind it. (Owner re-chose on 2026-12-06 from 10 reference looks, picking the Amazon Seller Central style; it replaces the earlier Order Board.)

OWN-WORLD: Navy header (#232f3e) with a white search and orange (#febd69) search button, slate menu bar (#37475a) with grouped dropdowns, cool grey ground (#eaeded), white widgets with 1px #d5d9d9 border and 8px radius, bold 16px widget titles over a hairline, teal links (#007185, hover #c7511f), orange (#ff9900) for bars and counts badges, yellow pill buttons (#ffd814) for each row's next step, red (#b12704) only for late, failed or risky, green (#067d62) for good deltas. Arial-style system face, Hind Siliguri for Bangla.

STORY: Owner scans Actions (to confirm, on hold, to book, failed, risky, incomplete checkouts, carts, reviews, questions), clicks one to filter Manage orders, works rows with the yellow button; glances at Sales summary and the right column. Staff without money see the same without Sales, Visitors, Average order, chart and Payments; moderators see only their queues.

FIRST VIEWPORT: Navy header and slate menu; a date line with Today / 7 days / 30 days; three columns at xl (260px Actions + Inventory, flexible Sales summary + Manage orders, 300px Order flow + Courier performance + Payments). At lg the right column drops under the middle; on phones everything stacks with Actions first.

FORM: Seller Central, chosen from .impeccable/mocks/admin-looks/04-amazon.html.
Signature interaction: Actions rows act as filters for the order table; rows changed since your last visit are shaded; refresh every 30 seconds.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
