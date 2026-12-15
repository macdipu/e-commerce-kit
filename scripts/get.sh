#!/usr/bin/env bash
# =============================================================================
#  HelloSquare one-command install for a fresh Debian 12 / 13 server (1 GB RAM is enough):
#
#    curl -fsSL https://raw.githubusercontent.com/Jahid15/hellosquare/main/scripts/get.sh | sudo bash
#
#  Downloads the latest release (PHP packages and CSS/JS already built), checks its checksum,
#  puts it in /var/www/hellosquare and runs scripts/install.sh. No domain needed: the shop starts
#  at https://<server-ip>.sslip.io; connect your own domain later in the admin panel.
#
#  Optional settings (environment variables):
#    HELLOSQUARE_REPO=owner/repo   install from a fork's releases (default Jahid15/hellosquare)
#    HELLOSQUARE_GIT=<git url>     install from a git copy instead of a release (developers)
#    GITHUB_TOKEN=...              only while the release repository is private
#    APP_DIR=/var/www/hellosquare  where to install
#  Every scripts/install.sh setting works too (DOMAIN, ADMIN_EMAIL, HTTPS_MODE …).
# =============================================================================
set -Eeuo pipefail

REPO="${HELLOSQUARE_REPO:-Jahid15/hellosquare}"
APP_DIR="${APP_DIR:-/var/www/hellosquare}"
c_red=$'\e[31m'; c_bold=$'\e[1m'; c_off=$'\e[0m'
fail() { printf '\n%s✗ %s%s\n' "$c_red" "$*" "$c_off" >&2; exit 1; }

[[ $EUID -eq 0 ]] || fail "Please run with sudo (see the command at the top of this file)."
# shellcheck disable=SC1091
. /etc/os-release
[[ "${ID:-}" == "debian" && "${VERSION_ID:-}" =~ ^(12|13)$ ]] || fail "HelloSquare's installer supports Debian 12 and 13 (found: ${PRETTY_NAME:-unknown})."
[[ "$REPO" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]] || fail "HELLOSQUARE_REPO must look like owner/repo."

printf '%sHelloSquare%s — getting the shop ready in %s\n' "$c_bold" "$c_off" "$APP_DIR"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq ca-certificates curl unzip git python3 >/dev/null

if [[ -f "$APP_DIR/artisan" ]]; then
  echo "    HelloSquare is already in $APP_DIR — running the installer again (your data is kept)."
elif [[ -n "${HELLOSQUARE_GIT:-}" ]]; then
  git clone --depth 1 "$HELLOSQUARE_GIT" "$APP_DIR"
else
  WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
  AUTH=(); [[ -n "${GITHUB_TOKEN:-}" ]] && AUTH=(-H "Authorization: Bearer ${GITHUB_TOKEN}")
  curl -fsSL "${AUTH[@]}" -H "Accept: application/vnd.github+json" "https://api.github.com/repos/${REPO}/releases/latest" -o "$WORK/release.json" \
    || fail "Could not find a published release of ${REPO}. (While the repository is private, set GITHUB_TOKEN.)"
  # Pick the ready-made ZIP and its checksum from the release (asset API URLs work for private repositories too).
  read -r VERSION ZIP_URL SUM_URL < <(python3 - "$WORK/release.json" <<'PY'
import json, re, sys
r = json.load(open(sys.argv[1]))
assets = {a["name"]: a["url"] for a in r.get("assets", [])}
zips = [n for n in assets if re.fullmatch(r"hellosquare-\d+\.\d+\.\d+\.zip", n)]
if not zips or zips[0] + ".sha256" not in assets:
    sys.exit(1)
z = zips[0]
print(z[len("hellosquare-"):-4], assets[z], assets[z + ".sha256"])
PY
  ) || fail "The latest release has no hellosquare-X.Y.Z.zip with a .sha256 checksum."
  echo "    Downloading HelloSquare ${VERSION}…"
  curl -fsSL "${AUTH[@]}" -H "Accept: application/octet-stream" "$ZIP_URL" -o "$WORK/hellosquare.zip"
  curl -fsSL "${AUTH[@]}" -H "Accept: application/octet-stream" "$SUM_URL" -o "$WORK/hellosquare.zip.sha256"
  EXPECTED="$(awk '{print $1}' "$WORK/hellosquare.zip.sha256")"
  ACTUAL="$(sha256sum "$WORK/hellosquare.zip" | awk '{print $1}')"
  [[ -n "$EXPECTED" && "$EXPECTED" == "$ACTUAL" ]] || fail "The download is damaged (checksum does not match). Nothing was installed; please try again."
  unzip -q "$WORK/hellosquare.zip" -d "$WORK/x"
  [[ -f "$WORK/x/hellosquare/artisan" ]] || fail "The release ZIP does not look like HelloSquare."
  mkdir -p "$(dirname "$APP_DIR")"
  mv "$WORK/x/hellosquare" "$APP_DIR"
  echo "    ✓ HelloSquare ${VERSION} downloaded and checked"
fi

# Questions (if any) are read from the keyboard even though this script itself came through a pipe.
if [[ -r /dev/tty ]] && { true </dev/tty; } 2>/dev/null; then
  exec bash "$APP_DIR/scripts/install.sh" </dev/tty
else
  exec bash "$APP_DIR/scripts/install.sh"
fi
