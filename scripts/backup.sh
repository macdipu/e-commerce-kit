#!/usr/bin/env bash
# =============================================================================
#  Back up a HelloSquare shop: database + uploaded images + .env.
#  Runs every night at 03:30 (added by scripts/install.sh) and before each update.
#  Manual run:  sudo bash scripts/backup.sh
#
#  Backups go to /var/backups/hellosquare (BACKUP_DIR) and are kept 14 days
#  (BACKUP_KEEP_DAYS). Copy them OFF the server too — see docs/BACKUP.md.
#  The .env file is included because it holds APP_KEY, which unlocks the API
#  keys saved in the admin panel: keep backups private.
# =============================================================================
set -Eeuo pipefail
umask 077

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/hellosquare}"
KEEP_DAYS="${BACKUP_KEEP_DAYS:-14}"
STAMP="$(date +%Y-%m-%d_%H%M)"
TARGET="$BACKUP_DIR/$STAMP"

get_env() { grep -E "^$1=" "$APP_DIR/.env" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

[[ -f "$APP_DIR/.env" ]] || { echo "No .env found in $APP_DIR"; exit 1; }
mkdir -p "$TARGET"

DB_NAME="$(get_env DB_DATABASE)"
DB_USER="$(get_env DB_USERNAME)"
DB_PASS="$(get_env DB_PASSWORD)"
DB_HOST="$(get_env DB_HOST)"; DB_HOST="${DB_HOST:-127.0.0.1}"

# Password via a private option file, never on the command line (visible in `ps`).
CNF="$(mktemp)"
trap 'rm -f "$CNF"' EXIT
printf '[client]\nuser=%s\npassword=%s\nhost=%s\n' "$DB_USER" "$DB_PASS" "$DB_HOST" > "$CNF"

mariadb-dump --defaults-extra-file="$CNF" --single-transaction --quick --routines --triggers \
  --default-character-set=utf8mb4 "$DB_NAME" | gzip -6 > "$TARGET/database.sql.gz"
tar -czf "$TARGET/uploads.tar.gz" -C "$APP_DIR/storage/app" public
cp "$APP_DIR/.env" "$TARGET/env.txt"
( cd "$TARGET" && sha256sum database.sql.gz uploads.tar.gz env.txt > SHA256SUMS )

find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -exec rm -rf {} +

echo "✓ Backup saved: $TARGET ($(du -sh "$TARGET" | cut -f1))"
