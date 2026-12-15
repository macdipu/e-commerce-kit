# Backup and restore

## What is backed up

`scripts/backup.sh` saves, in `/var/backups/hellosquare/<date>/`:

| File | Contains |
|---|---|
| `database.sql.gz` | Orders, customers, products, settings, pages, reviews… |
| `uploads.tar.gz` | Product pictures, banners, logo, review photos |
| `env.txt` | Your `.env`, including `APP_KEY`, which unlocks the API keys saved in the admin panel |
| `SHA256SUMS` | Checksums to confirm the files are intact |

It runs **every night at 03:30** and **before every update**. Backups older than 14 days are deleted
(change with `BACKUP_KEEP_DAYS`).

Backups contain customer phone numbers and addresses and your secret keys: keep them private.

## Keep a copy somewhere else

A backup on the same server is lost if the server is lost. At least weekly, copy it to your computer:

```sh
# On your computer (Windows Terminal / Mac Terminal):
scp -r root@YOUR_SERVER_IP:/var/backups/hellosquare ./hellosquare-backups
```

Or use a tool such as `rclone` to copy `/var/backups/hellosquare` to Google Drive or S3 automatically.

## Make a backup now

```sh
sudo bash /var/www/hellosquare/scripts/backup.sh
```

## Restore

On the same server, or a new one after running `scripts/install.sh`:

```sh
cd /var/www/hellosquare
B=/var/backups/hellosquare/2026-12-24_0330          # the backup you want
( cd "$B" && sha256sum -c SHA256SUMS )              # must say OK

sudo -u www-data php artisan down
# Database (asks for the DB password from .env)
gunzip < "$B/database.sql.gz" | mariadb -u "$(grep ^DB_USERNAME= .env | cut -d= -f2)" -p "$(grep ^DB_DATABASE= .env | cut -d= -f2)"
# Pictures
sudo tar -xzf "$B/uploads.tar.gz" -C storage/app
sudo chown -R www-data:www-data storage/app/public
# On a NEW server only: bring back the old APP_KEY so saved API keys work again
grep ^APP_KEY= "$B/env.txt"                         # copy this line into .env
sudo -u www-data php artisan optimize
sudo -u www-data php artisan up
```

Test a restore once on a spare server, so you know it works before you need it.
