#!/usr/bin/env bash
# =============================================================================
#  HelloSquare server helper (runs as root).
#
#  Installed by scripts/install.sh as /usr/local/sbin/hellosquare-helper, a root-owned COPY
#  (the web app can never change it). Settings: /etc/hellosquare/install.conf (root-owned).
#
#    hellosquare-helper                 every minute from cron: heartbeat + any address change
#                                       asked for in Admin → Settings → Website & domain
#    hellosquare-helper setup NAME...   write the Nginx site for these addresses and get HTTPS
#
#  The request file is written by the web app, so it is treated as untrusted: only a strictly
#  checked domain name is read from it, and nothing from it is ever run as a command.
# =============================================================================
set -uo pipefail
# A fixed list of system folders to find programs in (cron starts with a very short one).
export PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin

CONF=/etc/hellosquare/install.conf
[[ -r "$CONF" ]] || { echo "HelloSquare is not installed here ($CONF missing)." >&2; exit 1; }
# shellcheck disable=SC1090  # root-owned, written by install.sh: APP_DIR APP_USER HTTPS_MODE PHP_VERSION LETSENCRYPT_EMAIL PUBLIC_IP NAMES
. "$CONF"

SITE=/etc/nginx/sites-available/hellosquare
LE_DIR=/etc/letsencrypt/live/hellosquare
CF_DIR=/etc/ssl/hellosquare
BOX="$APP_DIR/storage/app/server"
WEB_USER=www-data   # the user PHP runs as (see the PHP-FPM pool in scripts/install.sh)
NAME_RE='^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])?$'

log() { printf '%s %s\n' "$(date -Is)" "$*"; }

valid_name() { [[ ${#1} -le 253 && "$1" =~ $NAME_RE ]]; }

save_conf_names() { # remember the addresses for the next run (install.conf stays root-owned)
  sed -i '/^NAMES=/d' "$CONF" && printf 'NAMES="%s"\n' "$*" >> "$CONF"
}

# ---- Nginx site --------------------------------------------------------------------------
write_site() { # write_site PRIMARY [MORE...]   (uses a certificate when one exists)
  local primary="$1" names="$*" cert="" key=""
  if [[ "$HTTPS_MODE" == "letsencrypt" && -s "$LE_DIR/fullchain.pem" ]]; then cert="$LE_DIR/fullchain.pem"; key="$LE_DIR/privkey.pem"; fi
  if [[ "$HTTPS_MODE" == "cloudflare" && -s "$CF_DIR/origin.pem" && -s "$CF_DIR/origin.key" ]]; then cert="$CF_DIR/origin.pem"; key="$CF_DIR/origin.key"; fi

  local app_block
  app_block=$(cat <<EOF
    root ${APP_DIR}/public;
    index index.php;
    charset utf-8;
    client_max_body_size 12M;
    server_tokens off;
    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml application/xml text/plain;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }
    location /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        access_log off;
    }
    # Uploaded files. "^~" stops Nginx from looking at the PHP rule below for anything under
    # /storage/, so an uploaded .php file can never be run: it is refused instead.
    location ^~ /storage/ {
        expires 30d;
        add_header Cache-Control "public";
        access_log off;
        location ~* \.(php[0-9]*|phtml|phar)\$ { return 404; }
        location ~ /\. { deny all; }
    }
    location = /favicon.ico { access_log off; log_not_found off; }
    location ~ \.php\$ {
        fastcgi_pass unix:/run/php/hellosquare.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
        fastcgi_read_timeout 60s;
    }
    location ~ /\.(?!well-known).* { deny all; }
EOF
)
  {
    echo "# HelloSquare — written by hellosquare-helper. Change the address in Admin → Settings → Website & domain."
    if [[ -n "$cert" ]]; then
      cat <<EOF
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name ${names};
    root ${APP_DIR}/public;
    server_tokens off;
    # Certificate checks and the shop's own address check stay on plain HTTP.
    location ^~ /.well-known/acme-challenge/ { try_files \$uri =404; }
    location = /.well-known/hellosquare {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/hellosquare.sock;
        fastcgi_param SCRIPT_FILENAME ${APP_DIR}/public/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
    }
    location / { return 301 https://${primary}\$request_uri; }
}
server {
    listen 443 ssl default_server;
    listen [::]:443 ssl default_server;
    http2 on;
    server_name ${names};
    ssl_certificate     ${cert};
    ssl_certificate_key ${key};
${app_block}
}
EOF
    else
      cat <<EOF
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name ${names};
${app_block}
}
EOF
    fi
  } > "$SITE.new"
  mv "$SITE.new" "$SITE"
  ln -sf "$SITE" /etc/nginx/sites-enabled/hellosquare
  rm -f /etc/nginx/sites-enabled/default
  nginx -t -q 2>/dev/null && systemctl reload nginx
}

get_cert() { # get_cert NAME...   → 0 when a certificate for exactly these names exists
  [[ "$HTTPS_MODE" == "letsencrypt" ]] || return 1
  command -v certbot >/dev/null 2>&1 || apt-get install -y -qq certbot >/dev/null 2>&1
  local args=() n
  for n in "$@"; do args+=(-d "$n"); done
  if [[ -n "${LETSENCRYPT_EMAIL:-}" ]]; then args+=(-m "$LETSENCRYPT_EMAIL"); else args+=(--register-unsafely-without-email); fi
  certbot certonly --webroot -w "$APP_DIR/public" --cert-name hellosquare --non-interactive --agree-tos \
    --keep-until-expiring --expand --deploy-hook "systemctl reload nginx" "${args[@]}" >/dev/null 2>&1
}

with_www() { # the name, plus www.NAME when that also points somewhere (never for sslip.io)
  local name="$1"
  if [[ "$name" != *.sslip.io && "$name" != www.* ]] && getent hosts "www.$name" >/dev/null 2>&1; then echo "$name www.$name"; else echo "$name"; fi
}

setup() { # setup NAME...   (from install.sh)
  local n
  for n in "$@"; do valid_name "$n" || { echo "Not a valid address: $n" >&2; return 1; }; done
  write_site "$@"
  if get_cert "$@"; then write_site "$@"; echo "https"; else echo "http"; fi
  save_conf_names "$*"
}

# ---- the shared folder ($BOX) ----------------------------------------------------------------
# $BOX is inside storage/, which the web app (user www-data) can write. If root wrote, moved or
# chown-ed files there, the web user could plant a link (say helper.json.tmp -> a system file) and
# make root overwrite or hand over that file. So root NEVER touches anything in $BOX itself:
# every read, write, move and delete there is done AS the web user, who can only reach what the
# web user could reach anyway. No chown is needed either: the files are created by www-data.
as_web() { runuser -u "$WEB_USER" -- "$@"; }

box_ready() { # 0 when $BOX is a real folder (never a link); creates it as the web user when missing
  if [[ -L "$BOX" ]]; then log "refusing to use $BOX: it is a link, not a folder"; return 1; fi
  [[ -d "$BOX" ]] || as_web mkdir -p -- "$BOX" 2>/dev/null || { log "could not create $BOX as $WEB_USER"; return 1; }
  [[ -d "$BOX" && ! -L "$BOX" ]]
}

box_write() { # box_write FILE   (content on stdin; written as the web user, then moved into place)
  as_web sh -c 'umask 022; rm -f -- "$1.tmp"; cat > "$1.tmp" && mv -f -- "$1.tmp" "$1"' sh "$BOX/$1" 2>/dev/null
}

# ---- address change asked for in the admin panel ----------------------------------------------
result() { # result STATUS MESSAGE DOMAIN   (all three are fixed words or a checked name)
  printf '{"status":"%s","message":"%s","domain":"%s","finished_at":%s}\n' "$1" "$2" "$3" "$(date +%s)" | box_write domain-result.json \
    || log "could not write the result file"
}

change_address() {
  local req="$BOX/domain-request.json" raw domain names local_id remote_id scheme
  if [[ -L "$req" ]]; then
    log "refusing the request file: it is a link"
    as_web rm -f -- "$req" 2>/dev/null || true   # removes the link itself, never what it points to
    return 0
  fi
  [[ -f "$req" ]] || return 0
  # Read and delete as the web user (see above); at most 1024 bytes are looked at.
  raw=$(as_web head -c 1024 -- "$req" 2>/dev/null | tr -d '\0') || true
  as_web rm -f -- "$req" 2>/dev/null || { log "could not remove the request file; skipping"; return 0; }
  domain=$(printf '%s' "$raw" | tr 'A-Z' 'a-z' | sed -n 's/.*"domain"[[:space:]]*:[[:space:]]*"\([a-z0-9.-]*\)".*/\1/p' | head -n1)
  if ! valid_name "$domain"; then result error "That is not a valid domain name." ""; return 0; fi
  log "address change requested: $domain"
  result working "Connecting ${domain}…" "$domain"

  # 1. Answer for the new name too (old names keep working meanwhile), then check it really reaches this server.
  # shellcheck disable=SC2086  # NAMES is a space-separated list
  write_site ${NAMES:-} "$domain"
  local_id=$(curl -s --max-time 10 -H "Host: $domain" http://127.0.0.1/.well-known/hellosquare || true)
  remote_id=$(curl -s --max-time 15 "http://$domain/.well-known/hellosquare" || true)
  if [[ -z "$local_id" || "$local_id" != "$remote_id" ]]; then
    # shellcheck disable=SC2086
    write_site ${NAMES:-}
    result error "${domain} does not point to this server yet. Add an A record for it with this server's IP address, wait a few minutes and try again." "$domain"
    return 0
  fi

  # 2. HTTPS for the new address (and www when it exists), then make it the main address.
  names=$(with_www "$domain")
  scheme=http
  if [[ "$HTTPS_MODE" == "cloudflare" ]]; then
    scheme=https
  elif [[ "$HTTPS_MODE" == "letsencrypt" ]]; then
    # shellcheck disable=SC2086
    if get_cert $names; then scheme=https; else
      # shellcheck disable=SC2086
      write_site ${NAMES:-}
      result error "${domain} reaches this server, but the free HTTPS certificate could not be issued. If Cloudflare's orange cloud is on, switch it to grey (DNS only) for a few minutes, then try again." "$domain"
      return 0
    fi
  fi
  # shellcheck disable=SC2086
  write_site $names
  save_conf_names "$names"
  result ok "${scheme}://${domain}" "$domain"
  log "address is now ${scheme}://${domain}"
}

heartbeat() { # written as the web user, like everything else in $BOX
  printf '{"version":1,"seen_at":%s,"https":"%s","names":"%s","ip":"%s"}\n' "$(date +%s)" "$HTTPS_MODE" "${NAMES:-}" "${PUBLIC_IP:-}" | box_write helper.json \
    || log "could not write the heartbeat file"
}

case "${1:-run}" in
  setup) shift; setup "$@" ;;
  refresh) # re-write the Nginx site for the addresses already in use (scripts/deploy.sh, after an update)
    [[ -n "${NAMES:-}" ]] || { echo "No saved addresses yet; nothing to refresh." >&2; exit 0; }
    # shellcheck disable=SC2086  # NAMES is a space-separated list
    write_site $NAMES
    ;;
  run)
    exec 9>/run/hellosquare-helper.lock
    flock -n 9 || exit 0
    cd / || exit 1          # cron starts in root's home, which the web user may not enter
    box_ready || exit 0
    heartbeat
    change_address
    ;;
  *) echo "Usage: hellosquare-helper [setup NAME... | refresh]" >&2; exit 2 ;;
esac
