# API for a customer mobile app

A REST API (JSON over HTTPS) so that an Android or iPhone app can do what a customer does on the website: browse, sign
in, fill a cart, order, pay and follow orders. The website does not use it and does not change.

**Shop owner:** switch it on in **Settings → Website & domain → Mobile app**. It is off until you do. Give the address shown
there and this page to the person who builds the app. While it is off, every address answers "not found".

## Rules for the app

- **Address:** `https://<your-shop>/api/v1`. Send and expect JSON (`Content-Type: application/json`).
- **Money** is `{"amount": 50000, "text": "৳500"}`: `amount` in poisha (100 = ৳1), `text` ready to show. Never compute totals
  in the app; the server decides every price, discount and delivery charge.
- **Signed in:** `Authorization: Bearer <token>`. Keep the token in the phone's secure storage. It lasts 400 days. Any
  answer `401` with `"error": "signed_out"` means: forget the token and show the sign-in screen.
- **Cart:** every cart answer has `cart_token`. Always save the newest one and send it as `X-Cart-Token`. A guest has a cart too.
  Also send it when signing in, so the cart goes to the account.
- **Order key:** `order.key` opens that one order without signing in. Send it as `X-Order-Key`. Keep it private.
- **New fields** may be added at any time; ignore what you do not know. A change that breaks apps gets a new address (`/api/v2`).

### Errors

`message` is always fit to show to the customer, in the shop's language, except `idempotency_key_needed`.

| Status | Meaning |
|---|---|
| 401 | `signed_out` |
| 403 | `sign_in_way_off`: the owner switched this way of signing in off |
| 404 | Not found, or not this customer's |
| 409 | Something has to happen first: `code_needed` (SMS code) or `pay_online` (no cash on delivery for this number; see `payment_methods`) |
| 422 | Wrong input: `errors` lists the fields, or `error` says what (`cart_empty`, `below_minimum`, `coupon_refused`, `not_enough_stock`, `order_refused`…) |
| 429 | Too many tries |
| 503 | `shop_closed` |

## Addresses

🔒 = signed in. 🔑 = signed in as the order's customer, or `X-Order-Key`.

| | Address | What it does |
|---|---|---|
| GET | `/shop` | Name, currency, which sign-in ways are on, checkout settings and the owner's own questions. Ask this first. |
| GET | `/areas` · `/areas?district_id=1` | Districts · thanas of one district |
| GET | `/categories` | The category tree |
| GET | `/products` | `q`, `category` (slug), `offers=1`, `sort` (`popular`, `newest`, `price_asc`, `price_desc`), `page`, `per_page` (up to 48), and filters: `min`, `max`, `stock=1`, `brand[]`, `o[]`, `d[..][]` as offered in `filters` |
| GET | `/products/{slug}` | Everything about one product: photos, options, variants, questions, booking times |
| GET | `/products/{slug}/reviews` | Approved reviews |
| POST | `/auth/code` → `/auth/code/verify` | `phone` → `phone`, `code`, `device`. Makes the account on first use |
| POST | `/auth/password` | `login` (mobile number or email), `password`, `device` |
| POST | `/auth/register` → `/auth/register/verify` | `name`, `phone`, `email`, `password` → the same plus `code` |
| POST | `/auth/forgot` → `/auth/reset` | `phone` → `phone`, `code`, `password` |
| GET, PATCH | `/me` 🔒 | See · change `name`, `email` |
| POST | `/me/code` 🔒 | SMS code to prove it is them (accounts without a password) |
| PUT | `/me/password` 🔒 | `password` and `current_password` (or `code`) |
| POST | `/me/sign-out` · `/me/sign-out-others` 🔒 | This phone · every other phone and browser |
| DELETE | `/me` 🔒 | Close the account, with `current_password` or `code`. The app stores ask for this inside the app |
| GET, DELETE | `/cart` | See · empty |
| POST | `/cart/items` | `product_id`, `variant_id`, `quantity`, `answers` |
| PATCH, DELETE | `/cart/items/{id}` | `quantity` · remove |
| POST | `/checkout/quote` | `district_id`, `thana_id`, `handover`, `coupon`, `gift`, `phone`: the exact total, payment methods, delivery times. Saves nothing |
| POST | `/checkout/orders` | Places the order (below) |
| POST | `/checkout/verify` | `phone`, `code`, after `code_needed` |
| GET | `/orders` 🔒 | The customer's orders |
| GET | `/orders/{number}` 🔑 | One order: status, history, courier, payment, downloads |
| POST | `/orders/track` | `order_number`, `phone` (and `code` if asked) for a guest |
| POST | `/orders/{number}/payments` 🔑 | `method`: gives the payment page's `url` |
| POST | `/orders/{number}/payments/manual` 🔑 | `transaction_id`, `sender`, after sending money by hand |
| POST | `/orders/{number}/cancel` 🔑 | `reason` (a key from `order.cancel.reasons`), `details` |
| POST | `/orders/{number}/again` 🔑 | The same items in the cart |
| GET, PUT, DELETE | `/wishlist` · `/wishlist/{product id}` 🔒 | See · add · remove |

`answers` are the owner's own questions, by question id: `{"12": "Rahim", "13": ["Cheese"]}`; for a service also
`{"booking": "<key from booking_times>"}`.

## From cart to order

1. `POST /checkout/quote` whenever the address, coupon or delivery way changes. Show its total.
2. Make a new random `Idempotency-Key` (a UUID) for this order and send:

```http
POST /api/v1/checkout/orders
X-Cart-Token: <cart_token>
Idempotency-Key: 6f0c1c1e-8a52-4a43-9d58-0a5a7c0f9b11

{"name": "Rahim Uddin", "phone": "01XXXXXXXXX", "address": "House 1, Road 1", "district_id": 1, "payment_method": "cod"}
```

   Also possible: `thana_id`, `email`, `note`, `coupon`, `gift`, `gift_message`, `handover`, `time`, `age_confirmed`, `answers`.
3. `201`: the order is placed and the cart is empty.
   No answer (bad connection)? Send **the same request with the same key**. It never orders twice.
4. `409 code_needed`: ask for the SMS code, `POST /checkout/verify`, then send the same order again.
5. `409 pay_online`: let the customer choose one of `payment_methods`, then send it again.

## Paying online

1. When `order.payment.required` is true, `POST /orders/{number}/payments` with one of `order.payment.methods` of kind `page`.
2. Open `payment.url` in an in-app browser. At the end it comes back to the shop's website: an address with `/thank-you`
   (paid) or `/pay?...&result=` (not paid). Close the browser there, or when the customer closes it.
3. **Then ask `GET /orders/{number}`** and trust only `payment.status`. The address in the browser proves nothing: the shop
   confirms every payment directly with the payment company. If it still says `unpaid`, ask again for a minute.

## What the app cannot do (yet)

Google sign-in, changing the mobile number, profile picture, writing reviews and questions, returns and exchanges
(open `order.web_url` for these), ordering at a restaurant table, home page banners, push messages. Nothing from the admin
panel is in this API.

Orders from the app show **Mobile app** in the orders list. They are not sent to Facebook, Google or TikTok: an app has
no consent banner, so the shop cannot know that the customer agreed.
