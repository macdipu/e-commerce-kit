# Bangladeshi courier merchant APIs: research notes

Researched 2026-12-01 for the E-Commerce Kit Laravel e-commerce platform.

**Rules for these notes**
- Only official documentation, courier-published SDKs/plugins, and well-known open-source packages were used.
- Anything that comes only from a third-party package, or that could not be checked against an official source, is marked **UNVERIFIED**.
- No scraping, private dashboard endpoints, or auth bypasses are proposed. Where an open-source package does one of these things, it is flagged **DO NOT USE**.
- Sandbox credentials that couriers publish are not copied here. Point developers at the courier's docs instead.

## Source reliability legend

| Tag | Meaning |
|---|---|
| **OFFICIAL** | Published by the courier: its docs, its Postman collection, or a package or plugin from the courier's own org or account |
| **OFFICIAL (mirror)** | A verbatim copy of the courier's docs, made by a third party because the original is behind a merchant login |
| **COMMUNITY** | A well-known open-source package not made by the courier |
| **UNVERIFIED** | Found only in community code, or contradicted between sources |

---

## Summary matrix

| Capability | Pathao | Steadfast | Carrybee | RedX | Paperfly |
|---|---|---|---|---|---|
| Public or merchant-visible docs | Yes, inside the merchant dashboard | Yes, public Postman collection | Not found publicly | Developer page exists, but it would not load for us | Not found publicly |
| Auth | OAuth2 password grant plus refresh token | `Api-Key` + `Secret-Key` headers | `Client-ID` + `Client-Secret` + `Client-Context` headers (UNVERIFIED) | `API-ACCESS-TOKEN: Bearer <jwt>` | Basic auth + `paperflykey` header (UNVERIFIED) |
| Sandbox | Yes | Not documented | Yes (UNVERIFIED URL) | Yes | Yes (UNVERIFIED URL) |
| Create order | Yes | Yes | Yes (UNVERIFIED) | Yes | Yes (UNVERIFIED) |
| Bulk create | Yes, async with HTTP 202 | Yes, up to 500 per call | Yes (UNVERIFIED) | No (community SDKs loop single calls) | Unknown |
| Track/status | By consignment ID | By consignment ID, invoice or tracking code | By consignment ID (UNVERIFIED) | By tracking ID | Yes (UNVERIFIED) |
| Cancel | UNVERIFIED | No cancel endpoint, only a return request | Yes (UNVERIFIED) | Yes, via a parcel update (UNVERIFIED) | Yes (UNVERIFIED) |
| Price calculation | Yes (`price-plan`) | **No** | Not found | Yes (UNVERIFIED path) | Unknown |
| City/zone/area lookup | Yes | Police stations only (used for pickup requests) | Yes (UNVERIFIED) | Areas (UNVERIFIED path) | Unknown |
| Webhooks | Yes; the shared secret is echoed back | Yes; bearer token | Yes; shared-secret header (UNVERIFIED) | Callback URL (UNVERIFIED) | Unknown |
| Balance | No | Yes | Not found | Not found | Unknown |
| **Official fraud / delivery-history by phone** | **No (UNVERIFIED community endpoint only)** | **YES** (`/fraud_check/score/{phone}`) | **No** | **No** | **No** |

---

## 1. Pathao Courier (merchant API, "aladdin" on the "hermes" host)

### Sources
- Official docs location: Pathao Merchant Dashboard → Developer API, <https://merchant.pathao.com/courier/developer-api>. This page is a login-gated single-page app, so we could not fetch it directly.
- **OFFICIAL (mirror):** a verbatim copy of those docs kept in an open-source SDK, <https://github.com/Sifat07/pathao-merchant-sdk/blob/main/docs/official-pathao-api-documentation.md>. Unless noted otherwise, everything below comes from this mirror.
- COMMUNITY: <https://github.com/codeboxrcodehub/pathao-courier> (Codeboxr, PHP/Laravel), <https://github.com/enuenan/pathao-courier> (Laravel), <https://github.com/saizul/courier-bd-sdk> (TypeScript, multi-courier), <https://github.com/Sifat07/pathao-merchant-sdk> (Node.js/TypeScript).
- Pathao Ltd also publishes a Shopify app, <https://apps.shopify.com/pathao-courier>, which shows that a merchant API integration exists. The app is not API documentation.

### Base URLs
| Env | URL | Source |
|---|---|---|
| Sandbox | `https://courier-api-sandbox.pathao.com` | mirror; Codeboxr `src/Apis/BaseApi.php` |
| Live | `https://api-hermes.pathao.com` | mirror; Codeboxr `BaseApi.php`; enuenan `config/pathao-courier.php` |

Pathao publishes shared sandbox credentials on the developer-API page (mirror, "Sandbox / Test Environment"). Live `client_id` and `client_secret` come from the merchant dashboard's API Credentials section.

### Auth
- OAuth2 **password grant**: `POST /aladdin/api/v1/issue-token` with JSON `client_id, client_secret, grant_type=password, username (merchant email), password` (mirror, "Issue an Access Token").
- **Refresh:** the same endpoint with `grant_type=refresh_token, refresh_token` (mirror, "Refresh an Access Token").
- **Response:** `token_type: Bearer`, `expires_in: 432000` (**5 days**), `access_token`, `refresh_token`. All later calls send `Authorization: Bearer <token>` (mirror).
- **Security note (COMMUNITY):** the issue-token body holds the merchant's dashboard password. Don't log it, and don't follow 307/308 redirects on this call (<https://github.com/Sifat07/pathao-merchant-sdk/issues/13>).

### Endpoints (all prefixed `/aladdin/api/v1`)
| Purpose | Method and path | Notes | Source |
|---|---|---|---|
| Create store | `POST /stores` | `name, contact_name, contact_number, address, city_id, zone_id, area_id`. A new store needs about 1 hour of Pathao approval before it can take orders. | mirror |
| List stores | `GET /stores` | Returns `store_id`, `is_default_store`, `is_active`, and more | mirror |
| Create order | `POST /orders` | Required: `store_id, recipient_name, recipient_phone (11 digits, starts 01), recipient_address (10–220 chars), delivery_type (48 = Normal, 12 = On Demand), item_type (1 = Document, 2 = Parcel), item_quantity, item_weight (0.5–10 kg), amount_to_collect`. Optional: `merchant_order_id, recipient_city/zone/area` (auto-detected from the address if omitted), `special_instruction, item_description`. Returns `consignment_id, order_status, delivery_fee`. | mirror |
| Bulk create | `POST /orders/bulk` | Body `{orders: [...]}`. **Asynchronous**: returns HTTP 202 with no consignment IDs, so the IDs must arrive by webhook. | mirror |
| Order status | `GET /orders/{consignment_id}/info` | Returns `order_status, order_status_slug, updated_at, invoice_id` | mirror |
| Price calculation | `POST /merchant/price-plan` | Takes `store_id, item_type, delivery_type, item_weight, recipient_city, recipient_zone`. Returns `price, discount, cod_enabled, cod_percentage, additional_charge, final_price`. | mirror; Codeboxr `OrderApi.php` |
| Cities | `GET /city-list` | Codeboxr and enuenan call `GET /countries/1/city-list` instead. **UNVERIFIED** which path is current; implement with a fallback. | mirror vs Codeboxr `AreaApi.php` |
| Zones | `GET /cities/{city_id}/zone-list` | | mirror |
| Areas | `GET /zones/{zone_id}/area-list` | Returns `home_delivery_available, pickup_available` | mirror |
| Cancel | `POST /orders/{consignment_id}/cancel` | **UNVERIFIED.** Only in Codeboxr `OrderApi.php`, not in the mirrored official docs. saizul's SDK says cancellation is not supported. | Codeboxr |
| Order activity log | `GET /orders/{cid}/{phone}/activity?archive=0` | **UNVERIFIED** (Codeboxr only) | Codeboxr |
| Balance | — | No balance endpoint is documented | mirror |

### Webhooks
- Set up in the merchant dashboard's Developer API → Webhook integration: you give a callback URL and a secret (see the Blanxer guide, <https://blog.blanxer.com/how-to-set-up-pathao-parcel-in-blanxer>).
- **Handshake:** your endpoint must answer with the response header `X-Pathao-Merchant-Webhook-Integration-Secret: <secret>`, within 10 seconds (Sifat07 README; saizul `src/providers/pathao/mapping.ts`). **UNVERIFIED** against official text.
- **Auth:** an `X-PATHAO-Signature` header that carries the secret verbatim. It is not an HMAC, so treat it as a shared-secret compare and use `hash_equals` (Sifat07 README; saizul). **UNVERIFIED.**
- **Events (Sifat07 README, "All 24 event types from the Pathao dashboard"):**
  - Order lifecycle: `order.created`, `order.updated`, `order.pickup-requested`, `order.assigned-for-pickup`, `order.picked`, `order.pickup-failed`, `order.pickup-cancelled`, `order.at-the-sorting-hub`, `order.in-transit`, `order.received-at-last-mile-hub`, `order.assigned-for-delivery`, `order.delivered`, `order.partial-delivery`, `order.returned`, `order.delivery-failed`, `order.on-hold`.
  - Payments and exchanges: `order.paid`, `order.paid-return`, `order.exchanged`.
  - Returns: `order.return-id-created`, `order.return-in-transit`, `order.returned-to-merchant`.
  - Stores: `store.created`, `store.updated`.
  - Payloads include `consignment_id`, `merchant_order_id`, `updated_at` and `timestamp`.

### Rate limits
Not documented by Pathao. One community SDK measured **60 requests per rolling 60 s**, with HTTP 429 and no `Retry-After` header (Sifat07 README, "Rate limits"). **UNVERIFIED.** Order status is retrievable for about 90 days (same source).

### Fraud / customer success ratio
- **No official endpoint** appears in the mirrored official docs.
- Codeboxr calls `POST /aladdin/api/v1/user/success {phone}` (`OrderApi::successRate`). **UNVERIFIED**: it is not in the official docs.
- enuenan calls `https://merchant.pathao.com/api/v1/user/success`, which is the merchant **web dashboard** host and not the API host (`src/APIBase/PathaoBaseAPI.php`). **DO NOT USE.**
- Separately, `centrex/laravel-courier` calls `https://merchant.pathao.com/api/v1/user/tracking` while spoofing `origin` and `referer` headers (`src/Services/PathaoService.php`). That is a private endpoint. **DO NOT USE.**
- Recommendation: treat Pathao as having no fraud API. If Pathao later documents `/aladdin/api/v1/user/success` in the merchant docs, enable it behind a capability flag.

### Merchant approval
You need a Pathao merchant account, and API credentials are issued in the dashboard. Each new store needs Pathao approval, roughly 1 hour (mirror).

---

## 2. Steadfast Courier (the Packzy portal API)

### Sources
- **OFFICIAL:** Steadfast's Postman collection, <https://documenter.getpostman.com/view/26211192/2sAYJ1mhpk>. This is the link the Steadfast package README calls "official SteadFast API documentation".
- **OFFICIAL:** Steadfast's own Laravel package. GitHub org `steadfast-it`, Packagist vendor `steadfast-courier`, author `SteadFast <it.woop@steadfast.com.bd>`. Repo: <https://github.com/steadfast-it/SteadFast-Laravel-Package>. Packagist: <https://packagist.org/packages/steadfast-courier/steadfast-laravel-package>. We read v2.1, last commit 2026-11-28.
- **OFFICIAL:** Steadfast's WordPress plugin, author "SteadFast Courier LTD", <https://wordpress.org/plugins/steadfast-api/>.

### Base URL and auth
- Base URL: `https://portal.packzy.com/api/v1`. The same base serves live traffic, and **no sandbox is documented** (Postman collection; package `STEADFAST_BASE_URL` default).
- Auth: static headers `Api-Key: <key>` and `Secret-Key: <secret>` on every request. There is no token and so no expiry (Postman collection; package `src/SteadfastCourier.php` around line 597).
- Credentials come from the merchant dashboard or Steadfast support (WordPress plugin page).
- `GET /ping` needs no credentials and works as a health check (package README, "Service check").

### Endpoints
| Purpose | Method and path | Notes | Source |
|---|---|---|---|
| Create order | `POST /create_order` | Required: `invoice` (unique), `recipient_name, recipient_phone, recipient_address, cod_amount`. Optional: `recipient_email, alternative_phone, item_description, note`. Returns `consignment.consignment_id, tracking_code, status` (e.g. `in_review`). | Postman; README |
| Bulk create | `POST /create_order/bulk-order` | Takes a JSON array, **max 500** orders. Returns results per record; a duplicate invoice gives `THIS_INVOICE_ALREADY_EXISTS`. | Postman; README |
| Bulk create (readable errors) | `POST /create_order/bulk-order/extended` | Same as above, but errors come back as readable messages | README |
| Status by consignment ID | `GET /status_by_cid/{id}` | Returns `delivery_status` | Postman |
| Status by invoice | `GET /status_by_invoice/{invoice}` | | README endpoint table |
| Status by tracking code | `GET /status_by_trackingcode/{code}` | | README |
| Status with return status | `GET /status_with_return_status_by_cid/{id}` | | README |
| Tracking history | `GET /trackings_by_invoice/{invoice}` | Returns a list of events | Postman |
| Return request | `POST /create_return_request` | Takes one of `consignment_id`, `invoice` or `tracking_code`, plus `reason` | Postman |
| List return requests | `GET /get_return_requests` | Paginated | Postman |
| Get one return request | `GET /get_return_request/{id}` | | Postman |
| Pickup request | `POST /create_pickup_request` | `address_id, police_station_id, address, contact_number, note, estim_qty` | Postman |
| Balance | `GET /get_balance` | Returns `current_balance` | Postman |
| Payments (payouts) | `GET /payments`, `GET /payments/{id}` | | Postman |
| Parcel states, stats | `GET /parcel_states`, `GET /parcel_states/{state}`, `GET /stats` | | README |
| Location lookup | `GET /police_stations` | District → police station tree, used for pickup requests. Orders need no zone IDs: the address is free text. | Postman |
| **Cancel** | — | **None documented.** Use a return request instead. | Postman; saizul README |
| **Price calculation** | — | **None documented** ("Steadfast has no pricing endpoint", saizul README) | Postman |

**Delivery statuses** (README):
- `in_review`, `pending`, `hold`
- `delivered_approval_pending`, `partial_delivered_approval_pending`, `cancelled_approval_pending`, `unknown_approval_pending`
- `delivered`, `partial_delivered`, `cancelled`, `unknown`, `exceptional`
- Return sub-statuses, e.g. `cancelled_return_received`. Note that "proccessing" is misspelled this way in the API itself.

### Webhooks
- You register a callback URL and a bearer token of your choice with Steadfast. Steadfast then sends `Authorization: Bearer <token>` (README, "Webhooks").
- Payload fields: `consignment_id, invoice, status, cod_amount, updated_at`. Steadfast also calls the webhook when a **return list is accepted** and when a **payout is made** (README). Deliveries can repeat, so handlers must be idempotent.
- The official WordPress plugin also has a token-authenticated webhook route (plugin changelog 1.0.8).
- The exact field that names the event type is **UNVERIFIED**: it is not shown in the official sources we could read.

### Rate limits
- 1,000 requests/minute in general, and 6,000/minute for booking (README).
- Status answers are cached for 60 s (README).
- **Ten 401s in 5 minutes lock the account out with HTTP 429 for 60 minutes**, even with the correct keys (README, "Error handling").
- Saved Postman responses show `X-RateLimit-Limit` headers of 100, 1000 and 2000.

### Fraud check: YES, an official API
- **Current endpoint:** `GET /fraud_check/score/{phone}` with the same `Api-Key` and `Secret-Key` headers. No portal login is needed (README "Fraud check"; `src/SteadfastCourier.php` around line 395).
- **Response fields:** `status, phone, score, level, reasons[], scoring_disabled, doubtful_reports, total_reports, delivery_ratio, cancellation_ratio, return_ratio, volume_band, volume_range, delivered_count, cancelled_count, fraud_categories[]`. `score` and `level` can be `null` when `scoring_disabled: true`, and the raw counts can be `null` too, so rely on the ratios (README example).
- **Legacy endpoint:** `GET /fraud_check/{phone}` is in the official Postman collection. Its example response shows total parcels (24), delivered (9), cancelled (15) and fraud reports. **Steadfast retired it on 27 September 2026.** It still answers, but every count is now 0, so every customer looks clean. Do not use it (README warning; package deprecation in `SteadfastCourier.php` around line 379).
- **Quota:** fraud lookups have their own quota, separate from the request rate limit. On the account the package was tested with it was **18 searches** (the period is not stated). Past the quota you get HTTP 429: `{"error":"Rate limit exceeded. You have reached your maximum allowed searches.","limit":18,"current":18}`. Cache results per phone number (README).
- **Requirements:** a Steadfast merchant account with API keys. The official sources mention no extra approval. The quota likely varies by account (**UNVERIFIED**).
- **DO NOT USE** community packages that run "fraud check" by logging into the Steadfast merchant panel with an email and password, such as `sabitahmad/laravel-steadfast` or `steadfast-fraud` on npm. That is scraping a private session. Use the official API endpoint above.

---

## 3. Carrybee

> **Update 2026-12-06:** the owner supplied Carrybee's official "Developers' API v2.0" guide. The driver
> (`CarrybeeCourier`) follows it: headers Client-ID / Client-Secret / Client-Context; production
> `https://developers.carrybee.com`, sandbox `https://sandbox.carrybee.com`; `/api/v2/orders`, `/orders/{id}/details`,
> `/orders/{id}/cancel`, `/stores`; weight in grams, amount in taka; webhook secret in
> `X-CB-Webhook-Integration-Header`, answered with 202 and the same header. The notes below are the older research.

### Sources
- Website <https://carrybee.com>, which links only to the merchant panel (<https://merchant.carrybee.com>) and the merchant apps. No public developer docs were found.
- Carrybee publishes a Shopify app: <https://apps.shopify.com/carrybee>.
- Setup guide from a third-party integrator (Neo COD Form): <https://theneoapps.com/docs/neo-cod-form-upsell/guides/courier-integration/carrybee/>.
- COMMUNITY: a WooCommerce plugin, <https://github.com/Royal-Technologies/royal-carrybee> (`includes/class-carrybee-api.php`, `includes/class-carrybee-webhook.php`).
- `https://developers.carrybee.com/` returned HTTP 400 to a plain GET, so its docs could not be read.

### What we know, all **UNVERIFIED** unless stated
- **Credentials:** Client ID, Client Secret and Client Context. They live in the merchant panel under store name → API Integration → API Credentials, with separate Production and Sandbox boxes (Neo guide). The guide does not describe any approval step.
- **Auth:** static request headers `Client-ID`, `Client-Secret` and `Client-Context`, so there is no token lifetime (Royal plugin).
- **Base URLs:** production `https://developers.carrybee.com`, sandbox `https://stage-sandbox.carrybee.com` (Royal plugin).
- **Endpoints** (Royal plugin):

  | Purpose | Method and path |
  |---|---|
  | Cities | `GET /api/v2/cities` |
  | Zones | `GET /api/v2/cities/{city}/zones` |
  | Areas | `GET /api/v2/cities/{city}/zones/{zone}/areas` |
  | Area search | `GET /api/v2/area-suggestion?search=` |
  | Address parsing | `POST /api/v2/address-details` |
  | Stores | `GET /api/v2/stores`, `POST /api/v2/stores` |
  | Create order | `POST /api/v2/orders` |
  | Bulk create | `POST /api/v2/orders-bulk` with `{orders: [...]}` |
  | Order details | `GET /api/v2/orders/{cid}/details` |
  | Cancel | `POST /api/v2/orders/{cid}/cancel` with `{cancellation_reason}` |

- **Not found:** price calculation, balance, and fraud check.
- **Webhooks:**
  - Set up in the merchant panel → Webhook Integration. You enter a URL and a secret, choose events, and can toggle "Try Sandbox". Carrybee sends a test request when you save (Neo guide).
  - The secret arrives in an `X-Carrybee-Webhook-Signature` header and is compared verbatim (Royal plugin).
  - Event names look like Pathao's: `order.picked`, `order.in-transit`, `order.assigned-for-delivery`, `order.at-the-sorting-hub`, `order.received-at-last-mile-hub`, `order.delivered`, and others. Payloads carry `consignment_id`, `merchant_order_id`, `collected_amount`, `reason` and `attempt` (Royal plugin).
- **Rate limits:** not found.
- **Action:** ask Carrybee for the official API docs before building this adapter. Ship it as "experimental".

---

## 4. RedX (brief)

- Developer page: <https://redx.com.bd/developer-api/>. It did not render for our fetcher, so it was **not verified directly**.
- An OpenAPI profile mirrored on APIs.io lists base `https://openapi.redx.com.bd/v1.0.0-beta` and endpoints `POST /parcel`, `GET /parcel/track/{trackingId}` and `GET /parcel/info/{trackingId}` (<https://apis.io/apis/shopup/shopup-parcels-api/>). That profile is not hosted by RedX.
- **Auth:** header `API-ACCESS-TOKEN: Bearer <jwt>`, a long-lived token issued from the merchant panel (APIs.io spec summary; saizul `src/providers/redx/mapping.ts`).
- **Sandbox:** `https://sandbox.redx.com.bd/v1.0.0-beta` (saizul; `centrex/laravel-courier` `config/config.php`).
- **More endpoints, COMMUNITY and UNVERIFIED** (saizul; centrex):

  | Purpose | Method and path |
  |---|---|
  | Areas | `GET /areas` (by post code or district) |
  | Charge calculator | `GET /charge/charge_calculator` |
  | Pickup stores | `GET /pickup/stores` |
  | Cancel | `PATCH /parcels` with `{entity_type, entity_id, update_details: {property_name: "status", new_value: "cancelled", reason}}` |

- **Webhooks:** you register a callback URL. RedX does not sign callbacks, so put your own token in the URL query or a header (saizul README). **UNVERIFIED.**
- **Fraud/history API:** none found.

## 5. Paperfly (brief)

- No public official docs were found.
- COMMUNITY (Codeboxr, last commit Oct 2022, <https://github.com/codeboxrcodehub/paperfly-courier>) uses:
  - Sandbox `https://sandbox.paperfly-bd.com`, live `https://api.paperfly.com.bd`.
  - Auth: HTTP Basic plus a `paperflykey` header.
  - Endpoints: `POST OrderPlacement`, `POST API-Order-Tracking`, `POST api/v1/invoice-details/`, `POST api/v1/cancel-order/`.
- All of this is **UNVERIFIED**, and credentials are issued by Paperfly on request.
- A Dart package on pub.dev claims to be official, but we could not verify that (<https://pub.dev/packages/paperfly_courier>).
- **Fraud/history API:** none found.

---

## Which couriers have an official fraud / delivery-history API?

| Courier | Official API? | Detail |
|---|---|---|
| **Steadfast** | **Yes** | `GET /fraud_check/score/{phone}` with `Api-Key` + `Secret-Key`. Has a small per-account search quota (18 on the tested account). The old `/fraud_check/{phone}` was retired on 2026-09-27 and now returns zeros. |
| Pathao | No | `aladdin/api/v1/user/success` exists only in community code and is UNVERIFIED. Variants that use the `merchant.pathao.com` dashboard host are private: DO NOT USE. |
| Carrybee, RedX, Paperfly | No | Nothing found |

A cross-courier "delivery success ratio" therefore cannot come from official APIs alone. Combine:
- the Steadfast score;
- **our own order history** per phone number, collected from webhook outcomes on every courier.

---

## Implications for our `CourierProvider` interface

Design points that follow from the findings:

1. **Auth differs by courier.**
   - Pathao needs OAuth with a cached token (5-day expiry), refreshed via `refresh_token`, and it holds the merchant's password.
   - Steadfast and Carrybee use static headers. RedX uses a static bearer token.
   - So: one credentials DTO per driver, encrypted at rest, and a token cache per store/tenant.
2. **Capabilities vary.** Price quotes, cancellation, balance, bulk booking, location lookup and fraud check are each missing for at least one courier. Expose a `capabilities()` set, and throw `UnsupportedCapability` rather than faking a result.
3. **Bulk booking is async on Pathao.** It returns HTTP 202 with no IDs. On Steadfast it is synchronous, with 500 orders max. The interface must allow a "booking accepted, IDs pending" outcome that a webhook resolves later.
4. **Locations.**
   - Pathao (and Carrybee) need city/zone/area IDs. Pathao can auto-detect them from the address.
   - Steadfast takes a free-text address.
   - Keep a per-courier location map in the database, plus an optional `resolveAddress()`.
5. **Webhooks are shared-secret, not HMAC.** Pathao and Carrybee compare a header value; Steadfast sends a bearer token. Pathao also needs a response header echoed back during the handshake. So: `verifyWebhook()` plus `webhookAcknowledgement()`, using `hash_equals`, idempotent processing, and a quick 2xx response.
6. **Statuses** must map onto one internal enum (pending, picked, in_transit, out_for_delivery, delivered, partial, returned, cancelled, on_hold, unknown), and the raw status must be kept.
7. **Fraud** is a separate, optional, quota-limited capability.
   - Cache results per phone number (for example, 24 h).
   - Never block checkout on it.
   - Merge it with internal history into one `CustomerRiskReport`.
8. **Rate limits.**
   - Pathao: roughly 60/min, measured and not documented.
   - Steadfast: 1,000/min, plus a 60-minute lockout after ten 401s in 5 minutes.
   - So: a per-driver rate limiter (Laravel `RateLimiter`), queued booking jobs, and a circuit breaker that stops retrying on auth errors.

### Proposed PHP interface

```php
<?php

namespace App\Shipping\Contracts;

use App\Shipping\Data\{
    CourierCapability, CredentialsTestResult, Shipment, ShipmentRequest, BulkBookingResult,
    TrackingResult, CancelResult, PriceQuoteRequest, PriceQuote, City, Zone, Area,
    PickupStore, Balance, WebhookEvent, CustomerRiskReport, AddressResolution
};
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Response;

interface CourierProvider
{
    /** Stable driver key: 'pathao', 'steadfast', 'carrybee', 'redx', 'paperfly'. */
    public function key(): string;

    /** @return list<CourierCapability> e.g. BULK_BOOKING, CANCEL, PRICE_QUOTE, LOCATIONS, BALANCE, FRAUD_CHECK, WEBHOOKS, RETURN_REQUEST */
    public function capabilities(): array;

    public function supports(CourierCapability $capability): bool;

    /** Validate credentials cheaply (Pathao: issue-token; Steadfast: get_balance; never repeatedly on 401). */
    public function testCredentials(): CredentialsTestResult;

    // --- Booking -------------------------------------------------------
    public function createShipment(ShipmentRequest $request): Shipment;

    /**
     * Chunked by the driver (Steadfast 500). May return pending items without
     * consignment IDs (Pathao bulk is async, HTTP 202). Webhooks fill them in later.
     */
    public function createShipments(array $requests): BulkBookingResult;

    // --- Tracking ------------------------------------------------------
    /** Lookup by consignment ID (all couriers). */
    public function track(string $consignmentId): TrackingResult;

    /** Lookup by our invoice/merchant order ID where supported (Steadfast). Null if unsupported. */
    public function trackByReference(string $merchantReference): ?TrackingResult;

    // --- Changes -------------------------------------------------------
    /** Throws UnsupportedCapability on Steadfast (use requestReturn()). */
    public function cancel(string $consignmentId, ?string $reason = null): CancelResult;

    /** Steadfast create_return_request; unsupported elsewhere. */
    public function requestReturn(string $consignmentId, string $reason): CancelResult;

    // --- Pricing -------------------------------------------------------
    /** Pathao price-plan, RedX charge calculator; unsupported on Steadfast. */
    public function quote(PriceQuoteRequest $request): PriceQuote;

    // --- Locations -----------------------------------------------------
    /** @return list<City> */
    public function cities(): array;
    /** @return list<Zone> */
    public function zones(string|int $cityId): array;
    /** @return list<Area> */
    public function areas(string|int $zoneId, string|int|null $cityId = null): array;
    /** Optional free-text address → courier IDs (Carrybee address-details; Pathao auto-detect). */
    public function resolveAddress(string $address): ?AddressResolution;

    // --- Pickup stores -------------------------------------------------
    /** @return list<PickupStore> (Pathao/Carrybee stores, RedX pickup stores). */
    public function pickupStores(): array;
    public function createPickupStore(array $data): PickupStore;

    // --- Account -------------------------------------------------------
    /** Steadfast get_balance; null when unsupported. */
    public function balance(): ?Balance;

    // --- Webhooks ------------------------------------------------------
    /** Constant-time check of the courier's shared secret / bearer token. */
    public function verifyWebhook(ServerRequestInterface $request): bool;

    /** Parse into normalized events (status mapped to our enum, raw payload kept). */
    /** @return list<WebhookEvent> */
    public function parseWebhook(ServerRequestInterface $request): array;

    /** Build the 2xx reply, including Pathao's X-Pathao-Merchant-Webhook-Integration-Secret echo. */
    public function webhookAcknowledgement(): Response;

    // --- Risk ----------------------------------------------------------
    /**
     * Official delivery-history / fraud lookup for a BD mobile number.
     * Only Steadfast (/fraud_check/score/{phone}) today. Quota-limited: callers must cache.
     * Returns null when unsupported. Must never scrape a merchant panel.
     */
    public function customerRisk(string $phone): ?CustomerRiskReport;
}
```

Supporting decisions:
- Use a `CourierManager` (Laravel `Manager`) that resolves drivers per store from encrypted settings.
- Add a `ShipmentStatus` enum with a `fromProvider(string $courier, string $raw)` mapper.
- Add a `CustomerRiskService` that merges each driver's `customerRisk()` result with internal order outcomes per phone number. Cache the result, and show it to the merchant as advisory information only.
- Pathao's `/aladdin/api/v1/user/success` stays disabled until Pathao documents it officially.
