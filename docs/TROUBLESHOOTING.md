# Troubleshooting

Start with the health check. It explains problems in plain words:

```sh
cd /var/www/hellosquare && php artisan hellosquare:doctor
```

Logs: application `storage/logs/laravel.log` · web server `/var/log/nginx/error.log` ·
installer `/var/log/hellosquare-install.log` · backups `/var/log/hellosquare-backup.log`.

## The shop does not open

| You see | Check |
|---|---|
| "500 Server Error" | `tail -50 storage/logs/laravel.log`. Often a wrong `.env` value; after fixing it run `php artisan optimize && sudo systemctl reload php8.4-fpm && php artisan queue:restart`. |
| "502 Bad Gateway" | PHP is not running: `sudo systemctl restart php8.4-fpm` |
| "Too many redirects" (Cloudflare) | SSL mode must be Full (strict): [CLOUDFLARE.md](CLOUDFLARE.md) |
| Page without styles | CSS was not built: `npm ci && npm run build` |
| I changed `.env` but nothing changed | `php artisan optimize && sudo systemctl reload php8.4-fpm && php artisan queue:restart` |
| Pictures do not show | `php artisan storage:link`, and check the folder owner: `sudo chown -R www-data storage/app/public` |
| "Service unavailable / back soon" stays | An update stopped halfway: `php artisan up`, then run `scripts/deploy.sh` again |

## Things happen late or never

SMS, courier bookings and tracking events are sent by the **background worker**; automatic order
updates by the **scheduler**.

```sh
sudo systemctl status hellosquare-queue      # should be "active (running)"
sudo systemctl restart hellosquare-queue
cat /etc/cron.d/hellosquare                  # scheduler line must exist
php artisan queue:failed                     # jobs that failed, with reasons
```

## Integrations

| Problem | Check |
|---|---|
| SMS not delivered | Settings → SMS → test send and the SMS log. Balance? IP whitelisted? Masking sender ID registered? |
| Payment stays "pending" | The order page has "Check status with gateway". Sandbox keys on a live store (or the reverse) are the most common mistake. |
| Courier booking fails | Settings → Couriers → test connection. Is the customer's address complete? |
| Purchases missing in Meta/TikTok/GA4 | Settings → Tracking & pixels → server events list shows errors. Are you in demo mode (`APP_MODE=demo` never sends)? Use the platform's test event code. |
| AI assistant gives normal search results | Settings → AI assistant → Try it. Key and model correct? Monthly limit reached? |

## I forgot the admin password

Another admin can set a new one (Employees → the person). If nobody can get in, on the server run
`php artisan hellosquare:rescue-admin you@example.com` (see [Accounts and recovery](guides/ACCOUNTS_AND_RECOVERY.md#locked-out-of-the-admin)).

## The server runs out of memory

`free -m` and `htop`. Lower `pm.max_children` in `/etc/php/8.4/fpm/pool.d/hellosquare.conf` by 1–2,
then `sudo systemctl restart php8.4-fpm`. See [PERFORMANCE.md](PERFORMANCE.md).

## Still stuck

Collect the output of `php artisan hellosquare:doctor` and the last lines of the logs (remove phone
numbers and keys) and open an issue on GitHub. Security problems: report privately, see
[SECURITY.md](../SECURITY.md).
