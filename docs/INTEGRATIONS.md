# Connecting your own accounts

Each service below needs **your own** merchant or developer account. E-Commerce Kit never shares keys
between shops. Paste keys in the admin page named in each section (or `.env`, see
[CONFIGURATION.md](CONFIGURATION.md)), save, then use the page's **test** button.

Technical details and sources: [docs/research/](research/). Items marked *unverified* there
could not be confirmed from public documentation: test them with the provider's sandbox first.

> Status: the code for every integration is tested against fake versions of each service.
> Live accounts have not been tested by the E-Commerce Kit author yet. Start in sandbox/test mode.

## Payments — Settings → Payments

| Gateway | What you need | Where it comes from |
|---|---|---|
| **bKash (Tokenized Checkout)** | Username, password, app key, app secret (sandbox and live) | bKash merchant account; credentials come from bKash after approval. Live address is given by bKash. |
| **SSLCommerz** | Store ID, store password | Free sandbox store: developer.sslcommerz.com/registration. Live: after SSLCommerz approves your site (needs policy pages and contact details, which E-Commerce Kit's starter pages cover). For refunds, SSLCommerz must whitelist your server IP. |
| **aamarPay** | Store ID, signature key | aamarPay merchant panel. Public sandbox credentials exist in aamarPay's docs. Refunds are done in the aamarPay panel. |
| **Manual Send Money** | Your bKash/Nagad/Rocket personal or agent number | You. Customers send money and type the TrxID; staff approve it after checking the wallet. |

Payments are only marked paid after E-Commerce Kit checks with the gateway server-to-server.

## Couriers — Settings → Couriers

| Courier | What you need |
|---|---|
| **Steadfast** | API key and secret key from the Steadfast merchant panel (API section). The same keys power the official fraud check. Copy the webhook address shown on the settings page into Steadfast. |
| **Pathao** | Client ID, client secret, merchant username/password and store ID (Pathao merchant panel / Pathao support). |
| **Carrybee** | Book, track, cancel and delivery updates (official API v2). Needs Client ID, Client Secret and Client Context from Carrybee's API Credentials page; choose the pickup store after Test connection. |

## SMS — Settings → SMS

**Bulk SMS BD** ([bulksmsbd.net](https://bulksmsbd.net/)) is the only SMS provider built in. We are not
sponsored by them: it is the provider we have used and tested end to end with E-Commerce Kit. API key and
sender ID from your Bulk SMS BD account; whitelist your server's IP in their panel. A **masking** sender ID
(your shop name) must be registered with operators first; a non-masking number works without registration.
Use the test-send button. Full guide, error codes and how to add another provider: [guides/SMS.md](guides/SMS.md).

## Ads and analytics — Settings → Tracking & pixels

| Platform | Values | Where |
|---|---|---|
| Meta (Facebook/Instagram) | Pixel ID, Conversions API access token, test event code | Meta Events Manager → your data source → Settings |
| Google Analytics 4 | Measurement ID (`G-…`), Measurement Protocol API secret | GA4 Admin → Data streams → your web stream |
| Google Ads | Conversion ID (`AW-…`), purchase conversion label | Google Ads → Goals → Conversions → your purchase action → tag setup |
| Google Tag Manager | Container ID (`GTM-…`) | tagmanager.google.com |
| TikTok | Pixel ID, Events API access token, test event code | TikTok Ads Manager → Events → Web events |
| Microsoft Clarity | Project ID | clarity.microsoft.com → Settings |

Use each platform's **test event code** while checking, then remove it. "Purchase" is sent only for
real orders: cash-on-delivery when placed (or when confirmed, your choice) and online payments only
after verification. Server-side events and their status are listed on the same page.

### What is reported, and to whom

One list in code (`App\Domain\Tracking\Tracking::EVENTS`) names every shop event on each platform. The browser
pixel and the shop's server both send the event with the same id, so each platform counts it once.

| When | Meta | GA4 / GTM | TikTok |
|---|---|---|---|
| Any page opens | PageView | (counted by the tag) | (counted by the pixel) |
| A category or the shop list opens | ViewCategory (custom) | view_item_list | — |
| A search | Search | search | Search |
| A product or landing page opens | ViewContent | view_item | ViewContent |
| A size / colour is picked | CustomizeProduct | — | CustomizeProduct |
| The heart is tapped | AddToWishlist | add_to_wishlist | AddToWishlist |
| Add to cart (product page, card, bundle, "bought together") | AddToCart | add_to_cart | AddToCart |
| A line is taken out of the cart | RemoveFromCart (custom) | remove_from_cart | — |
| The cart page opens | ViewCart (custom) | view_cart | — |
| Checkout opens, or a landing page order form is started | InitiateCheckout | begin_checkout | InitiateCheckout |
| A valid phone number is typed (once per number) | Lead | generate_lead | SubmitForm |
| The delivery district is chosen | AddShippingInfo (custom) | add_shipping_info | — |
| The online payment page opens | AddPaymentInfo | add_payment_info | AddPaymentInfo |
| An order is placed but does not count as a Purchase yet | OrderPlaced (custom) | order_placed | — |
| A real order (see above) | Purchase | purchase (+ Google Ads conversion) | Purchase |
| A refund | Refund (custom, server only) | refund | — |
| A customer account is created | CompleteRegistration | sign_up | CompleteRegistration |
| A call, WhatsApp or Messenger link is tapped | Contact | contact | Contact |

- **Matching details (Meta "Event Match Quality").** Sent with every server event when known: phone (digits with
  country code, `8801…`), e-mail, first and last name, district and thana as city, division as state, country,
  the customer id and a per-browser id as external ids (all SHA-256 hashed), and, never hashed, the shopper's IP
  address, browser, `_fbp` and `_fbc`. `_fbc` is made by the server the moment an ad click (`fbclid`) arrives and
  is kept with the order, so a Purchase confirmed days later still carries the click.
- **Google.** Consent is declared as given before the tag runs (the tag only loads after consent when the shop
  asks for it). Enhanced-conversion details are set as hashes (phone as `+8801…`). `gclid`, `gbraid` and `wbraid`
  are kept with the visit and the order.
- **TikTok.** The pixel is told who the shopper is (`identify`, hashes only); `ttclid` and `_ttp` go with server
  events.
- **Not built:** uploading confirmed orders to Google Ads as offline conversions (Google's Data Manager API). Until
  then, with "Purchase when confirmed", Google Ads should import the GA4 `purchase` key event, which the server
  sends on confirmation inside the shopper's original visit.
- A landing page whose tracking is switched off sends none of these.

## AI assistant (optional) — Settings → AI assistant

- **Claude (Anthropic)**: an API key from console.anthropic.com. Leave "Model" empty for the default,
  or enter another Claude model id.
- **OpenAI-compatible** (OpenAI, OpenRouter, Groq, a local Ollama…): API key, model name and API address.

Set a monthly limit; after it, shoppers simply see normal search results.
