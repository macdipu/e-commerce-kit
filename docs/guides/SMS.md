# SMS

E-Commerce Kit sends order SMS (order placed, confirmed, shipped, delivered, cancelled) and checkout verification codes (OTP).
**No SMS company is built in.** In **Admin → Settings → SMS** you make your own list: add any company that has a web API, from
Bangladesh or global, and as many as you like (up to 20).

## Your list

- **Order**: the first provider that is on is used. Move them with the arrows.
- **On / off**: the switch on each line. It works at once.
- **If one fails, use the next provider**: on by default. When a provider refuses a message or does not answer, the next one gets
  it. A provider that does not answer is tried last for 5 minutes.
- **Delete** also deletes the saved key.

If a provider sent an SMS but its answer got lost on the way, the next provider sends it again: the customer may get it twice.
Switch "use the next provider" off if you do not want that.

## Add a provider

Open the provider's API page and look for the example of **sending one SMS**. Then **Settings → SMS → Add provider**:

| Box | What to write | Example |
|---|---|---|
| Name | Your own name for it | `My SMS company` |
| Sender ID | The number or brand they gave you | `MYSHOP` |
| API key, token or username | Stored encrypted | |
| Second secret or password | Only if they gave you two | |
| API address | Must start with `https://` | `https://api.example.com/send` |
| How it is sent | POST as a form, POST as JSON, or GET | |
| Fields | One per line: their name = our tag | `to = {phone88}` |
| Headers | Only if they ask for one | `Authorization = Bearer {api_key}` |
| Text in the answer when it worked | Words that are only in a good answer | `"status":"success"` |

| Tag | Becomes |
|---|---|
| `{phone}` `{phone88}` `{phoneplus}` | `01XXXXXXXXX`, `8801XXXXXXXXX`, `+8801XXXXXXXXX` |
| `{message}` | The text |
| `{type}` | `text`, or `unicode` when the text has Bangla letters |
| `{sender}` | The sender ID |
| `{api_key}` `{api_secret}` | The two secrets |
| `{basic_auth}` | Both secrets together, for "Basic" sign-in |

Press **Save**, then **Send test**, and **check that the phone really got it**. If not, the provider's answer is under Recent messages.

### Three common kinds

**Key in the fields** (usual in Bangladesh), sent as a form:

```
api_key = {api_key}
senderid = {sender}
number = {phone88}
message = {message}
type = {type}
```

**Key in a header** (many global companies), sent as JSON. Header: `Authorization = Bearer {api_key}`

```
from = {sender}
to = {phoneplus}
text = {message}
```

For JSON inside JSON use dots: `messages.0.to = {phoneplus}`.

**Account and secret ("Basic auth")**, sent as a form. Header: `Authorization = Basic {basic_auth}`. The account often is in the
address too: `https://api.example.com/Accounts/{api_key}/Messages.json`

### Good to know

- Always write `{api_key}` in the fields, never the key itself: only the key boxes are encrypted.
- The success text matters: many providers answer "200 OK" to a message they refused. Copy the words from their example of a good
  answer; do not use a short word such as `ok`. Spaces and capital letters do not matter. Several are possible, with `|` between
  them: `"status":"queued" | "status":"accepted"`.
- If they have an IP whitelist, add your server's IP address to it.
- A **masking** sender ID (your shop name) must be approved by the operators first; a normal number works straight away.
- After changing to another website the keys must be typed again, so an old key is never sent to a new company.
- It does not fit providers that need a login step before each message, a signed request, XML, or a special port.
- Customers' phone numbers are Bangladeshi mobile numbers, whichever provider sends the SMS.

Your keys are never shown again, never sent to the browser and never written to logs. Do not paste them in chats, screenshots or
GitHub.

## What E-Commerce Kit sends

| Message | When | Can switch off |
|---|---|---|
| Verification code (OTP) | Checkout asks for a code (fraud rules) | No (needed for checkout) |
| Order placed / confirmed / shipped / delivered / cancelled | Order status changes | Yes, each one |

- Verification codes use the format SMS companies in Bangladesh ask for: **`Your {Shop name} OTP is 123456`**.
  Other wording for OTPs can be delayed or blocked by operators.
- Bangla messages are sent as Unicode automatically (70 characters per SMS part; English 160).
- Each message is sent once per order and event. After a temporary problem (a network error, or the provider's server is down) E-Commerce Kit tries again; other errors are not retried.
- Every message is listed under **Recent messages** on the same SMS settings page with its result. Verification codes are hidden there.

## For developers

- `AccountList` keeps the list, `SmsProviders` decides the order, `HttpSmsGateway` sends, `SmsService` tries one after the other.
- For a provider the form does not fit, write a class with the `SmsGateway` contract and return it from `SmsProviders::gateway()`.
  Return a failed `SmsResult` instead of throwing, mark only temporary errors as retryable, and clean the answer (`CleansAnswers`):
  it may repeat a verification code.
- Tests: `tests/Feature/Messaging/SmsProvidersTest.php`.
