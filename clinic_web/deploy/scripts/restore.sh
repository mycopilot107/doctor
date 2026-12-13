#!/usr/bin/env bash
#
# Restore an encrypted backup set.
#
#   sudo deploy/scripts/restore.sh <backup-prefix|manifest.json> --database <name> [--documents] [--production]
#
#   <backup-prefix>  e.g. /var/backups/clinic-saas/daily/clinic-20261127-023000
#   --database       target database (created if missing)
#   --documents      also restore storage/app/private (production only)
#   --production     required when the target is the live database; puts the
#                    app in maintenance mode and takes a safety backup first

set -euo pipefail
umask 077

[[ $EUID -eq 0 ]] || { echo "Run as root (sudo)."; exit 1; }
# shellcheck source=/dev/null
source /etc/clinic-saas/ops.env

PREFIX=""
TARGET_DB=""
WITH_DOCS=0
PRODUCTION=0
while [[ $# -gt 0 ]]; do
    case "$1" in
        --database) TARGET_DB="$2"; shift 2 ;;
        --documents) WITH_DOCS=1; shift ;;
        --production) PRODUCTION=1; shift ;;
        *) PREFIX="${1%.manifest.json}"; shift ;;
    esac
done

[[ -n "$PREFIX" && -n "$TARGET_DB" ]] || { echo "Usage: $0 <backup-prefix> --database <name> [--documents] [--production]"; exit 1; }
[[ "$TARGET_DB" =~ ^[A-Za-z0-9_]+$ ]] || { echo "Invalid database name"; exit 1; }
DB_FILE="$PREFIX.sql.gz.enc"
DOC_FILE="$PREFIX.documents.tar.gz.enc"
MANIFEST="$PREFIX.manifest.json"
[[ -f "$DB_FILE" && -f "$MANIFEST" ]] || { echo "Backup set not found: $PREFIX"; exit 1; }

if [[ "$TARGET_DB" == "$DB_NAME" && $PRODUCTION -eq 0 ]]; then
    echo "Refusing to overwrite the live database without --production."
    exit 1
fi

decrypt() { openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$BACKUP_KEY_FILE" -in "$1"; }

echo "Verifying checksums"
for file in "$DB_FILE" "$DOC_FILE"; do
    [[ -f "$file" ]] || continue
    expected="$(grep -o "\"$(basename "$file")\": \"[a-f0-9]*\"" "$MANIFEST" | cut -d'"' -f4)"
    actual="$(sha256sum "$file" | cut -d' ' -f1)"
    [[ "$expected" == "$actual" ]] || { echo "Checksum mismatch: $file"; exit 1; }
done

if [[ $PRODUCTION -eq 1 ]]; then
    read -r -p "Overwrite LIVE database $TARGET_DB from $(basename "$PREFIX")? Type the database name to confirm: " answer
    [[ "$answer" == "$TARGET_DB" ]] || { echo "Aborted."; exit 1; }
    echo "Safety backup of the current state"
    "$(dirname "$0")/backup.sh"
    sudo -u clinic -H php "$APP_PATH/current/artisan" down --retry=60 || true
    trap 'sudo -u clinic -H php "$APP_PATH/current/artisan" up || true' EXIT
fi

echo "Restoring database into $TARGET_DB"
mysql --protocol=socket -uroot -e "DROP DATABASE IF EXISTS \`$TARGET_DB\`; CREATE DATABASE \`$TARGET_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
decrypt "$DB_FILE" | gunzip | mysql --protocol=socket -uroot --default-character-set=utf8mb4 "$TARGET_DB"

if [[ $WITH_DOCS -eq 1 ]]; then
    [[ $PRODUCTION -eq 1 ]] || { echo "--documents only applies with --production"; exit 1; }
    echo "Restoring patient documents"
    PRIVATE="$APP_PATH/shared/storage/app/private"
    mv "$PRIVATE" "$PRIVATE.before-restore-$(date +%s)"
    decrypt "$DOC_FILE" | tar -C "$APP_PATH/shared/storage/app" -xzf -
    chown -R clinic:clinic "$PRIVATE"
fi

if [[ $PRODUCTION -eq 1 ]]; then
    sudo -u clinic -H php "$APP_PATH/current/artisan" optimize:clear >/dev/null
    sudo -u clinic -H php "$APP_PATH/current/artisan" optimize >/dev/null
    sudo -u clinic -H php "$APP_PATH/current/artisan" queue:restart
fi

echo "Restore of $(basename "$PREFIX") into $TARGET_DB complete."
