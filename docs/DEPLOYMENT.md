# Updating your shop

## Get a new HelloSquare version into your copy

On GitHub, open **your** copy of the repository and click **Sync fork** (or merge the new release
into your `main` branch). Read [CHANGELOG.md](../CHANGELOG.md) first for anything you must do.

If you changed code yourself, keep your changes on your own branch and merge carefully.
Changes made in the admin panel (settings, products, pages) live in the database and are never
touched by updates.

## Update the server

```sh
ssh root@YOUR_SERVER_IP
cd /var/www/hellosquare
sudo bash scripts/deploy.sh
```

The update script:

1. makes a backup (database, uploads, `.env`),
2. shows customers a short "back soon" page,
3. gets the new code, installs packages, builds CSS/JS,
4. applies database changes and updates permissions,
5. refreshes caches, restarts PHP and the background worker,
6. puts the shop back online, even if a step failed.

It refuses to run if files on the server were edited by hand (so nothing is overwritten).
Use `BRANCH=other-branch sudo -E bash scripts/deploy.sh` to deploy a different branch.

## After updating

- Open the shop and the admin panel once.
- `php artisan hellosquare:doctor` checks the important settings.
- If something is wrong, restore the backup from before the update: [BACKUP.md](BACKUP.md).

## Servers managed by hand

What the scripts do, step by step, for people who prefer to run commands themselves:

```sh
php artisan down
git pull --ff-only
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan hellosquare:sync-permissions
php artisan optimize
sudo systemctl reload php8.4-fpm
php artisan queue:restart
php artisan up
```

Needed services: PHP 8.3+ FPM with OPcache, MariaDB 10.11+ (11.8 recommended), Nginx (root =
`public/`), a queue worker (`php artisan queue:work`), and cron running `php artisan schedule:run`
every minute. Example configuration: `scripts/install.sh`.
