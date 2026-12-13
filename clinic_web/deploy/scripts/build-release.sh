#!/usr/bin/env bash
#
# Build a self-contained release tarball (production composer deps + built
# Vite assets) for deploy.sh. Run on a build machine or CI, not the server.
#
#   deploy/scripts/build-release.sh            # -> build/release-<timestamp>.tar.gz
#   deploy/scripts/build-release.sh --skip-tests

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
STAMP="$(date +%Y%m%d%H%M%S)"
OUT_DIR="$ROOT/build"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

cd "$ROOT"

if [[ "${1:-}" != "--skip-tests" ]]; then
    echo "==> Test suite"
    php artisan test --compact
fi

echo "==> Copying sources"
rsync -a \
    --exclude='.git' --exclude='.env' --exclude='.env.*' --exclude='node_modules' --exclude='vendor' \
    --exclude='storage' --exclude='bootstrap/cache/*.php' --exclude='public/storage' --exclude='public/hot' \
    --exclude='build' --exclude='tests' --exclude='.phpunit.result.cache' --exclude='laravel_test' \
    --exclude='.cursor' --exclude='.claude' --exclude='.mcp.json' --exclude='boost.json' \
    --exclude='CLAUDE.md' --exclude='AGENTS.md' \
    "$ROOT/" "$WORK/app/"

cd "$WORK/app"
cp "$ROOT/.env.example" .env.example

echo "==> composer install --no-dev"
composer install --no-dev --prefer-dist --optimize-autoloader --classmap-authoritative --no-interaction --no-progress --no-scripts

echo "==> npm ci && npm run build"
npm ci --no-audit --no-fund
npm run build
rm -rf node_modules public/hot

mkdir -p bootstrap/cache
echo "$STAMP" > RELEASE

mkdir -p "$OUT_DIR"
TARBALL="$OUT_DIR/release-$STAMP.tar.gz"
tar -czf "$TARBALL" -C "$WORK/app" .
sha256sum "$TARBALL" > "$TARBALL.sha256"

echo "==> $TARBALL"
echo "Upload and deploy:"
echo "  scp $TARBALL user@server:/tmp/ && ssh user@server sudo /var/www/clinic-saas/current/deploy/scripts/deploy.sh /tmp/$(basename "$TARBALL")"
