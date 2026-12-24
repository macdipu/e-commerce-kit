# Running your orders in EcomDrive

E-Commerce Kit is your website. If your team already works in **EcomDrive** (order management), you can let
EcomDrive run the orders: every website order appears in EcomDrive's **Web orders** list, your team confirms it,
books the courier and tracks it there, and the order status on your website updates by itself.

You can stop at any time with one button. Nothing is lost on either side.

## Connect (about 5 minutes)

1. **EcomDrive** → Settings → Integrations → **External API**: copy your **business ID** and create a
   **website key** (starts with `ecds_`). A website key is better than the main key: creating a new main key in
   EcomDrive would stop the old one.
2. **E-Commerce Kit admin** → Settings → **EcomDrive (order management)**: paste the business ID and key, tick
   **Connect** and press **Save**. The connection is tested first; if it does not work you see why and nothing
   is switched on.
3. **EcomDrive** → Settings → Integrations → **Order webhooks**: add the webhook address shown on the E-Commerce Kit
   page, tick *Web order status*, *Order approved* and *Approved order status*, save, and paste the
   **signing secret** (starts with `ecdw_`) back into E-Commerce Kit. Without it, statuses still come back, but
   only once an hour.
4. Already have open orders? Press **Send open orders** (orders not yet with a courier). Orders already booked
   with a courier stay in E-Commerce Kit.

**SKUs:** EcomDrive finds products by their SKU (stock code). Every product here has one (left empty, one is made
for you). Give your products in EcomDrive the same SKUs so stock and reports line up.

## What changes while connected

| | In E-Commerce Kit | In EcomDrive |
|---|---|---|
| New orders, incomplete checkouts | arrive and are sent | appear in Web orders |
| Confirm, edit, cancel, book courier | locked (a note says why) | done here |
| Order status, courier, tracking, cash to collect | shown, updated by itself | set here |
| Stock | put back when EcomDrive cancels or returns an order | EcomDrive's own stock |
| Facebook/Google Purchase event | sent when EcomDrive approves the order | — |

Orders that could not be sent show **Not sent** with the reason, on the order page and the settings page, with a
**Send again** button. While an order is not sent it stays fully usable in E-Commerce Kit.

Customer SMS: E-Commerce Kit still sends its order SMS. If EcomDrive sends SMS too, switch one of them off so
customers do not get two.

## Leave

- **Pause**: untick Connect and save. Keys are kept; new orders stay in E-Commerce Kit.
- **Disconnect**: one button. Switches off and erases the keys. Then delete the webhook in EcomDrive.

Either way every order unlocks at once and keeps the last status EcomDrive sent; you confirm and book couriers in
E-Commerce Kit again. Orders that were in EcomDrive keep showing their EcomDrive invoice and courier on the order page.

## For developers

- Code: `app/Domain/OrderSync` (contract, EcomDrive and demo drivers, jobs, `OrderSync` service), webhook
  `POST /webhooks/order-sync/ecomdrive` (HMAC-SHA256 of `timestamp.rawBody`, 5-minute window, repeated deliveries
  and older updates ignored), catch-up `php artisan ecom:order-sync-catch-up` (hourly).
- Keys can also come from `.env`: `ECOMDRIVE_BUSINESS_ID`, `ECOMDRIVE_API_KEY`, `ECOMDRIVE_WEBHOOK_SECRET`.
- Decision D-049. Tests: `tests/Feature/OrderSync`.
