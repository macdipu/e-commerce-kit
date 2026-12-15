#!/usr/bin/env bash
# =============================================================================
#  Update a HelloSquare shop to the newest code.
#  Run on the server:   cd /var/www/hellosquare && sudo bash scripts/deploy.sh
#
#  Takes a backup first, shows a short "back soon" page while updating, and
#  brings the shop back even if something fails. Your .env and uploads are kept.
# =============================================================================
set -Eeuo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP_VERSION="${PHP_VERSION:-8.4}"
BRANCH="${BRANCH:-main}"

[[ $EUID -eq 0 ]] || { echo "Please run with sudo: sudo bash scripts/deploy.sh"; exit 1; }
APP_USER="$(stat -c '%U' "$APP_DIR/artisan")"
as_app() { sudo -u "$APP_USER" -H bash -c "cd '$APP_DIR' && $*"; }

DOWN=0
finish() {
  local code=$?
  if (( DOWN )); then as_app "php artisan up" || true; fi
  if (( code != 0 )); then
    echo
    echo "✗ The update stopped (see the message above). The shop is back online."
    echo "  Database changes run inside migrations; if one failed, restore the backup made a minute ago:"
    echo "  docs/BACKUP.md → Restore."
  fi
}
trap finish EXIT

echo "==> Backup before updating"
bash "$APP_DIR/scripts/backup.sh"

echo "==> Getting the new code ($BRANCH)"
as_app "git fetch --quiet origin '$BRANCH'"
if [[ -n "$(as_app "git status --porcelain --untracked-files=no")" ]]; then
  echo "✗ Files in $APP_DIR were changed by hand (git status shows them). Commit or undo those changes first."
  exit 1
fi

echo "==> Maintenance mode"
as_app "php artisan down --retry=30 --refresh=15"
DOWN=1

as_app "git merge --ff-only --quiet 'origin/$BRANCH'"
echo "==> PHP packages"
as_app "composer install --no-dev --optimize-autoloader --no-interaction --quiet"
echo "==> CSS and JavaScript"
as_app "npm ci --ignore-scripts --no-audit --no-fund --loglevel=error && npm run build >/dev/null"
echo "==> Database changes"
as_app "php artisan migrate --force"
as_app "php artisan hellosquare:sync-permissions >/dev/null"
echo "==> Caches"
as_app "php artisan optimize:clear >/dev/null && php artisan optimize >/dev/null"
chmod -R ug+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
setfacl -R -m u:www-data:rwX -m d:u:www-data:rwX -m u:"$APP_USER":rwX -m d:u:"$APP_USER":rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" 2>/dev/null || true

# Keep the root helper (domain + HTTPS changes from the admin panel) in step with the code.
if [[ -f /etc/hellosquare/install.conf ]]; then
  install -m 0755 -o root -g root "$APP_DIR/scripts/server-helper.sh" /usr/local/sbin/hellosquare-helper
  # Re-write the Nginx site so web server fixes that come with an update take effect.
  /usr/local/sbin/hellosquare-helper refresh || echo "  ! Could not refresh the Nginx site (the shop keeps its current one)."

  # Same for the nightly backup: root's cron runs a root-owned COPY in /usr/local/sbin, never the
  # file in this folder (the app user can edit that one). This folder's path is written into the copy.
  BACKUP_COPY="$(mktemp)"
  APP_DIR_LINE="APP_DIR=$(printf '%q' "$APP_DIR")"   # %q = written so bash reads it back exactly
  APP_DIR_LINE="$APP_DIR_LINE" awk '/^APP_DIR=/ && !done { print ENVIRON["APP_DIR_LINE"]; done = 1; next } { print }' \
    "$APP_DIR/scripts/backup.sh" > "$BACKUP_COPY"
  if grep -qxF -- "$APP_DIR_LINE" "$BACKUP_COPY" && bash -n "$BACKUP_COPY"; then
    install -m 0755 -o root -g root "$BACKUP_COPY" /usr/local/sbin/hellosquare-backup
    # Servers installed before this change: point the nightly cron line at the root-owned copy.
    if [[ -f /etc/cron.d/hellosquare ]]; then
      sed -i -E 's#^(30 3 \* \* \* root )[^ ]*/scripts/backup\.sh #\1/usr/local/sbin/hellosquare-backup #' /etc/cron.d/hellosquare
    fi
  else
    echo "  ! Could not prepare the root-owned backup script; the nightly backup was left as it is."
  fi
  rm -f "$BACKUP_COPY"
fi

echo "==> Restarting PHP and the queue worker"
systemctl reload "php${PHP_VERSION}-fpm"
as_app "php artisan queue:restart >/dev/null"

as_app "php artisan up"
DOWN=0
echo
echo "✓ Updated to $(as_app "git log -1 --format='%h %s'")"
