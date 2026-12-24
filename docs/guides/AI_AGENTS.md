# AI assistants and shopping agents

People now ask ChatGPT, Claude, Gemini or Perplexity "find me a good honey shop" or "order a gift for my
mother". This page explains what E-Commerce Kit does so your shop can be found and used by those assistants, and
what it cannot do.

Everything here is switched in **Settings → Website & domain → AI assistants and agents**.

## What your shop offers to assistants

| Address | What it is |
|---|---|
| `/robots.txt` | Tells search engines and AI assistants they may read the shop. Cart, checkout and order pages stay closed. |
| `/llms.txt` | A short plain-text map of the shop: what you sell, categories, best sellers, information pages, how to order. |
| `/products/<name>.md` | Each product as plain text (price, stock, options, description). |
| `/agent/v1` | The ordering API: search products, get a price, place a cash-on-delivery order. Described for programs at `/agent/v1/openapi.json`. |
| `/agent/mcp` | The same actions as an MCP connector. In Claude or ChatGPT, add a custom connector with this address. |

Product pages also carry "structured data" (price in BDT, stock for every option, rating, reviews, breadcrumbs),
which Google and the AI search engines read.

## The three switches

1. **Let AI agents look up products.** On by default. Off closes `/agent/v1`, `/agent/mcp` and the agent part of
   `/llms.txt`. Only public product facts are shown; never customers or orders.
2. **Let AI agents place orders for customers.** On by default. Cash on delivery only.
3. **Let AI companies learn from your pages.** On by default. Off tells training crawlers (GPTBot, ClaudeBot,
   Google-Extended and others) to stay away. It does not hide you from AI search: the assistants that answer
   shoppers are always allowed.

"Let search engines index the shop" (same page) must be on, or nothing above is published.

## How an agent order works

1. The assistant finds products and asks the shop for the exact total (the shop computes price, discount and
   delivery charge; the assistant cannot change them).
2. It shows the total to the person. It may order only after the person says yes.
3. The shop runs the same fraud check as your checkout page:
   - low risk: the order is placed;
   - the check wants the phone verified: an SMS code goes to the customer, who reads it to the assistant;
   - cash on delivery is not allowed for that number: no order is made and the person is sent to the website.
4. The order appears in **Orders** with a purple **AI agent** badge and the assistant's name (for example
   "AI agent · Claude"). Confirm it by phone like any other order.

The same order limits per connection and per phone number apply as on the checkout page.

## What to expect, honestly

- The assistant's name is what the assistant tells us. It is a label, not proof.
- Agents that drive the customer's own browser (for example an assistant inside Chrome) look like a normal
  visitor. Their orders arrive as normal website orders. Some agent browsers say who they are; those orders get
  the badge too.
- No one can promise that an assistant will recommend your shop. What helps most is ordinary good practice:
  clear product names, a real description with size, weight and ingredients, honest prices and stock, real
  reviews, and other websites mentioning your shop.
- In-chat checkout inside ChatGPT, Gemini or Copilot is not available to shops in Bangladesh today (those
  programmes need a US shop or card payments through their partners). The open ordering API above is what a
  cash-on-delivery shop can offer now.
- If your domain is behind Cloudflare or another firewall with "block AI bots" switched on, assistants cannot
  reach the shop whatever these switches say. Check that setting in your Cloudflare dashboard.

## Try it yourself

Open `https://<your-shop>/llms.txt` and `https://<your-shop>/agent/v1/products?q=honey` in a browser. In Claude:
Settings → Connectors → Add custom connector → `https://<your-shop>/agent/mcp`, then ask "what does this shop
sell?".
