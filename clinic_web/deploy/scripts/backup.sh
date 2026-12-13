#!/usr/bin/env bash
#
# Nightly encrypted backup of the MySQL database and private patient
# documents (storage/app/private), with daily/weekly/monthly rotation and an
# optional off-site copy via rclone. Writes a status file that the app's
# health monitor alerts on.
#
#   sudo deploy/scripts/backup.sh
#
# Files: $BACKUP_DIR/{daily,weekly,monthly}/clinic-<stamp>.{sql.gz.enc,documents.tar.gz.enc,manifest.json}
# Encryption: AES-256-CBC, PBKDF2 (200k iterations), key in $BACKUP_KEY_FILE.

set -euo pipefail
umask 077

[[ $EUID -eq 0 ]] || { echo "Run as root (sudo)."; exit 1; }
# shellcheck source=/dev/null
source /etc/clinic-saas/ops.env

STAMP="$(date +%Y%m%d-%H%M%S)"
DAILY="$BACKUP_DIR/daily"
STATUS_FILE="$APP_PATH/shared/storage/app/monitoring/backup.json"
mkdir -p "$DAILY" "$BACKUP_DIR/weekly" "$BACKUP_DIR/monthly" "$(dirname "$STATUS_FILE")"

write_status() {
    # write_status <ok:true|false> <message>
    local tmp
    tmp="$(mktemp)"
    printf '{"ok":%s,"finished_at":"%s","message":"%s","stamp":"%s"}\n' \
        "$1" "$(date -Iseconds)" "$2" "$STAMP" > "$tmp"
    install -o clinic -g clinic -m 640 "$tmp" "$STATUS_FILE"
    rm -f "$tmp"
}
trap 'write_status false "backup failed at line $LINENO"; echo "Backup FAILED"' ERR

encrypt() { openssl enc -aes-256-cbc -salt -pbkdf2 -iter 200000 -pass "file:$BACKUP_KEY_FILE"; }

[[ -s "$BACKUP_KEY_FILE" ]] || { write_status false "missing backup key"; exit 1; }

DB_FILE="$DAILY/clinic-$STAMP.sql.gz.enc"
DOC_FILE="$DAILY/clinic-$STAMP.documents.tar.gz.enc"
MANIFEST="$DAILY/clinic-$STAMP.manifest.json"

echo "[$(date '+%F %T')] Dumping $DB_NAME"
mysqldump --protocol=socket -uroot \
    --single-transaction --quick --routines --triggers --events --hex-blob \
    --set-gtid-purged=OFF --no-tablespaces --default-character-set=utf8mb4 \
    "$DB_NAME" | gzip -6 | encrypt > "$DB_FILE"

echo "[$(date '+%F %T')] Archiving patient documents"
tar -C "$APP_PATH/shared/storage/app" -czf - private | encrypt > "$DOC_FILE"

# Row counts let test-restore.sh prove the restored copy is complete.
COUNTS="$(mysql --protocol=socket -uroot -N -B "$DB_NAME" -e "
    SELECT CONCAT('{',
        '\"clinics\":', (SELECT COUNT(*) FROM clinics), ',',
        '\"users\":', (SELECT COUNT(*) FROM users), ',',
        '\"patients\":', (SELECT COUNT(*) FROM patients), ',',
        '\"appointments\":', (SELECT COUNT(*) FROM appointments), ',',
        '\"prescriptions\":', (SELECT COUNT(*) FROM prescriptions), ',',
        '\"invoices\":', (SELECT COUNT(*) FROM invoices), ',',
        '\"migrations\":', (SELECT COUNT(*) FROM migrations),
    '}')")"
DOC_COUNT="$(find "$APP_PATH/shared/storage/app/private" -type f | wc -l)"

cat > "$MANIFEST" <<EOF
{
  "stamp": "$STAMP",
  "database": "$DB_NAME",
  "row_counts": $COUNTS,
  "document_files": $DOC_COUNT,
  "sha256": {
    "$(basename "$DB_FILE")": "$(sha256sum "$DB_FILE" | cut -d' ' -f1)",
    "$(basename "$DOC_FILE")": "$(sha256sum "$DOC_FILE" | cut -d' ' -f1)"
  }
}
EOF

# Weekly (Sunday) and monthly (1st) copies are hard links: no extra space.
if [[ "$(date +%u)" == "7" ]]; then
    ln -f "$DB_FILE" "$DOC_FILE" "$MANIFEST" "$BACKUP_DIR/weekly/"
fi
if [[ "$(date +%d)" == "01" ]]; then
    ln -f "$DB_FILE" "$DOC_FILE" "$MANIFEST" "$BACKUP_DIR/monthly/"
fi

prune() {
    # prune <dir> <keep>: keep the newest <keep> backup sets.
    ls -1t "$1"/clinic-*.manifest.json 2>/dev/null | tail -n +"$(($2 + 1))" | while read -r manifest; do
        rm -f "${manifest%.manifest.json}".*
    done
}
prune "$DAILY" "$KEEP_DAILY"
prune "$BACKUP_DIR/weekly" "$KEEP_WEEKLY"
prune "$BACKUP_DIR/monthly" "$KEEP_MONTHLY"

if [[ -n "${RCLONE_REMOTE:-}" ]]; then
    echo "[$(date '+%F %T')] Off-site sync to $RCLONE_REMOTE"
    rclone sync "$BACKUP_DIR" "$RCLONE_REMOTE" --transfers 2 --checksum
fi

SIZE="$(du -ch "$DB_FILE" "$DOC_FILE" | tail -n 1 | cut -f1)"
write_status true "database + $DOC_COUNT documents, $SIZE${RCLONE_REMOTE:+, synced off-site}"
echo "[$(date '+%F %T')] Backup $STAMP complete ($SIZE)"
