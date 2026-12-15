# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users
- **Shop owners in Bangladesh** running a single online shop, often Facebook-led (f-commerce): they open the admin every day to see how the business is doing (orders, confirmed, sent to courier, returns, sales) and what needs attention.
- **Staff with narrower roles** (default roles: Admin, Manager, Sales Team, Customer Support, Moderator; Super Admin can change any role's permissions). Sales staff call customers to confirm orders and follow up incomplete checkouts; support handles orders and product questions; moderators handle reviews, questions and content. Each sees only what their permissions allow.
- **Many owners are non-programmers** who install and customise the kit through AI agents.

## Product Purpose
HelloSquare is an open-source Bangladeshi e-commerce starter kit: storefront, admin panel, COD checkout with fraud protection, courier booking (Steadfast, Pathao), local payment gateways, SMS, ad-pixel tracking and landing pages, installable in one or two steps. Success: an owner runs the whole shop from the admin, every day, without a developer.

## Positioning
Built for how Bangladeshi online shops actually run: cash on delivery with a confirmation call, courier booking and return risk, phone-number customers, Bangla storefront, owner-set keys with nothing hard-coded. Self-serve: everything is configurable in admin; updates install from a ZIP in the panel.

## Operating Context
- Daily rhythm: orders arrive (site, landing pages, phone orders) as Pending, staff call to confirm, packed, booked with a courier, delivered or returned. Order statuses: pending, on hold, confirmed, processing, ready to ship, shipped, delivered, cancelled, failed delivery, returned.
- Incomplete checkouts and carts without orders are recovered by phone/SMS.
- Admin is used on desktop at a counter or office and on phones by owners away from the shop.
- Money is in taka (stored as integer poisha).

## Capabilities and Constraints
- Laravel 13 + Livewire 4 + Alpine + Tailwind 4; admin is server-rendered Livewire pages.
- Every admin page and action is gated by a granular permission; never by role name. Dashboards must follow permissions, not hard-coded roles.
- Data the system has today: orders and statuses with timestamps, order totals, carts (incl. signed-in shoppers'), wishlists, incomplete checkouts, shipments per courier, payments, products and stock, pre-orders/waitlists, reviews, product questions, SMS log, audit log, fraud risk scores.
- **Not yet tracked:** store visits / sessions. A visit counter would be new work; ad platforms hold traffic data today.
- Admin brand colour is owner-set (`x-brand-style`); the admin must stay readable with any owner colour.

## Brand Commitments
- Admin look (owner's stated preference, 2026-12-06): minimal and calm, but information-rich: as much real business information as is useful, no decoration and no "AI-looking" filler; functional and responsive on phones.
- Keep the "Powered by HelloSquare" credit.
- Plain, friendly English in admin; Bangla on the storefront.
- No business details, keys or brand assets built in.

## Evidence on Hand
- Demo data in demo mode only (`APP_MODE=demo`); no real shop metrics exist in the repo. Dashboard mockups use labelled sample numbers.

## Product Principles
1. The owner should know in one glance whether today is going well and what needs doing.
2. Show each person their own work first; hide what their permissions do not allow.
3. Bangladeshi COD reality first: confirmation, courier, returns and fraud are first-class, not afterthoughts.
4. Simple beats clever for non-technical owners.

## Accessibility & Inclusion
- Works on low-end Android phones and slow connections; readable at arm's length on a shop counter.
