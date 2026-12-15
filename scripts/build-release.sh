#!/usr/bin/env bash
# Builds the ready-to-run package of the current commit:
#   dist/hellosquare-X.Y.Z.zip         complete shop (PHP packages + built CSS/JS included)
#   dist/hellosquare-X.Y.Z.zip.sha256  checksum the in-app updater verifies
# Used for new installs (shared hosting, VPS installer) and for in-app updates.
# Needs: git, php 8.3+ (zip extension), composer, node 20+. Run from the repository root:  bash scripts/build-release.sh
set -Eeuo pipefail

COMPOSER_BIN="${COMPOSER_BIN:-composer}"   # e.g. COMPOSER_BIN="php composer.phar"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
VERSION="$(tr -d '[:space:]' < "$ROOT/VERSION")"
[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "VERSION must look like 1.2.3 (got '$VERSION')"; exit 1; }
PHP_MIN="$(php -r '$c = json_decode(file_get_contents($argv[1]), true); preg_match("/(\d+\.\d+(\.\d+)?)/", $c["require"]["php"], $m); echo count(explode(".", $m[1])) === 2 ? $m[1].".0" : $m[1];' "$ROOT/composer.json")"

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
APP="$WORK/hellosquare"
mkdir -p "$APP" "$ROOT/dist"

echo "==> Exporting committed files (git archive skips export-ignore paths)"
git -C "$ROOT" archive --format=tar HEAD | tar -x -C "$APP"

cd "$APP"
echo "==> PHP packages (production only)"
$COMPOSER_BIN install --no-dev --optimize-autoloader --no-interaction --prefer-dist --no-progress --quiet
echo "==> CSS and JavaScript"
npm ci --ignore-scripts --no-audit --no-fund --loglevel=error
npm run build >/dev/null
rm -rf node_modules

echo "==> File list with checksums (release-manifest.json)"
php -r 'require "vendor/autoload.php"; App\Domain\Updates\Manifest::write(getcwd(), $argv[1], $argv[2]);' "$VERSION" "$PHP_MIN"

ZIP="$ROOT/dist/hellosquare-$VERSION.zip"
rm -f "$ZIP" "$ZIP.sha256"
echo "==> Packing $ZIP"
# Packed with PHP (works the same on Linux, macOS and Windows Git Bash).
php -r '
  $zip = new ZipArchive; $zip->open($argv[2], ZipArchive::CREATE | ZipArchive::OVERWRITE);
  $base = $argv[1]; $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
  foreach ($it as $f) { $rel = "hellosquare/".str_replace("\\", "/", substr($f->getPathname(), strlen($base) + 1));
    $f->isDir() ? $zip->addEmptyDir($rel) : $zip->addFile($f->getPathname(), $rel); }
  $zip->close();' "$APP" "$ZIP"
(cd "$ROOT/dist" && sha256sum "hellosquare-$VERSION.zip" > "hellosquare-$VERSION.zip.sha256")

echo "✓ dist/hellosquare-$VERSION.zip ($(du -h "$ZIP" | cut -f1)), PHP $PHP_MIN+"
