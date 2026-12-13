#!/usr/bin/env bash
#
# Atomic release deploy with automatic rollback.
#
#   sudo deploy/scripts/deploy.sh <release.tar.gz>        # built by build-release.sh
#   sudo deploy/scripts/deploy.sh --git [<branch|tag>]    # clone REPO_URL from ops.env
#   add --first-install on the very first deploy (seeds plans + CMS pages)
#   add --maintenance to show the maintenance page while migrations run
#
# Layout: $APP_PATH/releases/<timestamp>, $APP_PATH/shared/{.env,storage},
# $APP_PATH/current -> active release. Code is root-owned and read-only for
# the clinic user; only storage/ and bootstrap/cache are writable.

set -euo pipefail

[[ $EUID -eq 0 ]] || { echo "Run as root (sudo)."; exit 1; }
# shellcheck source=/dev/null
source /etc/clinic-saas/ops.env

SOURCE=""
GIT_REF=""
FIRST_INSTALL=0
MAINTENANCE=0
while [[ $# -gt 0 ]]; do
    case "$1" in
        --git)
            SOURCE="git"
            GIT_REF="$REPO_BRANCH"
            if [[ $# -gt 1 && "$2" != --* ]]; then GIT_REF="$2"; shift; fi
            shift
            ;;
        --first-install) FIRST_INSTALL=1; shift ;;
        --maintenance) MAINTENANCE=1; shift ;;
        *.tar.gz) SOURCE="$1"; shift ;;
        *) echo "Unknown argument: $1"; exit 1 ;;
    esac
done
[[ -n "$SOURCE" ]] || { echo "Usage: $0 <release.tar.gz> | --git [ref] [--first-install] [--maintenance]"; exit 1; }

RELEASE="$(date +%Y%m%d%H%M%S)"
RELEASE_DIR="$APP_PATH/releases/$RELEASE"
PREVIOUS="$(readlink -f "$APP_PATH/current" 2>/dev/null || true)"
LOG=/var/log/clinic-saas/deploy.log
exec > >(tee -a "$LOG") 2>&1

as_app() { sudo -u clinic -H "$@"; }
artisan() { as_app php "$RELEASE_DIR/artisan" "$@" --no-interaction; }
log() { echo "[$(date '+%F %T')] $*"; }

fail() {
    log "FAILED: $*"
    if [[ $MAINTENANCE -eq 1 && -n "$PREVIOUS" ]]; then
        as_app php "$PREVIOUS/artisan" up || true
    fi
    rm -rf "$RELEASE_DIR"
    exit 1
}
trap 'fail "line $LINENO"' ERR

log "Deploying release $RELEASE from $SOURCE"
mkdir -p "$RELEASE_DIR"
if [[ "$SOURCE" == "git" ]]; then
    [[ -n "$REPO_URL" ]] || fail "REPO_URL is not set in /etc/clinic-saas/ops.env"
    git clone --quiet --depth 1 --branch "$GIT_REF" "$REPO_URL" "$RELEASE_DIR"
    rm -rf "$RELEASE_DIR/.git"
else
    tar -xzf "$SOURCE" -C "$RELEASE_DIR"
fi

cd "$RELEASE_DIR"
if [[ ! -f vendor/autoload.php ]]; then
    log "composer install"
    COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --optimize-autoloader --classmap-authoritative --no-interaction --no-progress
fi
if [[ ! -f public/build/manifest.json ]]; then
    command -v npm >/dev/null || fail "public/build missing and npm not installed; build the release with build-release.sh"
    log "npm ci && npm run build"
    npm ci --no-audit --no-fund && npm run build && rm -rf node_modules
fi

log "Linking shared .env and storage"
rm -rf storage .env public/storage
ln -s "$APP_PATH/shared/storage" storage
ln -s "$APP_PATH/shared/.env" .env
ln -s ../storage/app/public public/storage

log "Permissions"
chown -R root:clinic "$RELEASE_DIR"
find "$RELEASE_DIR" -path "$RELEASE_DIR/vendor" -prune -o -type d -exec chmod 750 {} +
find "$RELEASE_DIR" -path "$RELEASE_DIR/vendor" -prune -o -type f -exec chmod 640 {} +
chmod -R u=rwX,g=rX,o= "$RELEASE_DIR/vendor"
chmod 750 artisan deploy/scripts/*.sh
mkdir -p bootstrap/cache
chown -R clinic:clinic bootstrap/cache
chmod 770 bootstrap/cache

log "Pre-flight checks"
grep -q '^APP_ENV=production' "$APP_PATH/shared/.env" || fail "APP_ENV must be production"
grep -q '^APP_DEBUG=false' "$APP_PATH/shared/.env" || fail "APP_DEBUG must be false"
grep -Eq '^APP_KEY=base64:.{40,}' "$APP_PATH/shared/.env" || fail "APP_KEY missing"
artisan about --only=environment >/dev/null

if [[ $MAINTENANCE -eq 1 && -n "$PREVIOUS" ]]; then
    log "Maintenance mode on"
    as_app php "$PREVIOUS/artisan" down --retry=30 --refresh=15 || true
fi

log "Migrations"
artisan migrate --force
artisan db:seed --class=PermissionSeeder --force
if [[ $FIRST_INSTALL -eq 1 ]]; then
    artisan db:seed --class=PlanSeeder --force
fi
# Creates any missing legal/CMS pages; never overwrites edited content.
artisan db:seed --class=CmsPageSeeder --force

log "Caching config, routes, views, events"
artisan optimize

log "Switching current -> $RELEASE"
ln -sfn "$RELEASE_DIR" "$APP_PATH/current.next"
mv -Tf "$APP_PATH/current.next" "$APP_PATH/current"
trap - ERR

systemctl reload "php$PHP_VERSION-fpm"
as_app php "$APP_PATH/current/artisan" queue:restart
supervisorctl reread >/dev/null && supervisorctl update >/dev/null
supervisorctl start 'clinic-saas-worker:*' >/dev/null || true

if [[ $MAINTENANCE -eq 1 ]]; then
    as_app php "$APP_PATH/current/artisan" up
fi

log "Health check"
healthy=0
for _ in 1 2 3 4 5; do
    if curl -fsS --max-time 10 --resolve "$APP_DOMAIN:443:127.0.0.1" "https://$APP_DOMAIN/up" >/dev/null; then
        healthy=1
        break
    fi
    sleep 3
done

if [[ $healthy -eq 0 ]]; then
    log "Health check failed"
    if [[ -n "$PREVIOUS" && -d "$PREVIOUS" ]]; then
        log "Rolling back to $(basename "$PREVIOUS") (database migrations are NOT rolled back)"
        ln -sfn "$PREVIOUS" "$APP_PATH/current.next"
        mv -Tf "$APP_PATH/current.next" "$APP_PATH/current"
        systemctl reload "php$PHP_VERSION-fpm"
        as_app php "$APP_PATH/current/artisan" queue:restart
    fi
    exit 1
fi

log "Pruning old releases (keeping $KEEP_RELEASES)"
ACTIVE="$(readlink -f "$APP_PATH/current")"
ls -1dt "$APP_PATH"/releases/*/ | sed 's:/$::' | grep -vx "$ACTIVE" | tail -n +"$KEEP_RELEASES" | xargs -r rm -rf

log "Release $RELEASE is live"
