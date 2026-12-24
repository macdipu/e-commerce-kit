# SMS: Bulk SMS BD

E-Commerce Kit sends order SMS (order placed, confirmed, shipped, delivered, cancelled) and checkout
verification codes (OTP) through **[Bulk SMS BD](https://bulksmsbd.net/)**.

> **Not sponsored.** We have no deal with Bulk SMS BD. It is the provider we have used ourselves and
> tested end to end with E-Commerce Kit, so it is the only one built in. If you use another provider, a
> developer can add it (see the end of this page). Bulk SMS BD prices and rules are theirs, so check their site.

## Set up (5 minutes)

1. Make an account at [bulksmsbd.net](https://bulksmsbd.net/) and buy some SMS balance.
2. In their dashboard, copy your **API key** and your **sender ID**:
   - **Non-masking** (a number like `8809617xxxxxx`): works straight away.
   - **Masking** (your shop name as sender): must first be approved by the operators through Bulk SMS BD,
     and masking SMS must be written in Bangla.
3. In their dashboard, **whitelist your server's IP address** (the IP of your VPS or hosting). Without
   this, every SMS fails with code 1032.
4. In E-Commerce Kit go to **Admin → Settings → SMS**, paste the API key and sender ID, press **Save**, then
   **Check balance** and **Send test**.
5. Choose which customer messages to send and edit their text (Bangla and English).

Your API key is stored encrypted in the database. It is never shown again, never sent to the browser
and never written to logs. Do not paste it in chats, screenshots or GitHub.

## What E-Commerce Kit sends

| Message | When | Can switch off |
|---|---|---|
| Verification code (OTP) | Checkout asks for a code (fraud rules) | No (needed for checkout) |
| Order placed / confirmed / shipped / delivered / cancelled | Order status changes | Yes, each one |

- Verification codes use the exact format Bulk SMS BD asks for: **`Your {Shop name} OTP is 123456`**.
  Other wording for OTPs can be delayed or blocked by operators.
- Bangla messages are sent as Unicode automatically (70 characters per SMS part; English 160).
- Each message is sent once per order and event. If Bulk SMS BD has a temporary problem (code 1005 or a
  network error) E-Commerce Kit tries again; other errors are not retried.
- Every message is listed under **Recent messages** on the same SMS settings page with its result. Verification codes are hidden there.

## Error codes

If an SMS fails, **Recent messages** on the SMS settings page shows the reason in plain words. The codes come from Bulk SMS BD:

| Code | Meaning | What to do |
|---|---|---|
| 202 | Sent successfully | — |
| 1001 | Invalid number | Check the customer's phone number |
| 1002 | Sender ID not correct or disabled | Copy the sender ID again from their dashboard |
| 1003 | Required fields missing | Fill in API key and sender ID |
| 1005 | Internal error at Bulk SMS BD | Nothing: E-Commerce Kit retries |
| 1006 | Balance validity expired | Recharge to extend validity |
| 1007 | Balance insufficient | Recharge |
| 1011 | User/API key not found | Copy the API key again |
| 1012 | Masking SMS must be in Bangla | Set message language to Bangla, or use a non-masking sender ID |
| 1013–1017 | Sender ID has no gateway or price on this API key | Contact Bulk SMS BD support |
| 1018 | Account disabled | Contact Bulk SMS BD support |
| 1019–1021 | Price or parent account problem | Contact Bulk SMS BD support |
| 1031 | Account not verified | Finish verification with Bulk SMS BD |
| 1032 | IP not whitelisted | Whitelist your server's IP in their dashboard |

## How it talks to Bulk SMS BD (for developers)

- Send: `POST https://bulksmsbd.net/api/smsapi` with `api_key`, `senderid`, `number` (`8801XXXXXXXXX`),
  `message`, `type` (`text` or `unicode`). The API answers HTTP 200 even on errors; the result is in
  `response_code` (202 = accepted).
- Balance: `GET https://bulksmsbd.net/api/getBalanceApi?api_key=…`.
- Code: `app/Domain/Messaging/Gateways/BulkSmsBdGateway.php`. Only one-to-one sends are used (one customer
  per message); the "many to many" bulk API is not needed for order messages.

## Using another SMS provider

Other providers are not built in because we have not tested them. A developer can add one without
touching the rest of the shop:

1. Create a class in `app/Domain/Messaging/Gateways/` that implements
   `App\Domain\Messaging\Contracts\SmsGateway` (`key()`, `isConfigured()`, `send()`). Return a failed
   `SmsResult` for provider errors instead of throwing; mark only temporary errors as retryable.
2. Choose it in `SmsService::gateway()` based on the `sms.driver` setting, and add its fields to the
   SMS settings page.
3. Add tests with `Http::fake()` like `tests/Feature/Messaging/SmsNotificationTest.php`.

Changing these core files can conflict with future E-Commerce Kit updates. If you add a provider that works
well, please send it as a pull request so everyone gets it.
