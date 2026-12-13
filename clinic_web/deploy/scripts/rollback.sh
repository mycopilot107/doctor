#!/usr/bin/env bash
#
# Point "current" back at the previous release (or a named one).
#   sudo deploy/scripts/rollback.sh [<release-timestamp>]
# Database migrations are not reversed; restore a backup if a migration
# damaged data (see restore.sh).

set -euo pipefail

[[ $EUID -eq 0 ]] || { echo "Run as root (sudo)."; exit 1; }
# shellcheck source=/dev/null
source /etc/clinic-saas/ops.env

CURRENT="$(readlink -f "$APP_PATH/current")"

if [[ -n "${1:-}" ]]; then
    TARGET="$APP_PATH/releases/$1"
else
    TARGET="$(ls -1dt "$APP_PATH"/releases/*/ | sed 's:/$::' | grep -vx "$CURRENT" | head -n 1)"
fi

[[ -d "$TARGET" ]] || { echo "No release to roll back to."; exit 1; }

echo "Rolling back: $(basename "$CURRENT") -> $(basename "$TARGET")"
ln -sfn "$TARGET" "$APP_PATH/current.next"
mv -Tf "$APP_PATH/current.next" "$APP_PATH/current"
systemctl reload "php$PHP_VERSION-fpm"
sudo -u clinic -H php "$APP_PATH/current/artisan" queue:restart
echo "Now serving $(basename "$TARGET")."
