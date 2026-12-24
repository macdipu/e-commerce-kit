# Install E-Commerce Kit on your own server

Two ways, both without programming:

- **Your own server (VPS)** — one command, about 10 minutes. Below.
- **Shared hosting (cPanel)** — upload a ZIP and follow the setup page: [guides/SHARED_HOSTING.md](guides/SHARED_HOSTING.md).

Everything business-specific (name, phone, payment, courier, SMS, pixels) is **yours**: you enter it
in the admin panel after installing. Nothing from the E-Commerce Kit author is built in.

## What you need

| Item | Notes |
|---|---|
| A VPS with **Debian 13** (or 12), **1 GB RAM** or more, 20 GB disk | Any provider. Choose a data centre close to your customers. |
| A domain name — optional at first | You can start without one and connect it later from the admin panel. |

> New to servers? [guides/ALIBABA_CLOUD.md](guides/ALIBABA_CLOUD.md) walks through every click on
> Alibaba Cloud, from buying the server to a working shop.

## 1. Connect to the server

On Windows use the "Terminal" app, on Mac "Terminal":

```sh
ssh root@YOUR_SERVER_IP
```

## 2. Run the one-line installer

```sh
curl -fsSL https://raw.githubusercontent.com/macdipu/e-commerce-kit/main/scripts/get.sh | sudo bash
```

It downloads the latest release and checks it is not damaged (without a published release it takes the newest code from
GitHub and builds it on the server, which needs a few more minutes), and asks a few questions (press **Enter**
to accept each suggestion):

| Question | What to answer |
|---|---|
| Shop address | Press Enter: the shop starts at `https://YOUR-IP.sslip.io` with free HTTPS. Or type your domain if it already points to this server. |
| HTTPS | Press Enter (`letsencrypt`). Use `cloudflare` only with Cloudflare's orange cloud ([CLOUDFLARE.md](CLOUDFLARE.md)). |
| Admin panel address | Press Enter for a random one like `office-3f9a2c`, or choose a word only you know. |
| Name, email, password | Your first **Super Admin** account. Use a strong password. |

It then installs and tunes everything for a small server: PHP 8.4, MariaDB, Nginx, HTTPS, a swap file,
the firewall, the background worker, the scheduler and nightly backups. It creates a random database
password for you. If anything fails, it says what to do; fix it and run the same command again.

Installing without questions (for example from a cloud "user data" box): the installer picks every
suggestion, makes a strong password and prints it at the end (also saved in `/root/ecom-admin.txt`).

## 3. Connect your own domain (whenever you are ready)

1. Where you bought the domain (or in Cloudflare) add an **A record**: `@` → your server's IP (and `www` if you like).
2. Wait 5–30 minutes.
3. Admin → **Settings → Website & domain → Connect your own domain**, type `myshop.com`, press **Connect**.
   The server points itself at the domain and gets free HTTPS within about a minute; the admin panel then
   opens on the new address.

## 4. Set up your shop (admin panel)

Open the admin address the installer printed and sign in. Then, in this order:

1. **Settings → Business**: shop name, phone, address, logo, colours.
2. **Settings → Delivery & checkout**: your delivery charges.
3. **Catalog → Categories, Products**: add what you sell.
4. **Marketing → Pages**: check the starter About/Policy pages and change them to fit your shop.
5. **Settings → Payments / Couriers / SMS / Tracking & pixels / AI assistant**: connect **your own**
   accounts, see [CONFIGURATION.md](CONFIGURATION.md). Each page has a test button.
6. **Team → Employees**: add staff with only the permissions they need.

Your shop starts in **production mode**: no sample products, real payments only, pixels active.

## For developers: install from a git copy

```sh
curl -fsSL https://raw.githubusercontent.com/macdipu/e-commerce-kit/main/scripts/get.sh | sudo ECOM_GIT=https://github.com/YOUR-NAME/e-commerce-kit.git bash
```

A git copy builds the CSS/JS on the server and is updated with `scripts/deploy.sh` ([DEPLOYMENT.md](DEPLOYMENT.md)).

## Try it first on your computer (optional)

For testing or development (Windows, Mac or Linux with PHP 8.3+, Composer, Node 20+, MariaDB):

```sh
git clone https://github.com/YOUR-GITHUB-NAME/e-commerce-kit.git && cd e-commerce-kit
composer install
cp .env.example .env          # set DB_DATABASE, DB_USERNAME, DB_PASSWORD
php artisan key:generate
php artisan ecom:install --demo   # APP_MODE=demo adds sample products and staff; DEMO_SHOP=food, toys or clothing
npm install && npm run build
php artisan serve             # open http://127.0.0.1:8000
```

Demo staff log in at `/admin` with `super-admin@demo.ecom.test` / `demo-password`.
Demo mode never sends pixels, SMS or real payments.

## Try it with Docker (development only)

Needs only Docker and `make`; no PHP, Node or MariaDB on your computer. Never use this on a live server.

```sh
make up      # first run takes a few minutes; then open http://localhost:8000
make         # list all the other commands
```

Demo staff log in at `/admin` with `super-admin@demo.ecom.test` / `demo-password`.
The database is also reachable at `127.0.0.1:3307`. If a port is taken, run for example
`APP_PORT=8080 make up` (also `VITE_PORT`, `FORWARD_DB_PORT`). If you already have a `.env`, it is
used as it is, except for the database server, user and password.

## Next

- Updating to a new version: [DEPLOYMENT.md](DEPLOYMENT.md)
- Backups: [BACKUP.md](BACKUP.md)
- Something wrong: [TROUBLESHOOTING.md](TROUBLESHOOTING.md)
