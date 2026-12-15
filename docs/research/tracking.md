# Research: advertising and analytics tracking

Researched 2026-12-01 for an open-source Laravel e-commerce platform for Bangladesh (currency `BDT`).
Sources are official vendor docs unless marked otherwise. Anything not confirmed in an official source is marked **UNVERIFIED**.

---

## 0. Decisions (TL;DR)

1. **Default: run the browser pixels and our own server-side dispatch, joined by a shared `event_id`.** Browser: `fbq`, `ttq`, `gtag`. Server: Laravel queued jobs that call Meta CAPI, TikTok Events API and GA4 Measurement Protocol.
2. **The server generates the `event_id`.** It renders it into the page or returns it in the AJAX response, so the browser and the server send the same value. For purchases the id is deterministic: `purchase.{order_number}`.
3. **Meta and TikTok get both channels, deduplicated by `event_name` + `event_id` within 48 h.** GA4 does **not** deduplicate browser and MP hits, so we pick **one channel per GA4 event**. `purchase` and `refund` go server-side through MP (reliable with COD and confirmed payments). Everything else goes through browser `gtag`.
4. **Phone normalisation:** one helper turns any BD input (`017…`, `+88017…`, `88017…`, `8801…`) into `8801XXXXXXXXX`.
   - Meta: SHA-256 of `8801XXXXXXXXX` (no `+`).
   - Google Enhanced Conversions: `+8801XXXXXXXXX` (E.164 with `+`), hashed or raw.
   - TikTok: E.164 then SHA-256 (exact `+` handling is **UNVERIFIED**).
5. **Zaraz is an optional alternative driver, not the default.** It needs Cloudflare in front of the site and skips Clarity. Its Meta and TikTok tools are server-only (no browser pixel). Its free tier is 1,000,000 events/month per account; beyond that you need Zaraz Paid at $5 per extra million. Over the limit without Paid, Zaraz turns off until the next cycle.
6. **For a 1 GB RAM VPS:** use the `database` queue driver (or Redis if already present) and one `queue:work` process under supervisor with `--memory=128`. Keep a `tracking_events` outbox table and batch requests (Meta ≤1000 events/request, GA4 ≤25 events/request). Retry with backoff only within each platform's back-dating window (Meta 7 days, GA4 72 h).
7. **Every server event carries consent state.** Consent banner choices are stored per session and checked before both the browser pixel and the server job fire.

---

## 1. Meta Pixel and Meta Conversions API (CAPI)

### Endpoint and version
- `POST https://graph.facebook.com/{API_VERSION}/{PIXEL_ID}/events?access_token={TOKEN}`
- **Latest Graph API version: `v27.0`, introduced 2026-11-04.** v26.0 came out on 2026-07-29 and v25.0 is available until 2028-07-29.
- Store the version in config (`META_GRAPH_VERSION=v27.0`) and bump it once a year. Each version is supported for about 2 years.
- Sources: https://developers.facebook.com/docs/graph-api/changelog, https://developers.facebook.com/docs/marketing-api/conversions-api/using-the-api

### Request body
```json
{
  "data": [{
    "event_name": "Purchase",
    "event_time": 1764975551,
    "event_id": "purchase.HS-100234",
    "event_source_url": "https://shop.example.com/checkout/thank-you",
    "action_source": "website",
    "user_data": {
      "em": ["<sha256>"], "ph": ["<sha256 of 8801712345678>"],
      "fn": ["<sha256>"], "ln": ["<sha256>"], "ct": ["<sha256 of dhaka>"],
      "country": ["<sha256 of bd>"], "external_id": ["<sha256 of customer id>"],
      "client_ip_address": "203.0.113.5", "client_user_agent": "Mozilla/5.0 ...",
      "fbp": "fb.1.1700000000000.1234567890", "fbc": "fb.1.1700000000000.IwAR..."
    },
    "custom_data": { "currency": "BDT", "value": 2450.00,
      "content_ids": ["SKU-1"], "content_type": "product", "num_items": 1, "order_id": "HS-100234" }
  }],
  "test_event_code": "TEST12345"
}
```

### Required parameters
Source: https://developers.facebook.com/docs/marketing-api/conversions-api/parameters/server-event

| Param | Notes |
|---|---|
| `event_name` | Standard or custom name. Also used for deduplication. |
| `event_time` | Unix seconds (GMT). Can be up to **7 days** in the past. **If any event in the batch is older than 7 days, the whole request fails.** |
| `user_data` | Object of customer information parameters. |
| `action_source` | Allowed values: `email`, `website`, `app`, `phone_call`, `chat`, `physical_store`, `system_generated`, `business_messaging`, `other`. We use `website`. Phone or WhatsApp orders entered by an admin could use `phone_call` or `chat`. |
| `event_source_url` | Listed as optional, but "required for website events shared using the Conversions API". |
| `client_user_agent` | Required for website events (customer-information page). Never hash it. |

- **Batch limit:** up to 1,000 events per request. Meta recommends sending events as they occur, ideally within an hour.
- **`data_processing_options`:** `["LDU"]` is for US state privacy law. Not needed for BD; send it empty or omit it.

### `user_data` hashing rules (SHA-256, lowercase hex)
Source: https://developers.facebook.com/docs/marketing-api/conversions-api/parameters/customer-information-parameters

| Key | Normalise before hashing |
|---|---|
| `em` | Trim, then lowercase. |
| `ph` | Strip symbols, letters and leading zeros. **Must include the country code** ("even if all your customers are in one country"). For BD: `01712-345678` → `8801712345678`, then SHA-256. No `+`. |
| `fn`, `ln` | Lowercase, no punctuation, UTF-8. Bangla names are allowed as UTF-8, but Roman a–z is preferred where possible. |
| `ct` | Lowercase, no spaces or punctuation (`dhaka`, `chattogram`). |
| `st` | Non-US: lowercase, no spaces or punctuation. |
| `zp` | Lowercase, no spaces or dashes (BD postcode, e.g. `1207`). |
| `country` | ISO-3166 alpha-2 lowercase: `bd`. Meta says always send it. |
| `external_id` | Hashing recommended. Use our customer id, and send the same value from the browser (`fbq('init', id, {external_id})`). |
| **Do not hash** | `client_ip_address`, `client_user_agent`, `fbc`, `fbp` |

### `fbp` / `fbc`
- `_fbp` cookie format: `fb.{subdomain_index}.{creation_time_ms}.{random}`. The browser pixel sets it. The server reads it from the request cookie.
- `_fbc` cookie format: `fb.{subdomain_index}.{creation_time_ms}.{fbclid}`. If `_fbc` is missing but the landing URL has `?fbclid=`, the server can build it as `fb.1.{now_ms}.{fbclid}`.
- **Implementation:** capture `fbclid` and `ttclid` in middleware on first landing and persist them in the session and on the order. A COD order confirmed later by an admin can then still carry `fbc` and `fbp`.

### Deduplication (browser and server)
Source: https://developers.facebook.com/docs/marketing-api/conversions-api/deduplicate-pixel-and-server-events

- The pixel's `eventID` must equal the CAPI `event_id`, **and** the pixel's event name must equal `event_name`. Pixel call: `fbq('track', 'Purchase', {...}, {eventID: 'purchase.HS-100234'})`.
- **Window:** 48 h from the first received event. Later duplicates are discarded. When the copies are equivalent, Meta "generally prefer[s] the event that is received first".
- **Alternative (weaker):** same `event_name` plus `fbp` and/or `external_id` on both sides. This only works when the browser event arrives first, and it does not deduplicate within one source.

### `test_event_code`
- Get it from Events Manager → Data Sources → Pixel → **Test Events**. Send it as a top-level field next to `data`, and **remove it in production**. In our app it is an admin setting that applies only when "test mode" is on.

---

## 2. GA4 Measurement Protocol (MP)

Sources:
- https://developers.google.com/analytics/devguides/collection/protocol/ga4/sending-events
- https://developers.google.com/analytics/devguides/collection/protocol/ga4/reference
- https://developers.google.com/analytics/devguides/collection/protocol/ga4/validating-events

### Endpoint and auth
- `POST https://www.google-analytics.com/mp/collect?measurement_id=G-XXXX&api_secret=SECRET`. The EU host is `region1.google-analytics.com`.
- Create `api_secret` in GA Admin → Data Streams → stream → Measurement Protocol API secrets. Keep it server-side only.
- **Validation server:** `https://www.google-analytics.com/debug/mp/collect`. It does **not** validate `api_secret`, its events don't appear in reports, and it reports errors only in `validationMessages`. Production `/mp/collect` returns 2xx even for malformed events.

### Body fields

| Field | Notes |
|---|---|
| `client_id` | Required (web). Must match the gtag-generated id: parse the `_ga` cookie `GA1.1.<random>.<timestamp>` → `<random>.<timestamp>`. |
| `user_id` | Optional: our customer id. |
| `timestamp_micros` | Backdate up to **72 h**. Older timestamps are clamped (`RELAXED`) or rejected (`ENFORCE_RECOMMENDATIONS`). |
| `consent` | `{ad_user_data: GRANTED/DENIED, ad_personalization: GRANTED/DENIED}` |
| `user_data` | User-provided data (hashed email/phone), for Google Ads matching. |
| `user_location` / `ip_override` | Geo. `user_location` wins over `ip_override`. |
| `device` | Category, language, browser and similar. |
| `events[]` | Max **25 events/request**, 25 params/event, event names ≤40 chars, body <130 kB. |

- **Session attribution:** include `session_id` (from the `_ga_<container>` cookie) and `engagement_time_msec` in event params. Otherwise MP events show up as unattributed or "(not set)" sessions.
- **Reserved event names** (cannot send): `session_start`, `first_visit`, `user_engagement`, `error`, `ad_*`, `app_*`, `firebase_*`, and others.

### Ecommerce event schemas (required = R)
Sources:
- https://developers.google.com/analytics/devguides/collection/ga4/reference/events
- https://developers.google.com/analytics/devguides/collection/ga4/ecommerce

| Event | Params |
|---|---|
| `view_item` | `currency` (R if value), `value`, `items` (R) |
| `add_to_cart` | `currency`, `value`, `items` (R) |
| `begin_checkout` | `currency`, `value`, `coupon`, `items` (R) |
| `add_payment_info` | `currency` (R*), `value` (R*), `items` (R), `payment_type` (optional; we send `cod`, `bkash`, `nagad`, `card`), `coupon` |
| `purchase` | `transaction_id` (R), `currency` (R*), `value` (R*), `items` (R), `tax`, `shipping`, `coupon`, `customer_type` |
| `refund` | `transaction_id` (R), `currency` (R*), `value` (R*), `items` (for item-level refunds), `coupon`, `shipping`, `tax` |
| `search` | `search_term` (R) |

- R* means `currency` is required whenever `value` is set. `value` = Σ(price × qty), excluding shipping and tax.
- **Items:** each needs `item_id` **or** `item_name` (send both). Optional fields: `price`, `quantity` (default 1), `item_brand`, `item_category`…`item_category5`, `item_variant`, `discount`, `coupon`, `index`, `item_list_id`/`item_list_name`, `affiliation`, `location_id`. Up to 200 items per event and 27 custom item params.
- **Currency:** `BDT` (ISO 4217). Send `value` as a number, not a string.

### Deduplication considerations
- **GA4 has no `event_id` deduplication between gtag and MP.** If both channels send `purchase`, it is counted twice.
- The docs say `transaction_id` "helps avoid duplicate events for a purchase". The exact behaviour (window, cross-channel) is **UNVERIFIED** in the docs, so don't rely on it.
- **Decision:**
  - Send `purchase` and `refund` **only** via MP from the order-placed or order-confirmed job.
  - The thank-you page must **not** fire gtag `purchase`.
  - All funnel events (`view_item`, `add_to_cart`, `begin_checkout`, `add_payment_info`, `search`) go through browser gtag only.

---

## 3. Google Ads conversion tracking (gtag) and Enhanced Conversions; GTM dataLayer

### Conversion tag
- Load gtag with `AW-XXXXXXXXX`. Fire `gtag('event', 'conversion', {send_to: 'AW-XXXXXXXXX/LABEL', value: 2450, currency: 'BDT', transaction_id: 'HS-100234'})` on the thank-you page.
- The `send_to` format `AW-ID/Label` is also how Zaraz takes the ID and label (Zaraz FAQ).
- `transaction_id` on Google Ads conversions is used for deduplication. This is standard Google Ads behaviour, but **UNVERIFIED** in the page fetched here.

### Enhanced Conversions for web (gtag)
Source: https://support.google.com/google-ads/answer/13258081

- Turn it on in Google Ads → Goals → Settings → Enhanced conversions, accept the customer data terms, and pick the method "Google tag".
- Code snippet, before the conversion event:
  ```js
  gtag('set', 'user_data', {
    email: 'user@example.com',
    phone_number: '+8801712345678',
    address: { first_name, last_name, street, city, region, postal_code, country: 'BD' }
  });
  ```
- **Phone must be E.164 with a leading `+`** (11–15 digits). This **differs from Meta**.
- All values must be strings. Omit fields you don't collect.
- **Minimum data:** an email (preferred), **or** a full address (name, postcode, country), **or** a phone **plus** an email or the name and address. **Phone alone is not enough.** This matters in BD, where many customers give only a phone number.
- You can send raw values (Google normalises and hashes them) or hex SHA-256 pre-hashed values. Arrays of up to 3 emails or phones are allowed.
- **Consent:** Consent Mode `ad_storage` / `ad_user_data` must be `granted` where consent applies.
- **Verify** with a request to `googleadservices.com/pagead/conversion/` containing `em=tv.1~em…`. Diagnostics appear after about 72 h.
- **Server-side Google Ads** (offline conversion import / Data Manager API) is out of scope for v1. **UNVERIFIED** whether a simpler API path exists for small advertisers.

### GTM dataLayer ecommerce format (optional GTM mode)
- Same GA4 event names and item schema. Push one object per event:
  ```js
  dataLayer.push({ ecommerce: null });  // clear previous ecommerce object
  dataLayer.push({ event: 'add_to_cart', ecommerce: { currency: 'BDT', value: 1200, items: [{ item_id: 'SKU-1', item_name: '…', price: 1200, quantity: 1 }] } });
  ```
- The `ecommerce: null` clearing step is Google's long-standing GTM guidance. The general dataLayer page (https://developers.google.com/tag-platform/tag-manager/datalayer) confirms that re-pushing a key overwrites it, but the exact ecommerce example was **not** on the pages fetched here (**UNVERIFIED** wording).
- **Recommendation:** ship native gtag/fbq/ttq snippets by default. Also always push GA4-schema events to `window.dataLayer` (with `event_id` included), so merchants who prefer GTM can wire their own tags without code changes.

---

## 4. TikTok Pixel and TikTok Events API 2.0

### Endpoint and auth
- `POST https://business-api.tiktok.com/open_api/v1.3/event/track/`
- Header: `Access-Token: <token>`, `Content-Type: application/json`.
- Body:
  ```json
  { "event_source": "web", "event_source_id": "<PIXEL_CODE>", "test_event_code": "TEST123",
    "data": [{ "event": "Purchase", "event_time": 1764975551, "event_id": "purchase.HS-100234",
      "user": { "email": "<sha256>", "phone": "<sha256>", "external_id": "<sha256>", "ttp": "<_ttp cookie>", "ttclid": "<ttclid>", "ip": "...", "user_agent": "..." },
      "page": { "url": "https://..." },
      "properties": { "currency": "BDT", "value": 2450, "content_type": "product", "contents": [{ "content_id": "SKU-1", "quantity": 1, "price": 2450 }] } }] }
  ```
- **Evidence:** TikTok's developer portal is JavaScript-rendered and could not be fetched. The endpoint, `Access-Token` header, `event_source`/`event_source_id`/`test_event_code`/`data[]` structure and field names above come from Cloudflare's open-source TikTok Managed Component (https://github.com/managed-components/tiktok, `src/index.ts`, `src/track.ts`). Tealium's connector docs agree. Treat the exact field names inside `user`/`page`/`properties` as **UNVERIFIED** against TikTok's own portal: https://business-api.tiktok.com/portal/docs?id=1771100865818625
- Generate the access token in Events Manager → pixel settings ("Generate Access Token"). Official help: https://ads.tiktok.com/help/article/getting-started-events-api
- **Hashing:** email lowercased then SHA-256; phone in E.164 then SHA-256; `external_id` SHA-256; `ttp`/`ttclid`/`ip`/`user_agent` not hashed. Whether the phone keeps the `+` before hashing is **UNVERIFIED**.
- **Batch size:** **UNVERIFIED**. A third party (Zeotap) says 50 events per call. Send one event per call, or small batches, until confirmed.

### Event names
Source: https://ads.tiktok.com/help/article?aid=10028

- **The current standard event list:** `ViewContent`, `AddToCart`, `AddToWishlist`, `InitiateCheckout`, `AddPaymentInfo`, **`Purchase`**, `Search`, `CompleteRegistration`, `Contact`, `Subscribe`, `SubmitForm`, and others. Names are case-sensitive.
- **`CompletePayment` and `PlaceAnOrder` are not on the current list.** They appear in older partner guides and in Cloudflare's TikTok component, which still maps `Order Completed → CompletePayment`. Their current status is **UNVERIFIED** (deprecated or still accepted).
- **Decision:** send `Purchase` for completed orders, and keep the event name configurable in admin.

### Deduplication
Source: https://ads.tiktok.com/help/article/event-deduplication

- Send the same `event_id` (and the same `event` name) from the Pixel (`ttq.track('Purchase', {...}, {event_id: '…'})`) and the Events API.
- **Pixel and Events API overlap:** identical `event` + `event_id` arriving **after 5 minutes and within 48 h** of the first event are merged.
- **Same-channel duplicates:** deduplicated within 48 h.
- **`_ttp` cookie fallback** when `event_id` is missing: reported by TikTok search snippets but not on the fetched page, so **UNVERIFIED**.
- Use order numbers as ids.

---

## 5. Microsoft Clarity

Source: https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-api

- Session recordings and heatmaps, loaded as a browser script with the project ID. The client API has no cost and no key other than the project ID.
- **Client API:**
  - `clarity('set', key, value)` for custom tags (e.g. `payment_method`).
  - `clarity('identify', customId, sessionId?, pageId?, friendlyName?)`
  - `clarity('event', 'name')`
  - `clarity('upgrade', reason)` to prioritise recording
  - `clarity('consent')` for the cookie-consent signal
- **Limits:** up to 100,000 recordings per project per day, sampled above that. **Must not be used on sites targeting users under 18.**
- Inputs, numbers and emails are masked by default. Use `data-clarity-mask="true"` on the checkout address and phone fields as well.
- Browser-only. There is no server API to send events, and **Zaraz has no Clarity tool** (not on Zaraz's supported list). It needs a plain script include.
- **Pricing:** Clarity is marketed as free. That rests on the client-API page ("no cost for using Clarity client APIs") plus general product knowledge; the full product terms were not fetched (**UNVERIFIED**).

---

## 6. Cloudflare Zaraz

### What it is
- A Cloudflare tag manager that loads third-party tools "server-side" at Cloudflare's edge.
- A small `zaraz` script runs in the browser and forwards events to Cloudflare. Native tools ("Managed Components") then make their requests from Cloudflare's edge Workers instead of loading vendor JS.
- Sources: https://developers.cloudflare.com/zaraz/, https://developers.cloudflare.com/zaraz/faq/

### Supported tools (relevant)
Source: https://developers.cloudflare.com/zaraz/reference/supported-tools/

- **Supported:**
  - **Facebook Pixel**
  - **Google Analytics 4**
  - **Google Ads**
  - Google Conversion Linker
  - **TikTok**
  - Bing
  - Pinterest / Pinterest CAPI
  - Snapchat, LinkedIn, Reddit, Twitter
  - Custom HTML / Custom Image / HTTP Request
- **Not supported: Microsoft Clarity.** You could load it via Custom HTML, but that runs in the browser and loses the Zaraz benefit.
- **Meta tool = CAPI only.** The open-source Facebook component posts to `https://graph.facebook.com/v21.0/{pixel}/events` with the access token.
  - It hashes `em/ph/fn/ln/ct/country/external_id`, manages `_fbp` / `_fbc` (from `fbclid`) itself, and sets `action_source: 'website'`.
  - It accepts an incoming `event_id`, or else generates one, and supports `test_event_code`.
  - It is **pinned to Graph v21.0 in the public repo** at time of check (changelog: "Facebook Component update to version 21", 2024-11-12). Cloudflare's deployed version may differ (**UNVERIFIED**).
  - Source: https://github.com/managed-components/facebook-pixel
- **TikTok tool = Events API only** (`business-api.tiktok.com/open_api/v1.3/event/track/` with the `Access-Token` header). It tracks `ttclid`, and maps `Order Completed → CompletePayment` (the legacy name, see §4). Source: https://github.com/managed-components/tiktok
- In other words, with Zaraz you get **server-side events without the browser pixel**, so there is no browser/server pair to deduplicate. Matching relies on IP, UA, cookies and hashed user data that you pass in.

### Browser APIs
- **`zaraz.track(eventName, props)`:** async, flat props object. You map it to tools in the dashboard via Triggers and Actions (`{{ client.key }}`). Source: https://developers.cloudflare.com/zaraz/web-api/track/
- **`zaraz.ecommerce(eventName, params)`:** async. Source: https://developers.cloudflare.com/zaraz/web-api/ecommerce/
  - **Events:** `Product List Viewed`, `Products Searched`, `Product Clicked`, `Product Added`, `Product Added to Wishlist`, `Product Removed`, `Product Viewed`, `Cart Viewed`, `Checkout Started`, `Checkout Step Viewed`, `Checkout Step Completed`, `Payment Info Entered`, `Order Completed`, `Order Updated`, `Order Refunded`, `Order Cancelled`, `Clicked Promotion`, `Viewed Promotion`, `Shipping Info Entered`.
  - **Params:** `order_id`, `total`, `revenue`, `shipping`, `tax`, `discount`, `coupon`, `currency`, `value`, `query`, `payment_type`, and `products[]` with `product_id`, `sku`, `name`, `brand`, `category`, `variant`, `price`, `quantity`, `position`.
  - **Ecommerce-capable tools:** GA (UA), **GA4**, Bing, **Facebook Pixel**, Amplitude, Pinterest CAPI, **TikTok**, Branch. **Google Ads is *not* in the ecommerce-supported list**, so it needs manual Triggers and Actions.

### HTTP Events API (server to Zaraz)
Source: https://developers.cloudflare.com/zaraz/http-events-api/

- It is disabled until you set an endpoint path in the dashboard (Settings → Endpoints, e.g. `https://example.com/zaraz/api`).
- Send `POST` with JSON `{events: [{client: {__zarazTrack: 'Order Completed', __zarazEcommerce: true, ...props}, system: {cookies, ip, userAgent, page url ...}}]}`.
- The response contains per-event results (`fetch`, `execute`, `return`, `cookies`). Cloudflare says "some tools may need [you to process] them to work properly".
- So purely server-originated calls may be incomplete for some tools. Whether these calls count as billable Zaraz Events is **not stated** (**UNVERIFIED**; probably yes).

### Server-side execution
- Yes for native tools: the FAQ says tools "run at the edge and are sandboxed". With "Hide Originating IP", Google sees the Zaraz Worker IP.
- Custom HTML tools still execute in the browser.
- GA4 via Zaraz reports only Page View, Session Start and First Visit automatically. Everything else must be configured.

### Consent management
Source: https://developers.cloudflare.com/zaraz/consent-management/

- A built-in CMP: you define **Purposes**, assign each tool to one purpose, and a consent modal shows on first visit (`zaraz.showConsentModal()` re-opens it). Choices are stored in a first-party cookie.
- All purposes are opt-in. **Tools without a purpose skip consent by default.** Triggers fire later if the user consents.
- IAB TCF and Google Consent Mode support were not covered on the fetched page (**UNVERIFIED**).

### Pricing (current; changed 15 Apr 2024)
Sources: https://developers.cloudflare.com/zaraz/pricing-info/, https://blog.cloudflare.com/zaraz-announces-new-pricing/

- **Free (every Cloudflare account, every plan): 1,000,000 Zaraz Events per month.**
  - An event is any event sent to Zaraz: a pageview, a `zaraz.track` call, and similar.
  - Email alerts go out at 50/80/90%.
  - **If you exceed 1M without Zaraz Paid, Zaraz is disabled until the next billing cycle.** Tracking simply stops.
- **Zaraz Paid: $5/month per additional 1,000,000 events.** All features are available on all tiers.
- **Sizing example:** 1,000 sessions/day × ~8 events each ≈ 240k events/month, which is within the free tier. 5,000 sessions/day × 8 ≈ 1.2M events/month, which needs Paid (about $5/month).

### Limitations (Zaraz)
- **Proxy requirement conflict:** the FAQ says Zaraz "requires a proxied domain, auto-injection enabled, valid HTML with `<head>`". The get-started page says proxying is "recommended", with a separate guide for non-proxied domains. Either way the merchant must use Cloudflare. That is an unsafe default assumption for an open-source platform.
- No Clarity. No browser pixel for Meta or TikTok, so the browser and server signals are not combined. The community component lags behind Graph versions (v21.0).
- Google Ads has no ecommerce auto-mapping.
- Tools inside GTM cannot be managed. Rocket Loader can delay events.
- Debugging happens in the Cloudflare dashboard, outside our app.
- A hard cutoff at the free limit. Vendor lock-in.

---

## 7. Recommended architecture (1 GB RAM VPS)

### Option A (default): browser pixels plus our own server-side queued dispatch

```
Browser                         Laravel (same VPS)                     Vendors
-------                         ------------------                     -------
fbq / ttq / gtag  <-- event_id rendered by server or returned by AJAX
   |  (consent-gated)
   v
Meta, TikTok, GA4 (browser)
                                OrderPlaced / OrderRefunded / AddToCart events
                                 -> TrackingEvent row (outbox: payload, event_id,
                                    platform, status, attempts, consent snapshot)
                                 -> queued job DispatchTrackingEvent (database queue)
                                      Meta CAPI  (batch <=1000, retry <=7d)
                                      TikTok EAPI (1/call, retry <=48h for dedup)
                                      GA4 MP     (purchase/refund only, batch <=25, <=72h)
```

**Shared `event_id` rules**
- `purchase.{order_number}`, `refund.{order_number}.{refund_id}`.
- `atc.{uuid}` for add-to-cart: the server creates it on the cart API call and returns it in the JSON. The browser then fires `fbq` / `ttq` with the same id.
- `vc.{uuid}` for ViewContent: generated server-side when rendering the product page.

**Per-event channel matrix**

| Event | Meta | TikTok | GA4 |
|---|---|---|---|
| ViewContent / view_item | browser + server (optional, off by default to save resources) | browser | browser |
| AddToCart / add_to_cart | browser + server | browser + server | browser |
| InitiateCheckout / begin_checkout | browser + server | browser + server | browser |
| AddPaymentInfo / add_payment_info | browser | browser | browser |
| Purchase / purchase | browser + server | browser + server | **server only (MP)** |
| refund | n/a | n/a | **server only (MP)** |
| Search / search | browser | browser | browser |

**Bangladesh specifics**
- COD dominates in BD. Fire Purchase at order placement, and keep the admin option to fire only on "confirmed" status instead.
- Store `fbp`, `fbc`, `ttp`, `ttclid`, `_ga` client_id, session_id, IP, UA and consent on the order, so a delayed server send still matches.
- Respect the Meta 7-day window: drop events older than 6 days. GA4 MP is clamped at 72 h.

**1 GB RAM sizing**
- `QUEUE_CONNECTION=database` (no Redis needed). One supervisor worker: `php artisan queue:work --queue=tracking,default --memory=128 --sleep=3 --tries=5 --backoff=60,300,1800`.
- Guzzle with a 5–10 s timeout. A nightly `model:prune` removes sent outbox rows after 30 days.
- The memory cost is a single PHP worker (~40–80 MB). No Node or container sidecar.

**Testing**
- An admin "test mode" adds Meta `test_event_code` and TikTok `test_event_code`, and routes GA4 to `/debug/mp/collect`.
- An admin log screen shows the last N payloads and responses.

### Option B: Zaraz (optional driver)
- Ship a `TRACKING_DRIVER=zaraz` mode. Instead of `fbq`/`ttq`/`gtag`, the theme calls `zaraz.ecommerce('Order Completed', {...order_id, total, currency:'BDT', products})`, and the merchant configures tools in the Cloudflare dashboard.
- **Good for:** merchants already behind Cloudflare who want zero server load and fewer third-party scripts.
- **Not the default:** it requires Cloudflare, and the 1M-event free cap with a hard shutoff is a risk. You also lose the browser pixels, Clarity, and in-app control and logging, and the Meta component may lag on API versions.

### Why A for the default
- It works on any host.
- The data and logs stay in the merchant's database, and we control hashing, BD phone normalisation, consent and retries.
- The VPS overhead is one small queue worker.
- Meta and TikTok both explicitly recommend running browser and server together with `event_id` deduplication.

### Privacy note
- Bangladesh's data-protection framework (a Personal Data Protection Ordinance was reported in 2025) was **not researched here (UNVERIFIED)**.
- Ship a consent banner with categories (analytics, ads) anyway. Gate both browser and server dispatch on it, and pass the GA4 `consent` field.

---

## 8. Update 2026-12-14: Stape, Cloudflare and what we offer (D-058)

Checked on the vendors' own pages on 2026-12-14.

- **Stape** sells hosting for server-side Google Tag Manager containers: Free 10K requests/month, Pro $20/month
  for 500K, Business $100 for 5M (https://stape.io/price). The site loads gtm.js / gtag.js from the container's
  domain (or sets `server_container_url`) and the container forwards to Meta / GA4 / TikTok using the dataLayer's
  `event_id` and `user_data`.
- **"Free with Cloudflare"** means one of four things:
  1. **Google tag gateway** (official, free, a dashboard switch; Google tags only). Automated setup rewrites the
     script tags; manual setup (required with consent mode) needs the site to load GTM from `/<path>/?id=GTM-…`
     and gtag from `/<path>/` (https://developers.cloudflare.com/google-tag-gateway/,
     https://developers.google.com/tag-platform/tag-manager/gateway/setup-guide). **Supported.**
  2. **Zaraz**: still 1M free events/month then disabled until the next cycle; its Meta/TikTok tools are
     server-only. Duplicates our built-in sender. Not supported.
  3. **A Worker** that proxies a server GTM container or relays to Meta CAPI: free plan 100,000 requests/day. The
     relay duplicates our PHP sender. Not built.
  4. **Server GTM on Cloudflare itself**: not possible on Workers (it is a Docker/Node image); Cloudflare
     Containers is paid and undocumented for this.
- **Meta Conversions API Gateway / Signals Gateway**: AWS or GCP only, about $40–55/month; no official figure shows
  a gain over a direct Conversions API integration.
- **"Cloudflare says don't"**: no such statement found. Closest: Self-Serve Subscription Agreement §2.2.1 (no "VPN
  or other similar proxy services"), and the free Worker limit.
- **GA4 Measurement Protocol**: `session_id` (from the `_ga_<stream>` cookie, formats GS1 and GS2) must be sent
  within 24 h of the session start to inherit its attribution; `ip_override`, `user_agent`, `user_data` and
  `timestamp_micros` (up to 72 h back) are accepted.
- **TikTok Events API**: phone is `+8801…` before SHA-256 (TikTok's own GTM template help text); same `event` +
  `event_id` from pixel and API are merged within 48 h.
- **Google Ads server-side** without server GTM is the Data Manager API (Cloud project + service account or OAuth;
  no developer token). Too heavy for most owners; we send enhanced-conversion `user_data` from the browser instead.
