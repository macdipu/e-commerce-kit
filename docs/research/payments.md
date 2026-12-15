# Bangladeshi Payment Gateways: Research Notes

Scope: bKash Tokenized Checkout (PGW, "without agreement" one-off payments), SSLCommerz v4 hosted checkout, aamarPay (the client spells it "AmarPay") hosted checkout.
Sources: official developer docs and official sample repos only (URLs in each section). Researched 2026-12-01.
Convention: **UNVERIFIED** means the official docs we could reach do not state it. Confirm it with the provider before relying on it.

---

## 0. At a glance

| | bKash Tokenized Checkout | SSLCommerz v4 | aamarPay |
|---|---|---|---|
| Sandbox base | `https://tokenized.sandbox.bka.sh/v2/tokenized-checkout` | `https://sandbox.sslcommerz.com` | `https://sandbox.aamarpay.com` |
| Live base | **UNVERIFIED** (see 1.1) | `https://securepay.sslcommerz.com` | `https://secure.aamarpay.com` |
| Auth | username/password headers + app_key/app_secret -> `id_token` (Bearer) + `X-App-Key` | `store_id` + `store_passwd` in every call | `store_id` + `signature_key` in every call |
| Public sandbox creds | Not in official docs (issued by bKash) | Self-register sandbox store; docs sample uses `testbox`/`qwerty` | `aamarpaytest` / `dbb74894e82415a2f7ff0ec3a97e4183` |
| Final confirmation | `execute` response `transactionStatus=Completed` (or `query/payment` = `Completed`) | Validation API `status` = `VALID`/`VALIDATED` plus amount, currency and tran_id match | Search Transaction API `pay_status=Successful` / `status_code=2` plus amount match |
| Webhook | IPN through AWS SNS (success only; provisioned by bKash support) | IPN POST to `ipn_url` / panel URL (all statuses) | IPN POST to a listener URL you give support (success only) |
| Refund API | Yes (v2 refund + refund status) | Yes (initiate + query, IP whitelisted) | **UNVERIFIED / none documented** |
| Currency | BDT only | BDT (others converted to BDT) | BDT, USD |

---

## 1. bKash Tokenized Checkout (PGW)

Docs: https://developer.bka.sh/docs (index: https://developer.bka.sh/llms.txt)

### 1.1 Base URLs
- Sandbox (official, from every v2 endpoint page): `https://tokenized.sandbox.bka.sh/v2/tokenized-checkout/...`
- Live: **UNVERIFIED.** The v2 docs show only sandbox URLs. Third-party packages use `https://tokenized.pay.bka.sh/v1.2.0-beta` (older v1.2.0-beta path scheme `/tokenized/checkout/...`). bKash issues the production URL together with live credentials. Keep the base URL configurable and never hard-code it.
- Older hosts (`checkout.sandbox.bka.sh`, `/checkout/payment/create`) belong to the legacy non-tokenized Checkout product. Do not use them.

### 1.2 Sandbox credentials
- **Verified 2026-12-14** (both v2 and v1.2.0-beta grant-token answered `0000`; full pay + refund worked on v2):
  username `sandboxTokenizedUser02`, password `sandboxTokenizedUser02@12345`, app_key `4f6o0cjiki2rfm34kfdadl1eqq`,
  app_secret `2is7hdktrekvrbljjh44ll3d9l1dtjo4pasmjvs5vl5qr3fug4b` (public, test money only; in
  `BkashGateway::SANDBOX_TEST_KEYS`). Wallet 01929918378, OTP 123456, PIN 12121 paid; wallet 01770618575 was refused
  (`status=failure`) that day.
- Not published in the official v2 docs. bKash provides sandbox `username`, `password`, `app_key` and `app_secret`, plus test wallet, OTP and PIN, on request. Community-circulated sandbox wallet, OTP and PIN values exist but are **UNVERIFIED**.

### 1.3 Auth (token management)
Source: https://developer.bka.sh/docs/grant-token.md, https://developer.bka.sh/docs/refresh-token.md, https://developer.bka.sh/docs/token-managment-v2.md
- **Grant token**: `POST /v2/tokenized-checkout/auth/grant-token`
  - Headers: `Content-Type: application/json`, `Accept: application/json`, `username`, `password`
  - Body: `{ "app_key", "app_secret" }`
  - Response: `id_token`, `refresh_token` (valid 30 days), `expires_in` (string, default `3600`), `token_type` (`Bearer`)
- **Refresh token**: `POST /v2/tokenized-checkout/auth/refresh-token`. Same headers. Body: `{ app_key, app_secret, refresh_token }`. Returns a new `id_token` and `refresh_token`. Success shows `statusCode: "0000"`.
- **Rate limit: no more than 2 grant or refresh calls per hour.** Going over blocks the app for 1 hour. Cache the token server-side (Laravel cache with a lock) and refresh at about minute 50 to 55. Never grant a token per request.
- All later calls send `Authorization: <id_token>` (docs call it a Bearer token) and `X-App-Key: <app_key>`.
- Timeout on all APIs: 30 s.

### 1.4 Payment flow (tokenized, without agreement)
Source: https://developer.bka.sh/docs/tokenized-without-agreement.md
1. **Create**: `POST /v2/tokenized-checkout/payment/create` (https://developer.bka.sh/docs/create-payment-3.md)
   - Body (all required): `payerReference` (<=255, regex `^[^<>&]*$`, a wallet number here pre-fills the bKash page), `callbackURL`, `amount` (BigDecimal), `currency` (`BDT` only), `intent` (`sale`), `merchantInvoiceNumber` (<=255, same regex). Optional for aggregators: `subMerchantName`, `merchantAssociationInfo`.
   - The v2 body has no `mode` field. (v1.2.0-beta required `mode: "0011"`, **UNVERIFIED** for v2.)
   - Response: `paymentId` (valid 24 h, **executable once only**), `transactionStatus: "Initiated"`, `bkashURL`/`bKashURL` (casing differs between docs table and sample), `successCallbackURL`, `failureCallbackURL`, `cancelledCallbackURL`, `signature`, echoed amount, currency and invoice.
2. **Redirect** the customer to the returned `bkashURL`. Do not build or modify it. The customer enters wallet, OTP and PIN on bKash's page. Never collect them yourself.
3. **Callback**: bKash redirects the browser (GET) to `callbackURL?paymentID=...&status=success|failure|cancel&signature=...`. A success callback only means "now call execute". It is not proof of payment. The docs say to validate `signature`, but the algorithm is **UNVERIFIED (not documented)**. Treat the callback as untrusted.
4. **Execute**: `POST /v2/tokenized-checkout/payment/execute` with body `{ "paymentId" }` (https://developer.bka.sh/docs/execute-payment-4.md)
   - Response: `paymentId`, `trxId`, `transactionStatus` (`Completed` = success), `amount`, `currency`, `intent`, `merchantInvoiceNumber`, `payerAccount`, `payerType`, `maxRefundableAmount`, `creditedAmount`, `couponAmount`, `paymentExecuteTime`.
   - Errors: `{ externalCode, errorMessageEn, errorMessageBn, internalCode }`. Show `errorMessageEn` to the user.
5. **Query (fallback)**: `POST /v2/tokenized-checkout/query/payment` with `{ "paymentId" }` (https://developer.bka.sh/docs/query-payment.md)
   - `transactionStatus`: `Completed` (paid) or `Initiated` (cancelled or verification failed). Also returns `trxId`, `amount`, `verificationStatus`, `maxRefundableAmount` and others.
6. **Search transaction** (reconciliation by trxId): `POST /v2/tokenized-checkout/general/search-transaction` with `{ "trxId" }` (https://developer.bka.sh/docs/search-transaction.md)

### 1.5 IPN / webhook
Source: https://developer.bka.sh/page/instant-payment-notification.md
- Server-to-server POST in **Amazon SNS format** (`x-amz-sns-message-type` header; `Type`, `MessageId`, `TopicArn`, `Message`, `Timestamp`, `SignatureVersion`, `Signature`, `SigningCertURL`, `UnsubscribeURL`).
- Sent only for **successful** payments (PGW, USSD *247#, App, QR).
- Onboarding: give your listener URL to bKash technical support. bKash provisions it. Your endpoint first receives a `SubscriptionConfirmation` and must confirm it by visiting `SubscribeURL`.
- `Message` fields: `trxID`, `transactionStatus`, `amount`, `currency`, `merchantInvoiceNumber` (in some payloads), `debitMSISDN`, `creditShortCode`, `transactionType`, `dateTime`, coupon fields.
- Verification: the docs say messages are signed but give no procedure. Use the **standard AWS SNS signature verification** (fetch the cert only from an `https://sns.<region>.amazonaws.com/` URL, check against the canonical string). That is AWS-standard and **UNVERIFIED** as bKash guidance. Whatever the outcome, re-confirm with `search-transaction`/`query/payment` before fulfilling. Retry policy and expected ACK are **UNVERIFIED** (return 200).
- An IPN is optional for PGW. Execute plus query is the authoritative path. IPN is useful as a safety net when the browser never returns.

### 1.6 Refund
Source: https://developer.bka.sh/docs/refund.md, https://developer.bka.sh/docs/refund-status.md
- `POST /v2/tokenized-checkout/refund/payment/transaction` with body `{ paymentId, trxId, refundAmount (<=2dp, <= maxRefundableAmount), sku (<=255), reason (<=255) }`.
  - Response: `originalTrxId`, `refundTrxId`, `refundTransactionStatus: "Completed"`, `refundAmount`, `currency`, `completedTime`.
- `POST /v2/tokenized-checkout/refund/payment/status` with `{ paymentId, trxId }`. Returns the full `refundTransactions[]` history.
- Limits: up to **10 partial refunds** per trx, within **60 days**, total <= `maxRefundableAmount`, **no duplicate refund within 10 minutes**. On refund timeout, call refund status before retrying.

### 1.7 Status values and useful error codes
Source: https://developer.bka.sh/docs/payment-error-codes.md
- `transactionStatus`: `Initiated`, `Completed` (only these two are documented for checkout).
- `2002` Invalid Payment ID · `2056` Invalid Payment State · `2062` Payment already completed · `2117` Payment execution already completed · `2023` Insufficient balance · `2006` Invalid amount · `2007` Invalid currency · `2029` Duplicate for all transactions · `2018`/`2019` OTP/PIN verification time expired.

### 1.8 Amount and currency
- `currency` must be `BDT`. Amount is a BigDecimal string ("2.90"). Send with 2 decimals. Min and max limits are **UNVERIFIED** (wallet and merchant limits apply, error `2006`).
- With coupons, `creditedAmount` < `amount`. Verify against `amount` (what the customer paid for the invoice), and store `creditedAmount` separately.

### 1.9 Pitfalls
- **Execute timeout**: do NOT re-execute (paymentId can be executed once). Call `query/payment`. `Completed` means paid. `Initiated` means not paid, so create a new payment if the user retries.
- `2062`/`2117` on execute means it is already done. Query and treat as success if `Completed` (happens on double callback or refresh).
- Token rate limit (2/h) means a shared, locked cache is required, or multi-worker deployments will lock you out.
- Field casing varies (`paymentId` vs `paymentID`, `trxId` vs `trxID`, `bkashURL` vs `bKashURL`). Parse case-insensitively.
- Timestamps come in inconsistent formats. Parse defensively.
- Callback is a GET browser redirect. It cannot be trusted and may never arrive (user closes tab), so run a reconciliation job that queries stale `Initiated` payments (paymentId lives 24 h).

### 1.10 Onboarding
- Needs a bKash **Merchant Account** (trade license, NID, bank account per the public application; exact PGW checklist **UNVERIFIED**). Small sellers without a trade license can use a Personal Retail Account, but PGW API eligibility for it is **UNVERIFIED**. https://www.bkash.com/en/business
- Credentials (sandbox and live), live base URL and IPN provisioning come from bKash technical support. bKash typically runs integration validation before go-live (**UNVERIFIED** formal checklist).

---

## 2. SSLCommerz v4 (hosted checkout)

Docs: https://developer.sslcommerz.com/doc/v4/
Official Laravel sample: https://github.com/sslcommerz/SSLCommerz-Laravel

### 2.1 Base URLs and endpoints
| Purpose | Sandbox | Live | Method |
|---|---|---|---|
| Create session | `https://sandbox.sslcommerz.com/gwprocess/v4/api.php` | `https://securepay.sslcommerz.com/gwprocess/v4/api.php` | POST (form) |
| Validate order (val_id) | `https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php` | `https://securepay.sslcommerz.com/validator/api/validationserverAPI.php` | GET |
| Query by sessionkey / tran_id, refund initiate / query | `https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php` | `https://securepay.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php` | GET |

TLS 1.2+ only. Test with `curl https://sandbox.sslcommerz.com/public/tls/ -v` (should return "TLS is okay").

### 2.2 Sandbox credentials
- Register a free sandbox store: https://developer.sslcommerz.com/registration/ (live: https://signup.sslcommerz.com/register).
- Docs samples use `store_id=testbox`, `store_passwd=qwerty`.
- Test cards: VISA `4111111111111111`, MC `5111111111111111`, AMEX `371111111111111`, exp `12/26`, CVV `111`. Mobile OTP `111111` or `123456`. (The card expiry shown in docs may be stale. Use any future date if rejected: **UNVERIFIED**.)

### 2.3 Auth
- `store_id` + `store_passwd` sent with every server-side call. No tokens. Never expose `store_passwd` to the browser.

### 2.4 Payment flow
1. **Create session** (server-to-server POST). Required fields: `store_id`, `store_passwd`, `total_amount` (decimal 10,2; **10.00 to 500000.00**), `currency`, `tran_id` (unique), `success_url`, `fail_url`, `cancel_url`, `cus_name`, `cus_email`, `cus_add1`, `cus_city`, `cus_postcode`, `cus_country`, `cus_phone`, `shipping_method`, `product_name`, `product_category`, `product_profile` (allowed enum values for `shipping_method` such as `NO`/`YES`/`Courier` and for `product_profile` such as `general`/`physical-goods`/`non-physical-goods`: **UNVERIFIED** in this pass, so check the v4 parameter table). Recommended: `ipn_url`. Custom pass-through: `value_a`..`value_d`. If `shipping_method=YES`: `ship_name`, `ship_add1`, `ship_city`, `ship_postcode`, `ship_country`, `num_of_item` (**UNVERIFIED** exact conditional list). `tran_id` max length **UNVERIFIED** (commonly 30).
   - Response: `status` (`SUCCESS`/`FAILED`), `failedreason`, `sessionkey` (store it), `GatewayPageURL`.
2. **Redirect** the browser to `GatewayPageURL`.
3. **Callback**: the customer browser POSTs to `success_url` / `fail_url` / `cancel_url` with the transaction payload (`tran_id`, `val_id`, `amount`, `currency`, `status`, `bank_tran_id`, `card_type`, `verify_sign`, `verify_key`, `risk_level`, ...). **Untrusted.**
4. **IPN**: SSLCommerz POSTs the same payload server-to-server to `ipn_url` (or the IPN URL set in the merchant panel). `status`: `VALID`, `FAILED`, `CANCELLED`, `UNATTEMPTED`, `EXPIRED`.
5. **Validate** (mandatory before fulfilment): `GET validationserverAPI.php?val_id=...&store_id=...&store_passwd=...&format=json` (optional `v=1`).
   - `status`: `VALID` (first validation), `VALIDATED` (already validated earlier, still a success), `INVALID_TRANSACTION`.
   - Compare `tran_id`, `amount` (or `currency_amount` + `currency_type` for non-BDT), `currency`, and check `risk_level` (`0` safe, `1` high risk: hold the order for manual review).
6. **Query** (reconciliation): `merchantTransIDvalidationAPI.php?sessionkey=...` (status `VALID`/`VALIDATED`/`PENDING`/`FAILED`) or `?tran_id=...` (returns `no_of_trans_found`, `element[]`).

### 2.5 IPN verification (server-side)
1. Accept POST only. Optionally restrict to SSLCommerz IPs (docs list sandbox `103.26.139.87`; live `103.26.139.81`, `103.132.153.81`, `103.26.139.148`, `103.132.153.148`). IPs can change, so use this as defence in depth only.
2. **Hash check (`verify_sign`)**: from the official library `SSLCOMMERZ_hash_verify()` (https://github.com/sslcommerz/SSLCommerz-Laravel, `app/Library/SslCommerz/SslCommerzNotification.php`):
   ```php
   $keys = explode(',', $post['verify_key']);
   $data = [];
   foreach ($keys as $k) { $data[$k] = $post[$k] ?? ''; }
   $data['store_passwd'] = md5($storePasswd);
   ksort($data);
   $hashString = '';
   foreach ($data as $k => $v) { $hashString .= $k . '=' . $v . '&'; }
   $hashString = rtrim($hashString, '&');
   $ok = hash_equals(md5($hashString), $post['verify_sign']);
   ```
   (The official code uses `==`. Prefer `hash_equals`.) The hash proves origin but uses MD5 and is not sufficient on its own.
3. **Always call the Validation API with `val_id`** and use its response (not the POST body) as the source of truth for status, amount, currency and tran_id.

### 2.6 Refund
- Initiate: `GET merchantTransIDvalidationAPI.php?bank_tran_id=...&refund_trans_id=<your unique id>&refund_amount=...&refund_remarks=...&store_id=...&store_passwd=...&format=json` (`refund_trans_id` mandatory since 24 Feb 2025; optional `refe_id`). `status`: `success` / `failed` / `processing`. Returns `refund_ref_id`.
- Query: `?refund_ref_id=...&store_id=...&store_passwd=...`. `status`: `refunded` / `processing` / `cancelled`.
- **Your server's public IP must be registered/whitelisted** with SSLCommerz for live refunds.
- Partial-refund rules and time window: **UNVERIFIED**.

### 2.7 Pitfalls
- **The official sample's `success()` passes the request's own `amount`/`currency` to `orderValidate()`.** That is tamper-prone. Its `ipn()` correctly uses the DB order's amount. Always compare with the stored order.
- The sample's validator accepts `abs(diff) < 1` BDT. Use exact comparison on integer poisha/cents instead.
- The sample has no row lock (read `Pending`, then write), so concurrent IPN and success calls can double-process. Use a DB transaction with `SELECT ... FOR UPDATE` or an atomic conditional update.
- Sample disables SSL peer verification when `IS_LOCALHOST`. Never ship that.
- IPN does not reach localhost. Use a public tunnel in dev.
- Callback routes must be CSRF-exempt (`/success`, `/fail`, `/cancel`, `/ipn`). Because the POST is cross-site, the Laravel session cookie (`SameSite=Lax`) is not sent. The official FAQ suggests `same_site=none`. Better: do not depend on the session in callbacks. Look the order up by `tran_id`, then redirect (GET) to a normal page where the session works.
- `VALIDATED` means already validated. Treat it as success, but still check amount and idempotency.
- Non-BDT orders are settled in BDT. Compare `currency_type` + `currency_amount` with the order, and `amount` is the BDT figure.
- `multi_card_name`: docs say do not use unless restricting gateways.

### 2.8 Onboarding
- Online onboarding. Typical documents: updated trade license, TIN, VAT/BIN, DBID (Digital Business ID), signatory NID, photos, company bank account plus cheque leaf, Merchant Enrollment Form. Plus MOA/AOA/COI for companies, partnership deed for partnerships, and sector licenses (e.g. drug license). https://sslcommerz.com/onboarding-requirements/
- Website must be live with products, prices, T&C, refund and privacy policy, and contact info (**UNVERIFIED** exact checklist).

---

## 3. aamarPay ("AmarPay")

Docs: https://aamarpay.readme.io/ (index: https://aamarpay.readme.io/llms.txt)
Official Laravel sample: https://github.com/aamarpay-dev/aamarPay-laravel

### 3.1 Base URLs and endpoints
| Purpose | Sandbox | Live | Method |
|---|---|---|---|
| Initiate (JSON) | `https://sandbox.aamarpay.com/jsonpost.php` | `https://secure.aamarpay.com/jsonpost.php` | POST JSON |
| Initiate (form data) | `https://sandbox.aamarpay.com/index.php` | `https://secure.aamarpay.com/index.php` | POST form |
| Search transaction | `https://sandbox.aamarpay.com/api/v1/trxcheck/request.php` | `https://secure.aamarpay.com/api/v1/trxcheck/request.php` | GET |

Using live credentials against sandbox (or the reverse) gives "Invalid Store ID" (https://aamarpay.readme.io/reference/common-issues.md).

### 3.2 Sandbox credentials (public)
Source: https://aamarpay.readme.io/reference/sandbox-credentials-1.md
- `store_id = aamarpaytest`, `signature_key = dbb74894e82415a2f7ff0ec3a97e4183`.
- Test cards and wallets: not documented (**UNVERIFIED**). The sandbox page offers simulated outcomes.

### 3.3 Auth
- `store_id` + `signature_key` sent in the body (initiate) or query string (search). No request signing or HMAC. Keep `signature_key` server-side only.

### 3.4 Payment flow
1. **Initiate** (https://aamarpay.readme.io/reference/initiate-payment-json.md): required `store_id`, `signature_key`, `tran_id` (unique, **max 32 chars**), `amount` (numeric, `.` decimal, no commas), `currency` (uppercase `BDT` or `USD`), `desc`, `cus_name`, `cus_email`, `cus_phone`, `success_url`, `fail_url`, `cancel_url`, `type` (`json`). Optional: `cus_add1`, `cus_add2`, `cus_city`, `cus_state`, `cus_postcode`, `cus_country`, `opt_a`..`opt_d` (echoed back).
   - Response: `{ "result": "true", "payment_url": "https://sandbox.aamarpay.com/paynow.php?track=..." }`. On error the body is a string or error object (shape **UNVERIFIED**).
2. **Redirect** to `payment_url`.
3. **Callback**: the gateway POSTs to `success_url` / `fail_url` (the official sample registers these as POST routes and `cancel_url` as GET). The payload includes `mer_txnid` (your tran_id), `pg_txnid`, `pay_status`, `status_code`, `amount`, ... (full list for callbacks **UNVERIFIED**; it matches the IPN/search field set in practice). **Untrusted.**
4. **Verify**: `GET trxcheck/request.php?request_id=<your tran_id>&store_id=...&signature_key=...&type=json` (https://aamarpay.readme.io/reference/search-transaction.md). The official sample's `success()` does exactly this with `request_id = $request->mer_txnid`.
   - Key response fields: `mer_txnid`, `pg_txnid`, `bank_trxid`, `pay_status`, `status_code`, `status_title`, `amount`, `amount_bdt`, `amount_currency`, `currency`, `currency_merchant`, `rec_amount`, `processing_charge`, `risk_level`, `risk_title`, `payment_type`, `opt_a`..`opt_d`, `date_processed`.
   - Documented success: `pay_status = "Successful"`, `status_code = "2"`. Other values (failed, pending or cancelled codes) are **UNVERIFIED**. Treat anything other than `Successful`/`2` as not paid.

### 3.5 IPN
Source: https://aamarpay.readme.io/reference/instant-payment-notification.md
- POST to a listener URL that you give to aamarPay technical support. **Only for successful payments.**
- Docs say IPNs are "signed" but do not document the signature, header or algorithm (**UNVERIFIED**). Treat the IPN as a trigger only and re-verify via Search Transaction.
- Retry policy: **UNVERIFIED**.

### 3.6 Refund
- **No refund API in the public docs (UNVERIFIED / not available).** Refunds are handled through the merchant panel or support. Our interface must allow "refund not supported, do it manually".

### 3.7 Amount and currency
- `BDT` or `USD` (sample comment: "aamarPay support Two type of currency USD & BDT").
- Minimum: sample says **10 BDT is the minimum amount for the card option to show**.
- For USD orders, compare `amount_currency`/`currency_merchant` (and `amount`) with the order. Exact semantics of `amount` vs `amount_bdt` vs `rec_amount` for USD are **UNVERIFIED**. Test in sandbox.

### 3.8 Pitfalls (from official docs and sample)
- The sample uses `http://` for the trxcheck URL and has zero-width characters inside the sandbox URL string. Always use `https://` and build URLs from config.
- The sample builds JSON by string concatenation, which is an injection risk. Use `json_encode` / `Http::post()`.
- The official README's CSRF snippet uses `$except_urls`. Laravel's actual property is `$except` (Laravel 10) or `validateCsrfTokens(except: [...])` in `bootstrap/app.php` (Laravel 11+).
- The official FAQ suggests `same_site=none` + `secure=true` to fix "session logout". That is a global security downgrade. Prefer session-independent callbacks (same as SSLCommerz).
- `tran_id` max 32 chars. Do not reuse it across retries. Create a new attempt id per initiation.

### 3.9 Onboarding
- Live credentials via support@aamarpay.com (integration help: integration@aamarpay.com). aamarPay is PCI DSS compliant and holds a Bangladesh Bank PSO licence. The merchant document checklist is not in the developer docs (**UNVERIFIED**; expect trade license, NID, TIN and bank details, as for other BD PSPs).
- IPN listener URL must be registered with aamarPay support.

---

## 4. Cross-gateway comparison of the verification step

| Step | bKash | SSLCommerz | aamarPay |
|---|---|---|---|
| Browser return | GET `?paymentID&status&signature` | POST payload with `val_id` | POST payload with `mer_txnid` |
| Server confirmation call | `execute(paymentId)`, with fallback `query/payment` | `validationserverAPI(val_id)`, with fallback query by `tran_id`/`sessionkey` | `trxcheck(request_id=tran_id)` |
| Success predicate | `transactionStatus == Completed` | `status in {VALID, VALIDATED}` | `pay_status == Successful && status_code == 2` |
| Amount field to compare | `amount` (+ `currency == BDT`) | `amount` (BDT) or `currency_amount` + `currency_type` | `amount` / `currency_merchant` (UNVERIFIED for USD) |
| Gateway txn ref to store | `paymentId` + `trxId` | `val_id`, `bank_tran_id`, `sessionkey` | `pg_txnid`, `bank_trxid` |
| Idempotent replays | `2062`/`2117` on second execute, so query | `VALIDATED` on second validate | search is read-only |

---

## 5. Implications for our PaymentGateway interface

### 5.1 Design principles
1. **Callbacks and webhooks are triggers, never truth.** Every state change to `paid` happens only after a server-to-server confirmation call (`execute`/`query`, `validate`, `trxcheck`).
2. **Amount, currency and reference are compared against our DB record**, never against request data. Use integer minor units (poisha) for comparisons.
3. **One `payment_attempts` row per gateway initiation**, with a unique `(gateway, merchant_tran_id)` and a unique `(gateway, gateway_txn_id)`. Orders can have many attempts.
4. **State machine** with monotonic transitions: `initiated -> pending_confirmation -> paid | failed | cancelled | expired`; `paid -> partially_refunded | refunded`. Terminal states never go back.
5. **Finalisation is idempotent and serialised** (DB transaction + row lock, or atomic conditional `UPDATE ... WHERE status IN (...)`).
6. Capabilities differ (refund API, webhook, currencies), so expose them through `supports()`.

### 5.2 Proposed PHP interface

```php
<?php

namespace App\Payments\Contracts;

use App\Payments\Data\{
    InitiateRequest, InitiateResult, CallbackPayload,
    VerificationResult, RefundRequest, RefundResult, WebhookResult
};
use Illuminate\Http\Request;

interface PaymentGateway
{
    /** Machine name: 'bkash' | 'sslcommerz' | 'aamarpay'. */
    public function key(): string;

    /** Capability flags, e.g. Capability::Refund, Capability::PartialRefund, Capability::Webhook, Capability::Currency('USD'). */
    public function supports(Capability $capability): bool;

    /** Minor-unit amount range and currencies accepted (e.g. SSLCommerz 1000..50000000 poisha, BDT). */
    public function limits(string $currency): AmountLimits;

    /**
     * Server-to-server: create the gateway session or payment for a PaymentAttempt.
     * bKash: payment/create -> paymentId + bkashURL
     * SSLCommerz: gwprocess/v4/api.php -> sessionkey + GatewayPageURL
     * aamarPay: jsonpost.php -> payment_url
     */
    public function initiate(InitiateRequest $request): InitiateResult; // redirectUrl, gatewaySessionId, raw

    /**
     * Extract our attempt reference from an untrusted browser callback or webhook
     * WITHOUT trusting any status/amount in it.
     * bKash: paymentID; SSLCommerz: tran_id + val_id; aamarPay: mer_txnid.
     */
    public function parseCallback(Request $request, CallbackKind $kind): CallbackPayload;

    /**
     * Authoritative server-to-server confirmation. MUST be safe to call repeatedly.
     * bKash: execute(paymentId); on timeout/2062/2117/2056 -> queryPayment(paymentId)
     * SSLCommerz: validationserverAPI(val_id) (+ optional verify_sign pre-check)
     * aamarPay: trxcheck(request_id)
     * Returns normalised status + gateway amount (minor units) + currency + gateway txn ids + risk flag + raw.
     */
    public function confirm(PaymentAttempt $attempt, CallbackPayload $payload): VerificationResult;

    /**
     * Read-only status lookup used by reconciliation jobs and timeout recovery.
     * bKash: query/payment; SSLCommerz: merchantTransIDvalidationAPI (tran_id/sessionkey); aamarPay: trxcheck.
     */
    public function query(PaymentAttempt $attempt): VerificationResult;

    /** Verify + parse a webhook (bKash SNS IPN, SSLCommerz IPN, aamarPay IPN). Returns the attempt reference only. */
    public function handleWebhook(Request $request): WebhookResult;

    /** Throws RefundNotSupported for aamarPay. Requires a caller-supplied idempotent refund reference. */
    public function refund(RefundRequest $request): RefundResult; // bKash refund v2; SSLCommerz refund_trans_id

    public function refundStatus(PaymentRefund $refund): RefundResult;
}
```

Normalised enums:
```php
enum GatewayStatus: string {
    case Paid = 'paid';               // bKash Completed | SSL VALID/VALIDATED | aamarPay Successful/2
    case Pending = 'pending';         // SSL PENDING | bKash Initiated within window
    case Failed = 'failed';           // SSL FAILED/INVALID_TRANSACTION | aamarPay non-2
    case Cancelled = 'cancelled';     // SSL CANCELLED | bKash status=cancel then Initiated
    case Expired = 'expired';         // SSL EXPIRED/UNATTEMPTED | bKash paymentId > 24h
    case Unknown = 'unknown';         // timeout / network error, so retry query later; never mark failed
}
```

`VerificationResult` fields: `status`, `amountMinor`, `currency`, `merchantTranId`, `gatewayTxnId` (bKash trxId / SSL bank_tran_id / aamarPay pg_txnid), `gatewayRef2` (paymentId / val_id), `riskFlag` (SSL `risk_level=1`, aamarPay `risk_level`), `raw` (array, stored encrypted or redacted).

### 5.3 Data model (minimum)
- `payment_attempts`: `id`, `order_id`, `gateway`, `merchant_tran_id` (unique per gateway, <= 30 chars to satisfy all three: bKash invoice <=255, aamarPay <=32, SSL **UNVERIFIED** ~30), `amount_minor`, `currency`, `status`, `gateway_session_id` (paymentId / sessionkey), `gateway_txn_id` (unique nullable), `risk_flag`, `confirmed_at`, `attempts_count`, `last_error`, timestamps.
- `payment_events` (append-only log): `attempt_id`, `source` (`callback|ipn|confirm|query|refund`), `payload_hash` (unique per source, for dedupe), `payload` (redacted), `created_at`.
- `payment_refunds`: `id`, `attempt_id`, `refund_ref` (our unique idempotency key, sent as bKash `sku` or tracked and SSL `refund_trans_id`), `amount_minor`, `status`, `gateway_refund_id`.

### 5.4 Recommended secure callback-handling algorithm

```
handle(gateway, request, kind ∈ {browser_success, browser_fail, browser_cancel, ipn}):

 1. Routing and transport
    - Callback/IPN routes: CSRF-exempt, no auth, no session dependency, rate-limited, HTTPS only.
    - (Optional, defence in depth) IP allowlist for IPN; SSLCommerz verify_sign; bKash SNS signature check.
      Any failure here: log + 400, do nothing else.

 2. Identify the attempt (untrusted input used ONLY as a lookup key)
    ref = gateway.parseCallback(request)           // paymentID | tran_id(+val_id) | mer_txnid
    attempt = PaymentAttempt::where(gateway, ref.merchantTranId or gatewaySessionId)->first()
    if !attempt: log + respond generic (200 for IPN to stop retries; redirect to "payment not found" for browser)
    Record payment_events row (dedupe on payload_hash).

 3. Fast-path idempotency
    if attempt.status is terminal (paid/failed/cancelled/expired/refunded*):
        return outcome page / 200 OK  (no gateway calls, no side effects)

 4. Non-success browser callbacks (fail/cancel)
    - Do NOT mark failed directly from the callback. Call gateway.query(attempt):
        Paid   -> continue at step 6 (user may have paid then hit back)
        else   -> transition to failed/cancelled under lock (step 7), show retry page.
    (bKash: status=failure|cancel; SSLCommerz: fail_url/cancel_url; aamarPay: fail_url/cancel_url)

 5. Acquire a per-attempt lock BEFORE the confirmation call
    Cache::lock("pay:{attempt.id}", 60)->block(10)  (prevents IPN and browser racing,
    which matters most for bKash where execute must be called exactly once)
    Re-read attempt; if terminal now -> go to step 3 result.

 6. Authoritative confirmation (server-to-server)
    result = gateway.confirm(attempt, ref)
      bKash:   execute(paymentId)
               - on timeout / 5xx / 2062 / 2117 / 2056 -> query/payment(paymentId)
               - never call execute twice for the same paymentId
      SSL:     validationserverAPI(val_id from POST) -> trust only its response
      aamarPay: trxcheck(request_id = attempt.merchant_tran_id)   // our id, not the POSTed one
    if result.status == Unknown:
        mark attempt pending_confirmation; schedule ReconcilePaymentJob(attempt) with backoff;
        show "we are confirming your payment" page; return.

 7. Integrity checks (all against OUR DB record)
    assert result.merchantTranId == attempt.merchant_tran_id
    assert result.currency      == attempt.currency
    assert result.amountMinor   == attempt.amount_minor          // exact, integer poisha
    assert gateway_txn_id not already used by another attempt   (unique index)
    on mismatch -> status = 'needs_review', alert, DO NOT fulfil (possible tampering).
    if result.riskFlag -> status = 'paid_on_hold' (manual review before shipping).

 8. Atomic transition (DB transaction)
    affected = UPDATE payment_attempts
               SET status='paid', gateway_txn_id=?, confirmed_at=now()
               WHERE id=? AND status IN ('initiated','pending_confirmation')
    if affected == 1:
        mark order paid; dispatch OrderPaid event (listeners must themselves be idempotent,
        keyed on attempt.id) AFTER commit (DB::afterCommit / ShouldDispatchAfterCommit).
    else: someone else finalised it, so no side effects.

 9. Respond
    - Browser: 303 redirect to a GET order-status page (session cookies work again there).
    - IPN: HTTP 200 with a short body; for bKash SNS SubscriptionConfirmation, confirm the SubscribeURL
      only if it is an https://sns.<region>.amazonaws.com host.

10. Reconciliation safety net (scheduler, every 5-10 min)
    For attempts in initiated/pending_confirmation older than N minutes and younger than 24-48h:
      result = gateway.query(attempt) -> apply steps 7-8.
    bKash: paymentId expires after 24 h -> mark expired after last query returns Initiated.
```

### 5.5 Other implementation notes
- **bKash token service**: a singleton `BkashTokenStore` backed by cache plus `Cache::lock`, refresh at `expires_in - 600s`, never more than 2 grant or refresh calls per hour. Alert on lockout.
- **HTTP client**: `Http::timeout(30)->retry(0)` for bKash execute and refund (no automatic retries on non-idempotent calls; recover via query or refund status). Read-only calls (query, validate, trxcheck) may retry with backoff.
- **Never log secrets** (`store_passwd`, `signature_key`, `app_secret`, `id_token`). Redact before storing `raw`.
- **Retries by the customer** create a new `payment_attempt` with a new `merchant_tran_id` (bKash `paymentId` is single-use; aamarPay and SSLCommerz `tran_id` must be unique).
- **Refunds**: generate `refund_ref` before calling. On timeout, call `refundStatus` before retrying (bKash rejects duplicates within 10 min; SSLCommerz `refund_trans_id` makes it idempotent). aamarPay throws `RefundNotSupported`, and the admin UI records a manual refund.
- **Config** per gateway: `mode` (sandbox|live), base URLs (overridable, especially bKash live), credentials, IPN enabled flag. Ship sandbox defaults only for aamarPay (public creds); bKash and SSLCommerz need merchant-supplied sandbox creds.
- **Testing**: contract tests with recorded sandbox fixtures. Tamper tests (edited amount, swapped tran_id, replayed val_id across orders, duplicate IPN plus browser race).

---

## 6. Sources

bKash (official):
- https://developer.bka.sh/docs and https://developer.bka.sh/llms.txt
- https://developer.bka.sh/docs/token-managment-v2.md
- https://developer.bka.sh/docs/grant-token.md
- https://developer.bka.sh/docs/refresh-token.md
- https://developer.bka.sh/docs/tokenized-without-agreement.md
- https://developer.bka.sh/docs/create-payment-3.md
- https://developer.bka.sh/docs/execute-payment-4.md
- https://developer.bka.sh/docs/query-payment.md
- https://developer.bka.sh/docs/search-transaction.md
- https://developer.bka.sh/docs/refund.md
- https://developer.bka.sh/docs/refund-status.md
- https://developer.bka.sh/docs/payment-error-codes.md
- https://developer.bka.sh/docs/faq.md
- https://developer.bka.sh/page/instant-payment-notification.md
- https://www.bkash.com/en/business (merchant onboarding entry point)

SSLCommerz (official):
- https://developer.sslcommerz.com/doc/v4/
- https://developer.sslcommerz.com/registration/
- https://signup.sslcommerz.com/register
- https://github.com/sslcommerz/SSLCommerz-Laravel (`app/Library/SslCommerz/SslCommerzNotification.php`, `app/Http/Controllers/SslCommerzPaymentController.php`, `config/sslcommerz.php`)
- https://sslcommerz.com/onboarding-requirements/

aamarPay (official):
- https://aamarpay.readme.io/llms.txt
- https://aamarpay.readme.io/reference/overview
- https://aamarpay.readme.io/reference/initiate-payment-json.md
- https://aamarpay.readme.io/reference/initiate-payment-form-data.md
- https://aamarpay.readme.io/reference/search-transaction.md
- https://aamarpay.readme.io/reference/instant-payment-notification.md
- https://aamarpay.readme.io/reference/sandbox-credentials-1.md
- https://aamarpay.readme.io/reference/common-issues.md
- https://aamarpay.readme.io/reference/security-and-compliance.md
- https://aamarpay.readme.io/reference/sample-code.md
- https://github.com/aamarpay-dev/aamarPay-laravel (`app/Http/Controllers/paymentController.php`, `routes/web.php`)

Not official (used only to flag the UNVERIFIED bKash live URL): third-party packages on Packagist/npm referencing `https://tokenized.pay.bka.sh/v1.2.0-beta`.
