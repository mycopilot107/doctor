#!/usr/bin/env bash
#
# Restore drill: restore the newest backup into a scratch database, compare
# row counts with the backup manifest, check the document archive, then
# drop the scratch database. Runs weekly from cron; the result feeds the
# app's health monitor (storage/app/monitoring/restore-test.json).
#
#   sudo deploy/scripts/test-restore.sh [<backup-prefix>]

set -euo pipefail
umask 077

[[ $EUID -eq 0 ]] || { echo "Run as root (sudo)."; exit 1; }
# shellcheck source=/dev/null
source /etc/clinic-saas/ops.env

SCRATCH="${RESTORE_TEST_DB:-clinic_restore_test}"
STATUS_FILE="$APP_PATH/shared/storage/app/monitoring/restore-test.json"
START="$(date +%s)"

PREFIX="${1:-}"
if [[ -z "$PREFIX" ]]; then
    LATEST="$(ls -1t "$BACKUP_DIR"/daily/clinic-*.manifest.json 2>/dev/null | head -n 1 || true)"
    PREFIX="${LATEST%.manifest.json}"
fi

write_status() {
    local tmp
    tmp="$(mktemp)"
    printf '{"ok":%s,"finished_at":"%s","message":"%s","backup":"%s","seconds":%s}\n' \
        "$1" "$(date -Iseconds)" "$2" "$(basename "${PREFIX:-none}")" "$(( $(date +%s) - START ))" > "$tmp"
    install -o clinic -g clinic -m 640 "$tmp" "$STATUS_FILE"
    rm -f "$tmp"
}

cleanup() { mysql --protocol=socket -uroot -e "DROP DATABASE IF EXISTS \`$SCRATCH\`;" || true; }
trap cleanup EXIT
trap 'write_status false "restore drill failed at line $LINENO"; echo "Restore drill FAILED"' ERR

[[ -n "$PREFIX" && -f "$PREFIX.manifest.json" ]] || { write_status false "no backup found"; exit 1; }
[[ "$SCRATCH" != "$DB_NAME" ]] || { write_status false "scratch database must differ from live"; exit 1; }

echo "[$(date '+%F %T')] Restoring $(basename "$PREFIX") into $SCRATCH"
"$(dirname "$0")/restore.sh" "$PREFIX" --database "$SCRATCH"

echo "Comparing row counts with the manifest"
for table in clinics users patients appointments prescriptions invoices migrations; do
    expected="$(grep -o "\"$table\":[0-9]*" "$PREFIX.manifest.json" | head -n 1 | cut -d: -f2)"
    actual="$(mysql --protocol=socket -uroot -N -B "$SCRATCH" -e "SELECT COUNT(*) FROM \`$table\`")"
    if [[ "$expected" != "$actual" ]]; then
        write_status false "$table: expected $expected rows, restored $actual"
        echo "Mismatch in $table: expected $expected, got $actual"
        exit 1
    fi
    echo "  $table: $actual"
done

echo "Checking the document archive"
expected_docs="$(grep -o '"document_files": [0-9]*' "$PREFIX.manifest.json" | grep -o '[0-9]*$')"
actual_docs="$(openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$BACKUP_KEY_FILE" -in "$PREFIX.documents.tar.gz.enc" \
    | tar -tzf - | grep -vc '/$' || true)"
if [[ "$expected_docs" != "$actual_docs" ]]; then
    write_status false "documents: expected $expected_docs files, archive has $actual_docs"
    exit 1
fi

write_status true "restored $(basename "$PREFIX"): row counts and $actual_docs documents verified"
echo "[$(date '+%F %T')] Restore drill passed"
