#!/usr/bin/env bash
# =============================================================================
#  Update a FB Ecom Solution IT shop to the newest code.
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
# L-40: the app directory is %-quoted, so a path with a space or a quote cannot break out of the command.
as_app() { sudo -u "$APP_USER" -H bash -c "cd $(printf '%q' "$APP_DIR") && $*"; }

# H-7: a shop installed from a release has no .git, no Node and no Composer — git fetch
# below would fail at once. Refuse early and point at the in-app updater (Admin → System →
# Updates), which is the update path for release installs now that CR-1 is fixed.
if [[ ! -d "$APP_DIR/.git" ]]; then
  echo "✗ This shop was installed from a release (there is no git copy here), so deploy.sh cannot update it."
  echo "  Update it from the admin panel instead: Admin → System → Updates."
  exit 1
fi

DOWN=0
MERGED=0
MIGRATE_ATTEMPTED=0
BEFORE=""
BACKUP_PATH=""
finish() {
  local code=$?
  if (( code != 0 )); then
    # H-7 rollback: put the code back to the commit this run started from, with the
    # matching PHP packages and built assets, instead of only bringing the shop back up
    # on a half-merged tree. Database changes are rolled back one batch below; if that
    # fails, the backup taken at the start is the way back (see docs/BACKUP.md → Restore).
    if (( MIGRATE_ATTEMPTED )); then
      echo "  Rolling the database back one batch…"
      as_app "php artisan migrate:rollback --force" || echo "  ! Could not roll the database back — restore the backup: ${BACKUP_PATH:-docs/BACKUP.md → Restore}."
    fi
    if (( MERGED )) && [[ -n "$BEFORE" ]]; then
      echo "  Rolling the code back to $BEFORE…"
      as_app "git reset --hard '$BEFORE'" || true
      as_app "composer install --no-dev --optimize-autoloader --no-interaction --quiet" || true
      as_app "npm ci --ignore-scripts --no-audit --no-fund --loglevel=error && npm run build >/dev/null" || true
      echo "  Code is back at $BEFORE."
    fi
  fi
  if (( DOWN )); then as_app "php artisan up" || true; fi
  if (( code != 0 )); then
    echo
    echo "✗ The update stopped (see the message above)."
    if [[ -n "$BACKUP_PATH" ]]; then
      echo "  Backup from before this update: $BACKUP_PATH"
      echo "  To restore it fully, see docs/BACKUP.md → Restore."
    else
      echo "  Database changes run inside migrations; if one failed, restore the backup made a minute ago:"
      echo "  docs/BACKUP.md → Restore."
    fi
  fi
}
trap finish EXIT

# L-32: check for hand-edited files BEFORE the backup — a doomed deploy should not burn a backup slot.
echo "==> Checking for hand-edited files"
if [[ -n "$(as_app "git status --porcelain --untracked-files=no")" ]]; then
  echo "✗ Files in $APP_DIR were changed by hand (git status shows them). Commit or undo those changes first."
  exit 1
fi
BEFORE="$(as_app "git rev-parse HEAD")"

echo "==> Backup before updating"
BACKUP_MSG="$(bash "$APP_DIR/scripts/backup.sh")"
echo "$BACKUP_MSG"
BACKUP_PATH="$(printf '%s' "$BACKUP_MSG" | sed -n 's/.*Backup saved: \([^ ]*\).*/\1/p')"

echo "==> Getting the new code ($BRANCH)"
as_app "git fetch --quiet origin '$BRANCH'"

echo "==> Maintenance mode"
as_app "php artisan down --retry=30 --refresh=15"
DOWN=1

as_app "git merge --ff-only --quiet 'origin/$BRANCH'"
MERGED=1
echo "==> PHP packages"
as_app "composer install --no-dev --optimize-autoloader --no-interaction --quiet"
echo "==> CSS and JavaScript"
as_app "npm ci --ignore-scripts --no-audit --no-fund --loglevel=error && npm run build >/dev/null"
echo "==> Database changes"
MIGRATE_ATTEMPTED=1
as_app "php artisan migrate --force"
as_app "php artisan fbecomsolutionit:sync-permissions >/dev/null"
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
