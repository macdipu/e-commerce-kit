#!/usr/bin/env bash
# =============================================================================
#  E-Commerce Kit one-command install for a fresh Debian 12 / 13 server (1 GB RAM is enough):
#
#    curl -fsSL https://raw.githubusercontent.com/macdipu/e-commerce-kit/main/scripts/get.sh | sudo bash
#
#  Downloads the latest release (PHP packages and CSS/JS already built), checks its checksum,
#  puts it in /var/www/ecom and runs scripts/install.sh. No domain needed: the shop starts
#  at https://<server-ip>.sslip.io; connect your own domain later in the admin panel.
#
#  Optional settings (environment variables):
#    ECOM_REPO=owner/repo   install from a fork's releases (default macdipu/e-commerce-kit)
#    ECOM_GIT=<git url>     install from a git copy instead of a release (developers)
#    GITHUB_TOKEN=...              only while the release repository is private
#    APP_DIR=/var/www/ecom  where to install
#  Every scripts/install.sh setting works too (DOMAIN, ADMIN_EMAIL, HTTPS_MODE …).
# =============================================================================
set -Eeuo pipefail

REPO="${ECOM_REPO:-macdipu/e-commerce-kit}"
APP_DIR="${APP_DIR:-/var/www/ecom}"
USE_GIT=0
c_red=$'\e[31m'; c_bold=$'\e[1m'; c_off=$'\e[0m'
fail() { printf '\n%s✗ %s%s\n' "$c_red" "$*" "$c_off" >&2; exit 1; }

[[ $EUID -eq 0 ]] || fail "Please run with sudo (see the command at the top of this file)."
# shellcheck disable=SC1091
. /etc/os-release
[[ "${ID:-}" == "debian" && "${VERSION_ID:-}" =~ ^(12|13)$ ]] || fail "E-Commerce Kit's installer supports Debian 12 and 13 (found: ${PRETTY_NAME:-unknown})."
[[ "$REPO" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]] || fail "ECOM_REPO must look like owner/repo."

printf '%sE-Commerce Kit%s — getting the shop ready in %s\n' "$c_bold" "$c_off" "$APP_DIR"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq ca-certificates curl unzip git python3 >/dev/null

if [[ -f "$APP_DIR/artisan" ]]; then
  echo "    E-Commerce Kit is already in $APP_DIR — running the installer again (your data is kept)."
elif [[ -n "${ECOM_GIT:-}" ]]; then
  git clone --depth 1 "$ECOM_GIT" "$APP_DIR"
else
  WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
  AUTH=(); [[ -n "${GITHUB_TOKEN:-}" ]] && AUTH=(-H "Authorization: Bearer ${GITHUB_TOKEN}")
  STATUS="$(curl -sSL "${AUTH[@]}" -H "Accept: application/vnd.github+json" -w '%{http_code}' -o "$WORK/release.json" \
    "https://api.github.com/repos/${REPO}/releases/latest")" || fail "Could not reach GitHub. Check the server's internet connection and try again."
  if [[ "$STATUS" == 404 ]] && GIT_TERMINAL_PROMPT=0 git ls-remote --exit-code "https://github.com/${REPO}.git" HEAD >/dev/null 2>&1; then
    # The repository is public but has no release yet: use its newest code (install.sh builds the CSS/JS here).
    echo "    ${REPO} has no published release yet: installing its newest code instead."
    git clone --quiet --depth 1 "https://github.com/${REPO}.git" "$APP_DIR"
    USE_GIT=1
  elif [[ "$STATUS" != 200 ]]; then
    fail "Could not find a published release of ${REPO} (GitHub answered ${STATUS}). While the repository is private, set GITHUB_TOKEN; after 403 or 429, try again in an hour."
  fi
fi

if [[ ! -f "$APP_DIR/artisan" && "$USE_GIT" == 0 ]]; then
  # Pick the ready-made ZIP and its checksum from the release (asset API URLs work for private repositories too).
  read -r VERSION ZIP_URL SUM_URL < <(python3 - "$WORK/release.json" <<'PY'
import json, re, sys
r = json.load(open(sys.argv[1]))
assets = {a["name"]: a["url"] for a in r.get("assets", [])}
zips = [n for n in assets if re.fullmatch(r"ecom-\d+\.\d+\.\d+\.zip", n)]
if not zips or zips[0] + ".sha256" not in assets:
    sys.exit(1)
z = zips[0]
print(z[len("ecom-"):-4], assets[z], assets[z + ".sha256"])
PY
  ) || fail "The latest release has no ecom-X.Y.Z.zip with a .sha256 checksum."
  echo "    Downloading E-Commerce Kit ${VERSION}…"
  curl -fsSL "${AUTH[@]}" -H "Accept: application/octet-stream" "$ZIP_URL" -o "$WORK/ecom.zip"
  curl -fsSL "${AUTH[@]}" -H "Accept: application/octet-stream" "$SUM_URL" -o "$WORK/ecom.zip.sha256"
  EXPECTED="$(awk '{print $1}' "$WORK/ecom.zip.sha256")"
  ACTUAL="$(sha256sum "$WORK/ecom.zip" | awk '{print $1}')"
  [[ -n "$EXPECTED" && "$EXPECTED" == "$ACTUAL" ]] || fail "The download is damaged (checksum does not match). Nothing was installed; please try again."
  unzip -q "$WORK/ecom.zip" -d "$WORK/x"
  [[ -f "$WORK/x/ecom/artisan" ]] || fail "The release ZIP does not look like E-Commerce Kit."
  mkdir -p "$(dirname "$APP_DIR")"
  mv "$WORK/x/ecom" "$APP_DIR"
  echo "    ✓ E-Commerce Kit ${VERSION} downloaded and checked"
fi

# Questions (if any) are read from the keyboard even though this script itself came through a pipe.
if [[ -r /dev/tty ]] && { true </dev/tty; } 2>/dev/null; then
  exec bash "$APP_DIR/scripts/install.sh" </dev/tty
else
  exec bash "$APP_DIR/scripts/install.sh"
fi
