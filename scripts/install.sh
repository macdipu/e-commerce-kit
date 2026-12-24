#!/usr/bin/env bash
# =============================================================================
#  E-Commerce Kit server installer — Debian 12 / 13, 1 GB RAM or more.
#
#  Easiest (one command, downloads the latest release and runs this file):
#    curl -fsSL https://raw.githubusercontent.com/macdipu/e-commerce-kit/main/scripts/get.sh | sudo bash
#
#  Or from a copy you already have:  cd /var/www/ecom && sudo bash scripts/install.sh
#
#  No domain needed: the shop starts at https://<server-ip>.sslip.io and you connect your own
#  domain later in Admin → Settings → Website & domain (scripts/server-helper.sh does the server side).
#
#  Safe to run again: finished steps are skipped or refreshed, your .env,
#  database and uploads are kept. Full log: /var/log/ecom-install.log
#
#  Answers can also be given as environment variables (no questions asked):
#    DOMAIN, ADMIN_NAME, ADMIN_EMAIL, HTTPS_MODE (letsencrypt|cloudflare|none),
#    LETSENCRYPT_EMAIL, ADMIN_PATH, APP_USER, SKIP_FIREWALL=1,
#    ECOM_ADMIN_PASSWORD (first Super Admin; never pass it as an option)
# =============================================================================
set -Eeuo pipefail

PHP_VERSION="8.4"
NODE_MAJOR="24"
APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LOG_FILE="/var/log/ecom-install.log"

# ---- helpers ----------------------------------------------------------------
c_green=$'\e[32m'; c_yellow=$'\e[33m'; c_red=$'\e[31m'; c_bold=$'\e[1m'; c_off=$'\e[0m'
step()  { printf '\n%s==> %s%s\n' "$c_bold" "$*" "$c_off"; }
ok()    { printf '    %s✓%s %s\n' "$c_green" "$c_off" "$*"; }
warn()  { printf '    %s!%s %s\n' "$c_yellow" "$c_off" "$*"; }
fail()  { printf '\n%s✗ %s%s\n' "$c_red" "$*" "$c_off" >&2; exit 1; }
on_error() {
  printf '\n%s✗ The installer stopped at line %s.%s\n' "$c_red" "$1" "$c_off" >&2
  printf '  Nothing is lost: fix the problem shown above and run the installer again.\n' >&2
  printf '  Full log: %s   Help: docs/TROUBLESHOOTING.md\n' "$LOG_FILE" >&2
}
trap 'on_error $LINENO' ERR

ask() { # ask VAR "Question" "default"
  local var="$1" question="$2" default="${3:-}" answer
  if [[ -n "${!var:-}" ]]; then return; fi
  if [[ ! -t 0 ]]; then printf -v "$var" '%s' "$default"; return; fi
  read -r -p "    $question${default:+ [$default]}: " answer
  printf -v "$var" '%s' "${answer:-$default}"
}

set_env() { # set_env KEY VALUE  (adds or replaces a line in .env)
  local key="$1" value="$2" file="$APP_DIR/.env" escaped
  escaped=$(printf '%s' "$value" | sed -e 's/[\/&|]/\\&/g')
  if grep -qE "^${key}=" "$file"; then
    sed -i "s|^${key}=.*|${key}=${escaped}|" "$file"
  else
    printf '%s=%s\n' "$key" "$value" >> "$file"
  fi
}
get_env() { { grep -E "^$1=" "$APP_DIR/.env" 2>/dev/null || true; } | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
as_app() { sudo -u "$APP_USER" -H bash -c "cd '$APP_DIR' && $*"; }

# ---- 0. checks ----------------------------------------------------------------
[[ $EUID -eq 0 ]] || fail "Please run with sudo:  sudo bash scripts/install.sh"
umask 022   # apt keyrings, Nginx and PHP config must be readable by their service users
[[ -f "$APP_DIR/artisan" ]] || fail "Run this from inside the E-Commerce Kit folder (artisan not found in $APP_DIR)."
# shellcheck disable=SC1091  # only exists on the server
. /etc/os-release
[[ "${ID:-}" == "debian" && "${VERSION_ID:-}" =~ ^(12|13)$ ]] || fail "This installer supports Debian 12 and 13 (found: ${PRETTY_NAME:-unknown})."
touch "$LOG_FILE"; chmod 600 "$LOG_FILE"
exec 3>&1 4>&2                       # keep the real terminal for the account questions
exec > >(tee -a "$LOG_FILE") 2>&1
echo "---- $(date -Is) install started"

printf '%s\nE-Commerce Kit installer%s — Debian %s, folder %s\n' "$c_bold" "$c_off" "$VERSION_ID" "$APP_DIR"

APP_USER="${APP_USER:-${SUDO_USER:-}}"
if [[ -z "$APP_USER" || "$APP_USER" == "root" ]]; then
  APP_USER="ecom"
  id "$APP_USER" >/dev/null 2>&1 || useradd --system --create-home --shell /bin/bash "$APP_USER"
fi

step "A few questions (press Enter to accept the suggestion)"
EXISTING_URL="$(get_env APP_URL)"
SUGGESTED_DOMAIN="${EXISTING_URL#http*://}"
PUBLIC_IP="$(curl -fsS4 --max-time 8 https://api.ipify.org 2>/dev/null || hostname -I | awk '{print $1}')"
[[ "$PUBLIC_IP" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$ ]] || PUBLIC_IP=""
if [[ -z "$SUGGESTED_DOMAIN" || "$SUGGESTED_DOMAIN" == localhost* ]] && [[ -n "$PUBLIC_IP" ]]; then
  SUGGESTED_DOMAIN="${PUBLIC_IP//./-}.sslip.io"
fi
ask DOMAIN "Shop address. Press Enter to start without a domain (you can connect yours later in the admin panel)" "$SUGGESTED_DOMAIN"
DOMAIN="${DOMAIN#http://}"; DOMAIN="${DOMAIN#https://}"; DOMAIN="${DOMAIN%%/*}"
[[ "$DOMAIN" =~ ^[A-Za-z0-9.-]+\.[A-Za-z]{2,}$ ]] || fail "\"$DOMAIN\" does not look like a domain name."
ask HTTPS_MODE "HTTPS: letsencrypt (free certificate) | cloudflare (Cloudflare origin certificate) | none" "letsencrypt"
[[ "$HTTPS_MODE" =~ ^(letsencrypt|cloudflare|none)$ ]] || fail "HTTPS must be letsencrypt, cloudflare or none."
if [[ "$HTTPS_MODE" == "letsencrypt" ]]; then ask LETSENCRYPT_EMAIL "Email for certificate notices" "${ADMIN_EMAIL:-}"; fi
CURRENT_ADMIN_PATH="$(get_env ADMIN_PATH)"
ask ADMIN_PATH "Admin panel address (a less obvious word adds a little safety)" "${CURRENT_ADMIN_PATH:-office-$(openssl rand -hex 3)}"
[[ "$ADMIN_PATH" =~ ^[a-z0-9-]{3,40}$ ]] || fail "Admin address: 3-40 lowercase letters, numbers or dashes."

# A release ZIP (from get.sh) already contains PHP packages and built CSS/JS; a git copy builds them here.
FROM_RELEASE=0
[[ ! -d "$APP_DIR/.git" && -f "$APP_DIR/vendor/autoload.php" && -f "$APP_DIR/public/build/manifest.json" ]] && FROM_RELEASE=1

# ---- 1. packages ----------------------------------------------------------------
step "Installing system packages (this takes a few minutes)"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq ca-certificates curl gnupg openssl unzip git acl cron nginx mariadb-server ufw lsb-release unattended-upgrades >/dev/null
install -d -m 0755 /etc/apt/keyrings

if [[ "$VERSION_ID" == "12" && ! -f /etc/apt/sources.list.d/php.list ]]; then
  # Debian 12 ships PHP 8.2; E-Commerce Kit needs 8.3+. Packages from packages.sury.org (Debian PHP maintainer).
  curl -fsSL -o /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb
  dpkg -i /tmp/debsuryorg-archive-keyring.deb >/dev/null
  echo "deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ ${VERSION_CODENAME} main" > /etc/apt/sources.list.d/php.list
  apt-get update -qq
fi
apt-get install -y -qq "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-mbstring" \
  "php${PHP_VERSION}-xml" "php${PHP_VERSION}-curl" "php${PHP_VERSION}-zip" "php${PHP_VERSION}-gd" "php${PHP_VERSION}-intl" \
  "php${PHP_VERSION}-bcmath" "php${PHP_VERSION}-opcache" >/dev/null
ok "PHP $(php -r 'echo PHP_VERSION;')"

# Security fixes for PHP, Nginx, MariaDB and the system install themselves every night.
# Without this a server keeps the versions it was installed with, including known holes.
cat > /etc/apt/apt.conf.d/20auto-upgrades <<'APTEOF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
APTEOF
cat > /etc/apt/apt.conf.d/52ecom-unattended-upgrades <<'APTEOF'
// E-Commerce Kit: also take PHP security releases from packages.sury.org (used on Debian 12).
Unattended-Upgrade::Origins-Pattern {
        "site=packages.sury.org";
};
APTEOF
systemctl enable --now unattended-upgrades >/dev/null 2>&1 || true
ok "Automatic security updates are on"

if [[ "$FROM_RELEASE" == 1 ]]; then
  ok "Ready-made release: Node and Composer are not needed"
elif ! command -v node >/dev/null 2>&1 || [[ "$(node -p 'process.versions.node.split(".")[0]')" -lt 20 ]]; then
  curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key | gpg --dearmor --yes -o /etc/apt/keyrings/nodesource.gpg && chmod 644 /etc/apt/keyrings/nodesource.gpg
  echo "deb [signed-by=/etc/apt/keyrings/nodesource.gpg] https://deb.nodesource.com/node_${NODE_MAJOR}.x nodistro main" > /etc/apt/sources.list.d/nodesource.list
  apt-get update -qq && apt-get install -y -qq nodejs >/dev/null
fi
[[ "$FROM_RELEASE" == 1 ]] || ok "Node $(node -v) (only used to build the CSS/JS)"

if [[ "$FROM_RELEASE" == 0 ]] && ! command -v composer >/dev/null 2>&1; then
  EXPECTED="$(curl -fsSL https://composer.github.io/installer.sig)"
  curl -fsSL -o /tmp/composer-setup.php https://getcomposer.org/installer
  ACTUAL="$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
  [[ "$EXPECTED" == "$ACTUAL" ]] || fail "Composer installer checksum did not match; not installing it."
  php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
  rm -f /tmp/composer-setup.php
fi
[[ "$FROM_RELEASE" == 1 ]] || ok "Composer $(composer --version 2>/dev/null | awk '{print $3}')"

# ---- 2. memory: swap ------------------------------------------------------------
step "Memory"
RAM_MB=$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)
if [[ "$(swapon --show --noheadings | wc -l)" -eq 0 ]]; then
  fallocate -l 1G /swapfile && chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile
  grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
  ok "1 GB swap file added (safety net when memory is full)"
else
  ok "Swap already present"
fi
echo 'vm.swappiness=10' > /etc/sysctl.d/60-ecom.conf && sysctl -q -p /etc/sysctl.d/60-ecom.conf
# Scale PHP workers to RAM (~60 MB each, leaving room for MariaDB and the system).
if   (( RAM_MB < 1500 )); then FPM_CHILDREN=6;  DB_POOL="192M"
elif (( RAM_MB < 3000 )); then FPM_CHILDREN=12; DB_POOL="512M"
else                          FPM_CHILDREN=20; DB_POOL="1G"; fi
ok "${RAM_MB} MB RAM → ${FPM_CHILDREN} PHP workers, ${DB_POOL} database cache"

# ---- 3. MariaDB -------------------------------------------------------------------
step "Database"
cat > /etc/mysql/mariadb.conf.d/60-ecom.cnf <<EOF
# E-Commerce Kit tuning (docs/PERFORMANCE.md). Re-written by scripts/install.sh.
[mysqld]
bind-address            = 127.0.0.1
innodb_buffer_pool_size = ${DB_POOL}
innodb_log_file_size    = 64M
max_connections         = 40
performance_schema      = OFF
character-set-server    = utf8mb4
collation-server        = utf8mb4_unicode_ci
EOF
systemctl enable --now mariadb >/dev/null && systemctl restart mariadb

[[ -f "$APP_DIR/.env" ]] || cp "$APP_DIR/.env.example" "$APP_DIR/.env"
DB_NAME="$(get_env DB_DATABASE)"; DB_USER="$(get_env DB_USERNAME)"; DB_PASS="$(get_env DB_PASSWORD)"
if [[ -z "$DB_PASS" || "$DB_USER" == "root" ]]; then
  DB_NAME="ecom"; DB_USER="ecom"
  # openssl, not `tr </dev/urandom | head`: that pipe ends with SIGPIPE, which pipefail treats as a failure.
  DB_PASS="$(openssl rand -hex 24)"
fi
mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL
ok "Database \"${DB_NAME}\" ready (only reachable from this server)"

# ---- 4. .env ------------------------------------------------------------------
step "Configuration (.env)"
set_env APP_ENV production
set_env APP_DEBUG false
set_env APP_URL "https://${DOMAIN}"
[[ "$HTTPS_MODE" == "none" ]] && set_env APP_URL "http://${DOMAIN}"
[[ -n "$(get_env APP_MODE)" && "$(get_env APP_MODE)" != "demo" ]] || set_env APP_MODE production
set_env ADMIN_PATH "$ADMIN_PATH"
set_env DB_CONNECTION mariadb
set_env DB_HOST 127.0.0.1
set_env DB_PORT 3306
set_env DB_DATABASE "$DB_NAME"
set_env DB_USERNAME "$DB_USER"
set_env DB_PASSWORD "$DB_PASS"
set_env SESSION_SECURE_COOKIE "$([[ "$HTTPS_MODE" == "none" ]] && echo false || echo true)"
set_env LOG_LEVEL warning
chmod 640 "$APP_DIR/.env"
ok "APP_MODE=$(get_env APP_MODE), admin at /${ADMIN_PATH}. Integrations are set later in the admin panel."

# ---- 5. files & permissions ------------------------------------------------------
step "Files and permissions"
git config --system --add safe.directory "$APP_DIR" 2>/dev/null || true
chown -R "$APP_USER":www-data "$APP_DIR"
find "$APP_DIR" -path "$APP_DIR/node_modules" -prune -o -path "$APP_DIR/vendor" -prune -o -type d -print0 | xargs -0 chmod 2755
chmod -R ug+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
# Both users may write what the other creates (the scheduler runs as www-data, deploys as $APP_USER).
setfacl -R -m u:www-data:rwX -m d:u:www-data:rwX -m u:"$APP_USER":rwX -m d:u:"$APP_USER":rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
chgrp www-data "$APP_DIR/.env"
ok "Code owned by ${APP_USER}; the web server may only write storage/ and bootstrap/cache/"

# Private repository: updates (scripts/deploy.sh) run git as $APP_USER, so give that user its
# own copy of the read-only deploy key that root cloned with (docs/guides/ALIBABA_CLOUD.md, Part 6).
GIT_SSH_CMD="$(git config --file "$APP_DIR/.git/config" --get core.sshCommand || true)"
if [[ "$GIT_SSH_CMD" =~ -i[[:space:]]+([^[:space:]]+) ]]; then
  DEPLOY_KEY="${BASH_REMATCH[1]}"
  APP_HOME="$(getent passwd "$APP_USER" | cut -d: -f6)"
  if [[ -f "$DEPLOY_KEY" && "$DEPLOY_KEY" != "$APP_HOME/.ssh/"* ]]; then
    install -d -m 700 -o "$APP_USER" -g "$APP_USER" "$APP_HOME/.ssh"
    install -m 600 -o "$APP_USER" -g "$APP_USER" "$DEPLOY_KEY" "$APP_HOME/.ssh/ecom_deploy"
    git config --file "$APP_DIR/.git/config" core.sshCommand \
      "ssh -i $APP_HOME/.ssh/ecom_deploy -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new"
    ok "Updates can read your private repository (deploy key copied for ${APP_USER})"
  fi
fi

# ---- 6. application ---------------------------------------------------------------
step "Installing the application"
if [[ "$FROM_RELEASE" == 0 ]]; then
  as_app "composer install --no-dev --optimize-autoloader --no-interaction --quiet"
  ok "PHP packages"
  as_app "npm ci --ignore-scripts --no-audit --no-fund --loglevel=error && npm run build >/dev/null"
  ok "CSS and JavaScript built"
fi
[[ -n "$(get_env APP_KEY)" ]] || as_app "php artisan key:generate --force --no-interaction"
ok "App key present (keep a copy of .env: it decrypts your saved API keys)"

GENERATED_PASSWORD=""
if [[ ! -t 0 && -z "${ECOM_ADMIN_PASSWORD:-}" ]]; then
  GENERATED_PASSWORD="Hs$(openssl rand -hex 8)"
  export ECOM_ADMIN_PASSWORD="$GENERATED_PASSWORD"
  ADMIN_NAME="${ADMIN_NAME:-Shop owner}"; ADMIN_EMAIL="${ADMIN_EMAIL:-owner@${DOMAIN}}"
fi
INSTALL_ARGS=()
[[ -n "${ADMIN_NAME:-}" ]] && INSTALL_ARGS+=(--name="$ADMIN_NAME")
[[ -n "${ADMIN_EMAIL:-}" ]] && INSTALL_ARGS+=(--email="$ADMIN_EMAIL")
sudo -u "$APP_USER" -H --preserve-env=ECOM_ADMIN_PASSWORD php "$APP_DIR/artisan" ecom:install "${INSTALL_ARGS[@]}" >&3 2>&4
as_app "php artisan optimize >/dev/null"
ok "Tables, roles, districts, starter pages and the first Super Admin"

# ---- 7. PHP-FPM ------------------------------------------------------------------
step "PHP-FPM"
POOL_DIR="/etc/php/${PHP_VERSION}/fpm/pool.d"
cat > "${POOL_DIR}/ecom.conf" <<EOF
; E-Commerce Kit pool — re-written by scripts/install.sh
[ecom]
user = www-data
group = www-data
listen = /run/php/ecom.sock
listen.owner = www-data
listen.group = www-data
pm = ondemand
pm.max_children = ${FPM_CHILDREN}
pm.process_idle_timeout = 30s
pm.max_requests = 500
php_admin_value[memory_limit] = 256M
php_admin_value[upload_max_filesize] = 8M
php_admin_value[post_max_size] = 12M
php_admin_flag[expose_php] = off
EOF
[[ -f "${POOL_DIR}/www.conf" ]] && mv "${POOL_DIR}/www.conf" "${POOL_DIR}/www.conf.disabled"
cat > "/etc/php/${PHP_VERSION}/fpm/conf.d/99-ecom.ini" <<'EOF'
; E-Commerce Kit: OPcache keeps compiled PHP in memory. scripts/deploy.sh reloads PHP-FPM after updates.
opcache.enable=1
opcache.memory_consumption=96
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0
expose_php=Off
; Hardening: the shop does not use these features, and each has had security bugs.
session.upload_progress.enabled=0
allow_url_include=0
cgi.fix_pathinfo=0
EOF
systemctl enable "php${PHP_VERSION}-fpm" >/dev/null && systemctl restart "php${PHP_VERSION}-fpm"
ok "${FPM_CHILDREN} workers on demand, OPcache on"

# ---- 8. Nginx + HTTPS ----------------------------------------------------------------
step "Web server (Nginx) and HTTPS"
install -d -m 0755 /etc/ecom
cat > /etc/ecom/install.conf <<EOF
# E-Commerce Kit server settings (root only). Written by scripts/install.sh, read by ecom-helper.
APP_DIR="${APP_DIR}"
APP_USER="${APP_USER}"
HTTPS_MODE="${HTTPS_MODE}"
PHP_VERSION="${PHP_VERSION}"
LETSENCRYPT_EMAIL="${LETSENCRYPT_EMAIL:-}"
PUBLIC_IP="${PUBLIC_IP}"
EOF
chmod 600 /etc/ecom/install.conf
install -m 0755 -o root -g root "$APP_DIR/scripts/server-helper.sh" /usr/local/sbin/ecom-helper
if [[ "$HTTPS_MODE" == "cloudflare" && ! ( -s /etc/ssl/ecom/origin.pem && -s /etc/ssl/ecom/origin.key ) ]]; then
  warn "Cloudflare origin certificate not found."
  warn "Create it in Cloudflare (SSL/TLS → Origin Server), save it as /etc/ssl/ecom/origin.pem and the key as"
  warn "/etc/ssl/ecom/origin.key, then run this installer again. Using HTTP for now."
fi
[[ "$HTTPS_MODE" == "letsencrypt" ]] && { apt-get install -y -qq certbot >/dev/null; }
SITE_NAMES="$DOMAIN"
if [[ "$DOMAIN" != *.sslip.io && "$DOMAIN" != www.* ]] && getent hosts "www.$DOMAIN" >/dev/null 2>&1; then SITE_NAMES="$DOMAIN www.$DOMAIN"; fi
# shellcheck disable=SC2086  # list of names
SCHEME="$(/usr/local/sbin/ecom-helper setup $SITE_NAMES | tail -n1)"
if [[ "$SCHEME" == "https" ]]; then
  ok "Nginx serves ${DOMAIN} with HTTPS (renews automatically)"
else
  SCHEME="http"
  ok "Nginx serves ${DOMAIN}"
  [[ "$HTTPS_MODE" == "letsencrypt" ]] && warn "No HTTPS certificate yet (the address may not point here yet). Run the installer again later."
fi
set_env APP_URL "${SCHEME}://${DOMAIN}"
set_env SESSION_SECURE_COOKIE "$([[ "$SCHEME" == "https" ]] && echo true || echo false)"
as_app "php artisan config:cache >/dev/null"

# ---- 9. background jobs ----------------------------------------------------------------
step "Background jobs (queue worker + scheduler)"
cat > /etc/systemd/system/ecom-queue.service <<EOF
[Unit]
Description=E-Commerce Kit queue worker (SMS, couriers, tracking events)
After=network.target mariadb.service

[Service]
User=www-data
Group=www-data
WorkingDirectory=${APP_DIR}
ExecStart=/usr/bin/php ${APP_DIR}/artisan queue:work --sleep=3 --tries=3 --max-jobs=500 --max-time=3600 --memory=128
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload && systemctl enable --now ecom-queue >/dev/null && systemctl restart ecom-queue
# The nightly backup runs as root, so root must not run a file that the app user can edit.
# Like the helper above, a root-owned COPY goes to /usr/local/sbin, with this folder written
# into it (the original works out its folder from where it sits). scripts/deploy.sh refreshes it.
BACKUP_COPY="$(mktemp)"
APP_DIR_LINE="APP_DIR=$(printf '%q' "$APP_DIR")"   # %q = written so bash reads it back exactly
APP_DIR_LINE="$APP_DIR_LINE" awk '/^APP_DIR=/ && !done { print ENVIRON["APP_DIR_LINE"]; done = 1; next } { print }' \
  "$APP_DIR/scripts/backup.sh" > "$BACKUP_COPY"
{ grep -qxF -- "$APP_DIR_LINE" "$BACKUP_COPY" && bash -n "$BACKUP_COPY"; } || fail "Could not prepare the backup script."
install -m 0755 -o root -g root "$BACKUP_COPY" /usr/local/sbin/ecom-backup
rm -f "$BACKUP_COPY"
cat > /etc/cron.d/ecom <<EOF
# E-Commerce Kit scheduler (order sync, payment checks, data clean-up) and nightly backup
* * * * * www-data cd ${APP_DIR} && php artisan schedule:run >> /dev/null 2>&1
30 3 * * * root /usr/local/sbin/ecom-backup >> /var/log/ecom-backup.log 2>&1
# Connects a new shop address (domain + HTTPS) asked for in the admin panel
* * * * * root /usr/local/sbin/ecom-helper >> /var/log/ecom-helper.log 2>&1
EOF
chmod 644 /etc/cron.d/ecom
ok "Queue worker running; scheduler every minute; backup every night at 03:30"

# ---- 10. firewall ------------------------------------------------------------------------
if [[ "${SKIP_FIREWALL:-0}" != "1" ]]; then
  step "Firewall"
  ufw allow OpenSSH >/dev/null && ufw allow 'Nginx Full' >/dev/null
  # SSH may listen on another port than 22: open the real one(s) too, or the owner is locked out.
  SSH_PORTS="$({ sshd -T 2>/dev/null || /usr/sbin/sshd -T 2>/dev/null || true; } | awk '$1 == "port" { print $2 }' | sort -un)"
  for port in $SSH_PORTS; do
    [[ "$port" == 22 ]] || { ufw allow "${port}/tcp" >/dev/null; ok "SSH port ${port} stays open"; }
  done
  ufw --force enable >/dev/null
  ok "Only SSH, HTTP and HTTPS are open"
fi

# ---- 11. health check ------------------------------------------------------------------------
step "Health check"
as_app "php artisan ecom:doctor" || warn "Some checks need attention (see above)."

printf '\n%s✓ E-Commerce Kit is installed.%s\n\n' "$c_green$c_bold" "$c_off"
printf '  Shop:         %s://%s\n' "$SCHEME" "$DOMAIN"
printf '  Admin panel:  %s://%s/%s\n' "$SCHEME" "$DOMAIN" "$ADMIN_PATH"
if [[ -n "$GENERATED_PASSWORD" ]]; then
  printf '  Sign in as:   %s\n  Password:     %s   (shown once; also saved in /root/ecom-admin.txt)\n' "$ADMIN_EMAIL" "$GENERATED_PASSWORD"
  printf 'Admin: %s://%s/%s\nEmail: %s\nPassword: %s\n' "$SCHEME" "$DOMAIN" "$ADMIN_PATH" "$ADMIN_EMAIL" "$GENERATED_PASSWORD" > /root/ecom-admin.txt
  chmod 600 /root/ecom-admin.txt
fi
printf '\n'
[[ "$DOMAIN" == *.sslip.io ]] && printf '  Your own domain: point it to this server, then Admin → Settings → Website & domain → Connect.\n'
printf '  Next: sign in and fill in Settings → Business, then add your products.\n'
printf '  Payments, couriers, SMS, pixels and AI use YOUR accounts: docs/CONFIGURATION.md\n'
printf '  Keep a safe copy of %s/.env (it unlocks your saved API keys).\n' "$APP_DIR"
echo "---- $(date -Is) install finished"
