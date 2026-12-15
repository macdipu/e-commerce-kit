# Install HelloSquare on shared hosting (cPanel)

No terminal and no coding needed. It takes about 10 minutes.

> For a VPS (your own server), use the one-command install in [INSTALLATION.md](../INSTALLATION.md) instead.
> A VPS is faster and connects your domain and HTTPS for you.

## What you need

- Hosting with **cPanel**, **PHP 8.3 or newer** and **MySQL or MariaDB**. Most Bangladeshi hosts have this.
- Your domain already pointing to that hosting.
- The latest `hellosquare-X.Y.Z.zip` from the project's GitHub **Releases** page. Use this ZIP, not "Source code": it already contains everything the shop needs.

## Step 1: Choose PHP 8.3

cPanel → **Select PHP Version** (or **MultiPHP Manager**) → choose **8.3** or **8.4** for your domain.
In the same place, under **Extensions**, make sure these are ticked: `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `bcmath`, `curl`, `fileinfo`.
(The setup page checks them for you too.)

## Step 2: Create the database

cPanel → **MySQL® Databases**:

1. **Create New Database**, for example `shop`. cPanel names it like `cpaneluser_shop`.
2. **Add New User** with a strong password. Write the password down.
3. **Add User To Database**: choose the user and the database, tick **ALL PRIVILEGES**, and press **Make Changes**.

## Step 3: Upload the shop

cPanel → **File Manager** → open `public_html` (or your domain's folder):

1. **Upload** the ZIP.
2. Right-click it → **Extract**. You get a folder named `hellosquare`.
3. Move everything **inside** `hellosquare` up into `public_html`. Use Select All → Move, and remember to show hidden files so `.htaccess` moves too.

**Better, if your host allows it:** keep the files outside `public_html` and point the domain's "Document Root" at the `public` folder. Both ways are safe. The included `.htaccess` blocks the private files when everything sits in `public_html`.

## Step 4: Open your website

Visit your domain. HelloSquare opens **Set up your shop**:

1. **Check hosting**: everything should show ✓. If something shows ✗, the page says how to fix it.
2. **Database**: type the database name, user and password from Step 2.
3. **Shop & owner**: type your shop name and create your owner account (email + password).
4. **Done**: the page shows your **private admin address**. Save it.

Only the browser that opened the setup first can finish it. To continue from another browser or device, the page asks for the **setup key**. It is in the file `storage/app/setup-key.txt`, which you can view in File Manager.

## Step 5: Add the cron job (important)

The last page shows one line like this:

```
* * * * * cd /home/cpaneluser/public_html && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

cPanel → **Cron Jobs** → Common Settings: **Once Per Minute** → paste the line into **Command** → **Add New Cron Job**.

Without it, order emails, SMS, courier status updates and cleanups will not run.

## After setup

- Sign in at your admin address, then go to **Settings** to add your logo, payment methods, SMS and couriers.
- **HTTPS:** turn on cPanel → **SSL/TLS Status** → **Run AutoSSL**, then use `https://` in Settings → Website.
- **Updates:** Admin → Updates installs new versions from inside the admin panel.
- **Keep a copy of `.env`** (File Manager → show hidden files). Its `APP_KEY` unlocks your saved API keys.

## Problems?

| What you see | What to do |
|---|---|
| "Please switch to PHP 8.3 or newer" | Step 1. |
| "HelloSquare cannot save its settings yet" | File Manager → set the folder's and `storage`'s permissions to 755. |
| "user name or password is not correct" | Check Step 2, especially **Add User To Database**. |
| A plain "500 error" page | Make sure the files from inside `hellosquare` were moved up, including `.htaccess`. |
| Photos you upload do not show | Normal on hosts that block folder links: the setup already saves photos in `public/storage`. Check that this folder exists. |
| Want to start over | Delete the `.env` file and empty the database tables (phpMyAdmin), then open the site again. |
