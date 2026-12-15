# Product page design and short links

Give one product its own page: your own text, pictures, HTML code and CSS, plus a short link for ads.
The normal product page (photos, price, Add to cart / Buy now) always stays, so orders keep working.

## Short link (custom URL)
1. Admin → Products → open the product.
2. In the **Search engine (SEO)** card fill **Short link**, e.g. `eid-panjabi`.
3. Save. The product now opens at `https://your-shop.com/eid-panjabi` (and still at `/products/<url-name>`).

Rules: lowercase English letters, numbers and dashes. Words the shop already uses (cart, checkout, shop, admin …)
are refused. If you change the URL name or the short link later, the old link keeps working and opens the product.

## Design the page
1. Open the product and click **Design this product's page** (under the shop preview on the right).
   Staff need the permission "Design product pages" (Roles & permissions → Catalog).
2. Add blocks: **Text**, **Picture** (upload JPG/PNG/WebP), **HTML code**, **Order button**. Move them with Up/Down.
3. Choose **Where your blocks go**: instead of the description, under it, or right under the photos and price.
4. Optional: **CSS for your blocks** (only changes your blocks; the whole box is `.hs-page`), **Hide** parts such as
   reviews or related products for this product only.
5. **Save design**, then **View page**.

### HTML code: what works
Any HTML with `style`, `class` and `id`; pictures; `<video>`; embeds from YouTube, Facebook, Vimeo, TikTok and
Google Maps. Removed for safety: `<script>`, `onclick`-style attributes, forms and `<style>` tags (put CSS in the CSS
box). Facebook / TikTok / Google pixels go in Settings → Tracking, not here.

An order button with the link `#buy` scrolls the shopper to the price and order buttons.

### Advanced: CSS for the whole product page
Changes anything on this one product's page (e.g. the buy buttons). If the page ever looks broken, open it with
`?safe-mode=1` at the end of the address: it shows the page without your design so you can fix or empty the box.
Switching off **Use my design** also brings back the normal page without deleting anything.
