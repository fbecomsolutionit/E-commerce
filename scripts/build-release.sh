#!/usr/bin/env bash
# Builds the ready-to-run package of the current commit:
#   dist/fbecomsolutionit-X.Y.Z.zip         complete shop (PHP packages + built CSS/JS included)
#   dist/fbecomsolutionit-X.Y.Z.zip.sha256  checksum the in-app updater verifies
#   dist/fbecomsolutionit-X.Y.Z.zip.sig     detached OpenSSL signature, when a signing key is set
# Used for new installs (shared hosting, VPS installer) and for in-app updates.
# Needs: git, php 8.3+ (zip extension), composer, node 20+. Run from the repository root:  bash scripts/build-release.sh
#
# Release signing (H-10): set FBECOMSOLUTIONIT_SIGNING_KEY to the path of the release
# private key (PEM) and the ZIP is signed with `openssl dgst -sha256 -sign`.
# The private key must NEVER be committed or put on a shop server: keep it on the
# build machine only. Shops verify with the matching public key (see
# Updater::verifySignature(): config fbecomsolutionit.updates.public_key, or the
# file storage/app/updates/release-public-key.pem on the shop).
# Make a keypair once with:
#   openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:4096 -out release-private.pem
#   openssl pkey -in release-private.pem -pubout -out release-public.pem
set -Eeuo pipefail

COMPOSER_BIN="${COMPOSER_BIN:-composer}"   # e.g. COMPOSER_BIN="php composer.phar"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
VERSION="$(tr -d '[:space:]' < "$ROOT/VERSION")"
[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "VERSION must look like 1.2.3 (got '$VERSION')"; exit 1; }
# CR-1 smoke check: the in-app updater looks for Release::zipName($VERSION) — the file
# this script produces must be exactly that name, or release shops see "no update".
EXPECTED_ZIP="$(php -r 'require $argv[1]; echo App\Domain\Updates\Release::zipName(trim(file_get_contents($argv[2])));' "$ROOT/app/Domain/Updates/Release.php" "$ROOT/VERSION")"
[[ "$EXPECTED_ZIP" == "fbecomsolutionit-$VERSION.zip" ]] || { echo "Release::zipName() says '$EXPECTED_ZIP' but this script builds 'fbecomsolutionit-$VERSION.zip' — fix the name mismatch before publishing."; exit 1; }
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
# Shared hosting counts files: leave out what a running shop never reads.
find vendor -type d \( -name tests -o -name Tests -o -name docs -o -name examples -o -name .github \) -prune -exec rm -rf {} +
mkdir -p public/vendor/livewire && cp vendor/livewire/livewire/dist/{livewire.min.js,livewire.js,manifest.json} public/vendor/livewire/
echo "==> CSS and JavaScript"
npm ci --ignore-scripts --no-audit --no-fund --loglevel=error
npm run build >/dev/null
rm -rf node_modules

echo "==> File list with checksums (release-manifest.json)"
php -r 'require "vendor/autoload.php"; App\Domain\Updates\Manifest::write(getcwd(), $argv[1], $argv[2]);' "$VERSION" "$PHP_MIN"

ZIP="$ROOT/dist/fbecomsolutionit-$VERSION.zip"
rm -f "$ZIP" "$ZIP.sha256" "$ZIP.sig"
echo "==> Packing $ZIP"
# Packed with PHP (works the same on Linux, macOS and Windows Git Bash).
php -r '
  $zip = new ZipArchive; $zip->open($argv[2], ZipArchive::CREATE | ZipArchive::OVERWRITE);
  $base = $argv[1]; $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
  foreach ($it as $f) { $rel = "hellosquare/".str_replace("\\", "/", substr($f->getPathname(), strlen($base) + 1));
    $f->isDir() ? $zip->addEmptyDir($rel) : $zip->addFile($f->getPathname(), $rel); }
  $zip->close();' "$APP" "$ZIP"
(cd "$ROOT/dist" && sha256sum "fbecomsolutionit-$VERSION.zip" > "fbecomsolutionit-$VERSION.zip.sha256")
if [[ -n "${FBECOMSOLUTIONIT_SIGNING_KEY:-}" ]]; then
  [[ -f "$FBECOMSOLUTIONIT_SIGNING_KEY" ]] || { echo "FBECOMSOLUTIONIT_SIGNING_KEY is set but the file does not exist: $FBECOMSOLUTIONIT_SIGNING_KEY"; exit 1; }
  echo "==> Signing $ZIP"
  openssl dgst -sha256 -sign "$FBECOMSOLUTIONIT_SIGNING_KEY" -out "$ZIP.sig" "$ZIP"
  echo "    ✓ signature: fbecomsolutionit-$VERSION.zip.sig"
else
  echo "    ! No FBECOMSOLUTIONIT_SIGNING_KEY set: the release is published unsigned (checksum only)."
fi

echo "✓ dist/fbecomsolutionit-$VERSION.zip ($(du -h "$ZIP" | cut -f1)), PHP $PHP_MIN+"
