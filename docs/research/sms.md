# Research: Bulk SMS BD (bulksmsbd.net) API

> Old research. No SMS company is built in since 2026-12-24 (D-066).

Researched 2026-12-01.

**Source situation:** bulksmsbd.net publishes **no public API documentation page**. `https://bulksmsbd.net/api` returns 404, and the API docs sit behind the logged-in dashboard (`/v2/api` returns 403 when not logged in). Everything below comes from three things:

- **(a) Live probes** of the endpoints with no key or a fake key, run 2026-12-01. These are **verified** for endpoint existence and error shape.
- **(b) Third-party integration code**: Laravel, Dart, Python and TypeScript wrappers.
- **(c) Vendor and aggregator compliance articles** for the BTRC rules.

Anything not confirmed by (a) is marked **UNVERIFIED**. Before go-live, check it against the docs inside the merchant's bulksmsbd.net dashboard.

---

## 1. Endpoints

| Purpose | Method | URL | Params | Status |
|---|---|---|---|---|
| Send (single, or one-to-many with the same text) | GET or POST (form or JSON) | `https://bulksmsbd.net/api/smsapi` | `api_key`, `senderid`, `number` (comma-separated for many), `message`, `type` (`text` / `unicode`) | Endpoint **verified live**. Param names come from multiple wrappers; a fake key returns `1011`, so `api_key` is recognised. |
| Many-to-many (different text per number) | POST | `https://bulksmsbd.net/api/smsapimany` | `api_key`, `senderid`, `messages` = JSON array `[{"to":"8801…","message":"…"}, …]` | Endpoint **verified live** (returns `1003` with no fields). The `messages` shape is **UNVERIFIED** (third-party code only). |
| Balance | GET or POST | `https://bulksmsbd.net/api/getBalanceApi?api_key=…` | `api_key` | **Verified live**: "The api key field is required." with no key, and `1011` with a fake key. Success shape (`balance` field) is **UNVERIFIED**. |

- **HTTPS works.** Our probes used `https://`. Many wrappers default to `http://`; use HTTPS.
- **Number format:** `8801XXXXXXXXX` (13 digits, country code, no `+`). This is used by all wrappers; the formats the gateway accepts are **UNVERIFIED**. Normalise every input (`01…`, `+8801…`, `8801…`) to `8801XXXXXXXXX` before calling, and reject anything else.
- **Max numbers per one-to-many call and max `messages` per many-to-many call: UNVERIFIED.** One third-party adapter chunks at 100. Do the same until confirmed.
- **No message ID is returned** (per third-party code), so there is no delivery-report correlation via the API. Delivery-report or webhook availability is **UNVERIFIED**.

### Response shape (verified live)
```json
{"response_code":202,"success_message":"…","error_message":""}
{"response_code":1003,"success_message":"","error_message":"Please Required all fields, or Contact Your System Administrator"}
{"response_code":1011,"success_message":"","error_message":"user id not found in this <KEY> key"}
```
- **HTTP status is 200 even on errors.** Always check `response_code`.

## 2. Response codes

The code list comes from the `bulksmsbd` Dart package (pub.dev). `1003` and `1011` were also observed live. `1007` and `202` also appear in the munshiprodip Laravel wrapper.

| Code | Meaning | Our handling |
|---|---|---|
| **202** | SMS submitted successfully | success (accepted by the gateway, not proof of delivery) |
| 1001 | Invalid number | permanent fail; flag the customer phone |
| 1002 | Sender ID not correct / disabled | config error; alert admin |
| 1003 | Required fields missing / contact administrator (**live verified**) | config error |
| 1005 | Internal error | **retry with backoff** |
| 1006 | Balance validity not available | alert admin (balance expired) |
| 1007 | Balance insufficient | alert admin; pause queue |
| 1011 | User ID not found (bad API key) (**live verified**) | config error |
| 1012 | Masking SMS must be sent in Bengali | content rule; see §4 |
| 1013 | Sender ID has not found gateway by API key | config error |
| 1014 | Sender type name not found using this sender by API key | config error |
| 1015 | Sender ID has not found any valid gateway by API key | config error |
| 1016 | Sender type name active price info not found | account config; contact vendor |
| 1017 | Sender type name price info not found | account config |
| 1018 | Account owner is disabled | alert admin |
| 1019 | Sender type name price of this account is disabled | alert admin |
| 1020 | Parent of this account not found | contact vendor |
| 1021 | Parent active sender type name price not found | contact vendor |
| 1031 | Account not verified; contact administrator | alert admin |
| 1032 | IP not whitelisted | add the VPS public IP in the dashboard (Phone Book → IP White List), or disable whitelisting |

- Treat any unknown code as "unknown" and log it. Do not auto-retry it, to avoid duplicate sends.

## 3. Bangla / Unicode
- The wrappers send `type=text` for English and `type=unicode` for Bangla. That `unicode` is the exact accepted value is **UNVERIFIED**, because one widely used package (xenon/laravelbdsms) always sends `type=text`. Test both with a real Bangla message during setup.
- **Implementation:** auto-select `unicode` when the text contains any non-GSM-7 character. All Bangla does.
- **Segment maths** (GSM standard; per-segment billing at bulksmsbd is **UNVERIFIED**):
  - GSM-7: 160 characters per message, 153 per part when concatenated.
  - UCS-2 (Bangla): 70 characters per message, 67 per part.
  - Show a live character and segment counter in the admin SMS template editor.

## 4. Masking vs non-masking sender ID (BTRC / operator rules)

No primary BTRC text was found online. The following comes from aggregator and vendor guides and should be treated as **industry practice, partly UNVERIFIED**.

- **Masking** = an alphanumeric brand name as the sender (e.g. `HELLOSQUARE`).
  - It must be **registered and approved** via the aggregator for the operators. A bulksmsbd wrapper says you need an "approved Sender ID from your account dashboard".
  - Twilio says GrameenPhone, Robi/Axiata and Teletalk require Sender ID registration, and that **from 8 Sep 2025 messages with unregistered sender IDs to these networks are blocked**.
  - It is generally intended for transactional or service messages: OTPs, order confirmations, delivery updates.
  - Code `1012` ("Masking SMS must be sent in Bengali") shows that bulksmsbd enforces **Bangla content on masking SMS**, at least for some accounts or routes. The exact scope is **UNVERIFIED**.
  - Masking can reach NDNC-registered numbers and has no strict time window (Telerivet).
- **Non-masking** = a numeric sender (e.g. `8809617…`, a number assigned by the provider).
  - It is the standard route for promotional and marketing messages.
  - It is filtered against the **NDNC** (National Do Not Call) list and is **expected to be sent only 9 AM–9 PM BST** (Telerivet; **UNVERIFIED** against BTRC).
- **Aggregator:** all A2P SMS must go through a BTRC-authorised A2P aggregator. BTRC cancelled 41 aggregator licences in Jan 2025 (Financial Express). Whether bulksmsbd.net is currently BTRC-listed is **UNVERIFIED**; the merchant should check.
- **Content:** BTRC encouraged Bangla for bulk SMS (2022, per Telerivet). Do not misclassify promotional content as transactional, which risks route suspension.

## 5. Implementation decisions for our platform
1. Add a `SmsGateway` interface with a `BulkSmsBdGateway` driver.
   - Config: `BULKSMSBD_API_KEY`, `BULKSMSBD_SENDER_ID` (one masking ID for transactional, optional numeric ID for promotional), `BULKSMSBD_BASE_URL=https://bulksmsbd.net/api`.
   - Add a `log` / `sandbox` driver for development.
2. Send all SMS via a queued job. Store every send in an `sms_messages` table with an idempotency key (e.g. `order.{id}.confirmed`), so retries never double-send. Only `1005` and network timeouts are retried.
3. Use one phone normaliser shared with tracking: it produces `8801XXXXXXXXX` (valid operator prefixes `013`–`019`).
4. Pick `type=unicode` automatically, and count segments and cost before sending.
5. For promotional campaigns, use the non-masking ID, hold sends between 21:00 and 09:00 BST, and honour an opt-out list.
6. Run a scheduled balance check (`getBalanceApi`) every 6 h, with an admin alert below a threshold and on `1007`.
7. **Setup checklist for the merchant:**
   - Get the API key and an approved sender ID.
   - Whitelist the VPS IP (or disable whitelisting) to avoid `1032`.
   - Send one English and one Bangla test from the admin panel.

## Sources
- Live probes on 2026-12-01: `https://bulksmsbd.net/api/smsapi`, `https://bulksmsbd.net/api/smsapimany`, `https://bulksmsbd.net/api/getBalanceApi`. `https://bulksmsbd.net/` is a login page only.
- Response-code table: https://pub.dev/packages/bulksmsbd
- Endpoints and wrapper (smsapi, smsapimany, getBalanceApi; 202/1007): https://packagist.org/packages/munshiprodip/bulksmsbd-laravel
- Params `api_key, senderid, type, number, message`: https://github.com/arif98741/laravelbdsms (`src/Provider/BulkSmsBD.php`)
- `smsapimany` `messages` JSON shape: https://github.com/tanimomor/Pulzer (`core/sms.py`)
- Bangladesh sender ID registration and the 8 Sep 2025 blocking: https://www.twilio.com/en-us/guidelines/bd/sms
- Masking vs non-masking, NDNC, 9–9 window, Bangla guidance: https://www.telerivet.com/blog/bangladesh-sms-compliance-btrc-masking
- BTRC cancels 41 A2P aggregator licences: https://today.thefinancialexpress.com.bd/print/btrc-cancels-41-a2p-sms-aggregators-licences-1738173758
