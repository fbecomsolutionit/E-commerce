#!/usr/bin/env bash
# =============================================================================
#  Back up a FB Ecom Solution IT shop: database + uploaded images + .env.
#  Runs every night at 03:30 (added by scripts/install.sh) and before each update.
#  Manual run:  sudo bash scripts/backup.sh
#
#  Backups go to /var/backups/hellosquare (BACKUP_DIR) and are kept 14 days
#  (BACKUP_KEEP_DAYS). Copy them OFF the server too — see docs/BACKUP.md.
#  The .env file is included because it holds APP_KEY, which unlocks the API
#  keys saved in the admin panel: keep backups private.
#
#  Safety (H-9 / M-23): this script runs as root and deletes old backups, so
#  BACKUP_DIR must stay under /var/backups/ and KEEP_DAYS must be a
#  non-negative integer — anything else refuses to run. A backup is built in
#  a temp directory and only moved into place after its SHA256SUMS verifies,
#  so a failed run never leaves a partial backup behind; the restore side
#  must refuse directories without a valid SHA256SUMS (see the fix report).
# =============================================================================
set -Eeuo pipefail
umask 077

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/hellosquare}"
KEEP_DAYS="${BACKUP_KEEP_DAYS:-14}"
STAMP="$(date +%Y-%m-%d_%H%M)"

# H-9: refuse unless BACKUP_DIR is a real sub-directory of /var/backups.
# (The pattern needs something after the slash, so /var/backups itself is refused too:
# pruning there would delete other programs' backups.)
case "$BACKUP_DIR" in
  /var/backups/?*) ;;
  *) echo "Refusing to run: BACKUP_DIR='$BACKUP_DIR' is not under /var/backups/." >&2; exit 1 ;;
esac
# H-9: KEEP_DAYS must be a non-negative integer (0 keeps only today's backups).
[[ "$KEEP_DAYS" =~ ^[0-9]+$ ]] || { echo "Refusing to run: BACKUP_KEEP_DAYS='$KEEP_DAYS' is not a non-negative integer." >&2; exit 1; }

# M-23: build in a temp directory; only the finished, verified backup is moved into place.
BUILD_DIR="$BACKUP_DIR/.tmp-$STAMP-$$"
TARGET="$BACKUP_DIR/$STAMP"
CNF=""
cleanup() {
  [[ -n "$CNF" ]] && rm -f -- "$CNF"
  # Only the temp build dir is ever removed here: TARGET, once moved into place, is a finished backup.
  rm -rf -- "$BUILD_DIR"
}
trap cleanup EXIT

get_env() { grep -E "^$1=" "$APP_DIR/.env" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

[[ -f "$APP_DIR/.env" ]] || { echo "No .env found in $APP_DIR"; exit 1; }
mkdir -p "$BUILD_DIR"

DB_NAME="$(get_env DB_DATABASE)"
DB_USER="$(get_env DB_USERNAME)"
DB_PASS="$(get_env DB_PASSWORD)"
DB_HOST="$(get_env DB_HOST)"; DB_HOST="${DB_HOST:-127.0.0.1}"

# Password via a private option file, never on the command line (visible in `ps`).
CNF="$(mktemp)"
printf '[client]\nuser=%s\npassword=%s\nhost=%s\n' "$DB_USER" "$DB_PASS" "$DB_HOST" > "$CNF"

mariadb-dump --defaults-extra-file="$CNF" --single-transaction --quick --routines --triggers \
  --default-character-set=utf8mb4 "$DB_NAME" | gzip -6 > "$BUILD_DIR/database.sql.gz"
tar -czf "$BUILD_DIR/uploads.tar.gz" -C "$APP_DIR/storage/app" public
cp "$APP_DIR/.env" "$BUILD_DIR/env.txt"
( cd "$BUILD_DIR" && sha256sum database.sql.gz uploads.tar.gz env.txt > SHA256SUMS )
# Verify the checksums we just wrote before the backup becomes visible.
( cd "$BUILD_DIR" && sha256sum -c SHA256SUMS >/dev/null )

[[ -e "$TARGET" ]] && { echo "Refusing: backup target $TARGET already exists." >&2; exit 1; }
mv "$BUILD_DIR" "$TARGET"

# H-9: prune old backups. find already limits candidates to directories directly
# under BACKUP_DIR; the case check below is the second line of defence before
# rm -rf runs as root, so a surprising path is skipped, never deleted.
find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -print0 |
while IFS= read -r -d '' old; do
  case "$old" in
    "$BACKUP_DIR"/*) rm -rf -- "$old" ;;
    *) echo "Skipping unexpected prune target (not under BACKUP_DIR): $old" >&2 ;;
  esac
done

echo "✓ Backup saved: $TARGET ($(du -sh "$TARGET" | cut -f1))"
