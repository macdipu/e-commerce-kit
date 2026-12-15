# Connecting your own accounts

Each service below needs **your own** merchant or developer account. HelloSquare never shares keys
between shops. Paste keys in the admin page named in each section (or `.env`, see
[CONFIGURATION.md](CONFIGURATION.md)), save, then use the page's **test** button.

Technical details and sources: [docs/research/](research/). Items marked *unverified* there
could not be confirmed from public documentation: test them with the provider's sandbox first.

> Status: the code for every integration is tested against fake versions of each service.
> Live accounts have not been tested by the HelloSquare author yet. Start in sandbox/test mode.

## Payments — Settings → Payments

| Gateway | What you need | Where it comes from |
|---|---|---|
| **bKash (Tokenized Checkout)** | Username, password, app key, app secret (sandbox and live) | bKash merchant account; credentials come from bKash after approval. Live address is given by bKash. |
| **SSLCommerz** | Store ID, store password | Free sandbox store: developer.sslcommerz.com/registration. Live: after SSLCommerz approves your site (needs policy pages and contact details, which HelloSquare's starter pages cover). For refunds, SSLCommerz must whitelist your server IP. |
| **aamarPay** | Store ID, signature key | aamarPay merchant panel. Public sandbox credentials exist in aamarPay's docs. Refunds are done in the aamarPay panel. |
| **Manual Send Money** | Your bKash/Nagad/Rocket personal or agent number | You. Customers send money and type the TrxID; staff approve it after checking the wallet. |

Payments are only marked paid after HelloSquare checks with the gateway server-to-server.

## Couriers — Settings → Couriers

| Courier | What you need |
|---|---|
| **Steadfast** | API key and secret key from the Steadfast merchant panel (API section). The same keys power the official fraud check. Copy the webhook address shown on the settings page into Steadfast. |
| **Pathao** | Client ID, client secret, merchant username/password and store ID (Pathao merchant panel / Pathao support). |
| **Carrybee** | Book, track, cancel and delivery updates (official API v2). Needs Client ID, Client Secret and Client Context from Carrybee's API Credentials page; choose the pickup store after Test connection. |

## SMS — Settings → SMS

**Bulk SMS BD** ([bulksmsbd.net](https://bulksmsbd.net/)) is the only SMS provider built in. We are not
sponsored by them: it is the provider we have used and tested end to end with HelloSquare. API key and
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

## AI assistant (optional) — Settings → AI assistant

- **Claude (Anthropic)**: an API key from console.anthropic.com. Leave "Model" empty for the default,
  or enter another Claude model id.
- **OpenAI-compatible** (OpenAI, OpenRouter, Groq, a local Ollama…): API key, model name and API address.

Set a monthly limit; after it, shoppers simply see normal search results.
