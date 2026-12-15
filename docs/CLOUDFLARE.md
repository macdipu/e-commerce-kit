# Cloudflare (recommended, free)

Cloudflare makes your shop faster in Bangladesh (pictures and scripts are served from nearby),
hides your server's IP and blocks many attacks. HelloSquare already trusts Cloudflare's addresses,
so it sees each visitor's real IP (needed for fraud checks and rate limits).

## Setup

1. Create a free account at cloudflare.com and **add your domain**. Cloudflare shows two
   nameservers: set them at the company where you bought the domain. Wait until Cloudflare says "Active".
2. **DNS**: add `A` records for `@` and `www` with your server IP. Turn the cloud **orange** (Proxied).
3. **SSL/TLS → Overview**: choose **Full (strict)**. Never "Flexible" (it causes redirect loops and
   leaves traffic to your server unencrypted).
4. **SSL/TLS → Origin Server → Create certificate** (keep the defaults, 15 years). On the server:

   ```sh
   sudo mkdir -p /etc/ssl/hellosquare
   sudo nano /etc/ssl/hellosquare/origin.pem    # paste the certificate, save
   sudo nano /etc/ssl/hellosquare/origin.key    # paste the private key, save
   cd /var/www/hellosquare && sudo HTTPS_MODE=cloudflare bash scripts/install.sh
   ```

5. **SSL/TLS → Edge Certificates**: turn on **Always Use HTTPS**. Turn on **HSTS** only after the shop
   works on HTTPS (it is hard to undo).
6. **Speed / Caching**: the defaults are fine. Do **not** add rules that cache whole pages: the cart,
   checkout and admin must never be cached.

## If you do not use Cloudflare

Run the installer with `letsencrypt` HTTPS: it gets a free certificate that renews automatically.
Your shop then works without Cloudflare, just a little slower far from the server.

## Common problems

| Problem | Fix |
|---|---|
| "Too many redirects" | SSL mode is "Flexible" → set **Full (strict)** |
| Error 526 | The origin certificate is missing or wrong: repeat step 4 |
| Error 521/522 | The server is off or the firewall blocks it: `sudo systemctl status nginx` |
| Every visitor seems to have the same IP | The orange cloud is off for that record, or traffic bypasses Cloudflare |
