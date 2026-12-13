#!/usr/bin/env bash
#
# One-time provisioning of a fresh Ubuntu 22.04 / 24.04 VPS for Clinic SaaS:
# Nginx, PHP-FPM, MySQL, Supervisor, Let's Encrypt, firewall, fail2ban,
# unattended upgrades, the app user, directory layout and ops config.
#
# Usage (as root, from an unpacked release or git checkout):
#   sudo deploy/scripts/provision.sh --domain clinic.example.com --email ops@example.com
#
# Safe to re-run: existing database users, .env and backup keys are kept.

set -euo pipefail

DOMAIN=""
EMAIL=""
PHP_VERSION="8.4"
APP_PATH="/var/www/clinic-saas"
DB_NAME="clinic_saas"
DB_USER="clinic"
SKIP_TLS=0

usage() {
    echo "Usage: $0 --domain <fqdn> --email <letsencrypt-email> [--php 8.4] [--path /var/www/clinic-saas] [--skip-tls]"
    exit 1
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --domain) DOMAIN="$2"; shift 2 ;;
        --email) EMAIL="$2"; shift 2 ;;
        --php) PHP_VERSION="$2"; shift 2 ;;
        --path) APP_PATH="$2"; shift 2 ;;
        --skip-tls) SKIP_TLS=1; shift ;;
        *) usage ;;
    esac
done

[[ -n "$DOMAIN" && -n "$EMAIL" ]] || usage
[[ $EUID -eq 0 ]] || { echo "Run as root (sudo)."; exit 1; }

SOURCE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
DEPLOY_DIR="$SOURCE_DIR/deploy"
OPS_DIR="/etc/clinic-saas"

log() { echo -e "\n==> $*"; }

render() {
    # render <template> <destination> [mode]
    sed -e "s|__APP_DOMAIN__|$DOMAIN|g" \
        -e "s|__APP_PATH__|$APP_PATH|g" \
        -e "s|__PHP_VERSION__|$PHP_VERSION|g" \
        "$1" > "$2"
    chmod "${3:-644}" "$2"
}

log "System packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y software-properties-common ca-certificates curl gnupg unzip git rsync acl \
    ufw fail2ban unattended-upgrades openssl
if ! apt-cache policy "php${PHP_VERSION}-fpm" | grep -q Candidate: || apt-cache policy "php${PHP_VERSION}-fpm" | grep -q "Candidate: (none)"; then
    add-apt-repository -y ppa:ondrej/php
    apt-get update -y
fi
apt-get install -y nginx mysql-server supervisor certbot \
    "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-mbstring" \
    "php${PHP_VERSION}-xml" "php${PHP_VERSION}-curl" "php${PHP_VERSION}-zip" "php${PHP_VERSION}-gd" \
    "php${PHP_VERSION}-intl" "php${PHP_VERSION}-bcmath" "php${PHP_VERSION}-opcache" "php${PHP_VERSION}-readline"

if ! command -v composer >/dev/null; then
    log "Composer"
    EXPECTED="$(curl -fsSL https://composer.github.io/installer.sig)"
    curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
    ACTUAL="$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
    [[ "$EXPECTED" == "$ACTUAL" ]] || { echo "Composer installer checksum mismatch"; exit 1; }
    php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer --quiet
    rm -f /tmp/composer-setup.php
fi

log "Timezone, unattended security upgrades"
timedatectl set-timezone Asia/Kolkata || true
dpkg-reconfigure -f noninteractive unattended-upgrades

log "App user and directory layout ($APP_PATH)"
id clinic >/dev/null 2>&1 || useradd --system --create-home --home-dir "/home/clinic" --shell /bin/bash clinic
# Nginx (www-data) reads public/ through the clinic group; it never reads .env.
usermod -aG clinic www-data

mkdir -p "$APP_PATH"/{releases,shared} \
    "$APP_PATH"/shared/storage/{app/public,app/private,app/monitoring,framework/cache/data,framework/sessions,framework/views,logs} \
    /var/log/clinic-saas /var/log/php-fpm /var/www/letsencrypt /var/backups/clinic-saas "$OPS_DIR"
chown root:clinic "$APP_PATH" "$APP_PATH/releases" "$APP_PATH/shared"
chmod 750 "$APP_PATH" "$APP_PATH/releases" "$APP_PATH/shared"
chown -R clinic:clinic "$APP_PATH/shared/storage" /var/log/clinic-saas
find "$APP_PATH/shared/storage" -type d -exec chmod 2770 {} +
chmod 700 "$OPS_DIR" /var/backups/clinic-saas

log "MySQL database and user"
systemctl enable --now mysql
mysql --protocol=socket -uroot <<SQL
DELETE FROM mysql.user WHERE User='';
DROP DATABASE IF EXISTS test;
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
FLUSH PRIVILEGES;
SQL

if [[ ! -f "$APP_PATH/shared/.env" ]]; then
    DB_PASSWORD="$(openssl rand -base64 33 | tr -d '/+=' | cut -c1-32)"
    mysql --protocol=socket -uroot <<SQL
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES, CREATE TEMPORARY TABLES
    ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL

    log "Writing $APP_PATH/shared/.env"
    APP_KEY="base64:$(openssl rand -base64 32)"
    HEALTH_TOKEN="$(openssl rand -hex 24)"
    sed -e "s|__APP_DOMAIN__|$DOMAIN|g" \
        -e "s|__APP_PATH__|$APP_PATH|g" \
        -e "s|__APP_KEY__|$APP_KEY|g" \
        -e "s|__DB_DATABASE__|$DB_NAME|g" \
        -e "s|__DB_USERNAME__|$DB_USER|g" \
        -e "s|__DB_PASSWORD__|$DB_PASSWORD|g" \
        -e "s|__HEALTH_TOKEN__|$HEALTH_TOKEN|g" \
        "$DEPLOY_DIR/env.production.example" > "$APP_PATH/shared/.env"
    chown clinic:clinic "$APP_PATH/shared/.env"
    chmod 600 "$APP_PATH/shared/.env"
else
    echo "Keeping existing $APP_PATH/shared/.env"
fi

log "Backup encryption key and ops config ($OPS_DIR)"
if [[ ! -f "$OPS_DIR/backup.key" ]]; then
    openssl rand -base64 48 > "$OPS_DIR/backup.key"
    chmod 600 "$OPS_DIR/backup.key"
    echo "!! New backup key at $OPS_DIR/backup.key - copy it to a password manager NOW."
    echo "!! Backups cannot be restored without it."
fi
if [[ ! -f "$OPS_DIR/ops.env" ]]; then
    cat > "$OPS_DIR/ops.env" <<EOF
# Read by deploy.sh, backup.sh, restore.sh and test-restore.sh.
APP_PATH=$APP_PATH
APP_DOMAIN=$DOMAIN
PHP_VERSION=$PHP_VERSION
DB_NAME=$DB_NAME
# Optional git source for deploy.sh (otherwise pass a release tarball).
REPO_URL=
REPO_BRANCH=main
KEEP_RELEASES=5
BACKUP_DIR=/var/backups/clinic-saas
BACKUP_KEY_FILE=$OPS_DIR/backup.key
KEEP_DAILY=14
KEEP_WEEKLY=8
KEEP_MONTHLY=12
# Off-site copy with rclone (e.g. "b2:clinic-backups" or "s3:bucket/path").
# Install rclone and run "rclone config" as root first. Strongly recommended.
RCLONE_REMOTE=
RESTORE_TEST_DB=clinic_restore_test
EOF
    chmod 600 "$OPS_DIR/ops.env"
fi

log "PHP-FPM"
render "$DEPLOY_DIR/php/clinic-saas-pool.conf" "/etc/php/$PHP_VERSION/fpm/pool.d/clinic-saas.conf"
render "$DEPLOY_DIR/php/99-clinic-saas.ini" "/etc/php/$PHP_VERSION/fpm/conf.d/99-clinic-saas.ini"
# CLI: same tuning but keep opcache off and timestamps irrelevant.
render "$DEPLOY_DIR/php/99-clinic-saas.ini" "/etc/php/$PHP_VERSION/cli/conf.d/99-clinic-saas.ini"
rm -f "/etc/php/$PHP_VERSION/fpm/pool.d/www.conf"
php-fpm"$PHP_VERSION" -t
systemctl enable --now "php$PHP_VERSION-fpm"
systemctl reload "php$PHP_VERSION-fpm"

log "Nginx + Let's Encrypt"
rm -f /etc/nginx/sites-enabled/default
SITE=/etc/nginx/sites-available/clinic-saas
if [[ ! -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]]; then
    # Bootstrap: HTTP-only server so certbot can answer the ACME challenge.
    cat > "$SITE" <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN;
    location ^~ /.well-known/acme-challenge/ { root /var/www/letsencrypt; default_type text/plain; }
    location / { return 503; }
}
EOF
    ln -sfn "$SITE" /etc/nginx/sites-enabled/clinic-saas
    nginx -t && systemctl reload nginx
    if [[ $SKIP_TLS -eq 0 ]]; then
        certbot certonly --webroot -w /var/www/letsencrypt -d "$DOMAIN" \
            --email "$EMAIL" --agree-tos --no-eff-email --non-interactive
    fi
fi
if [[ -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]]; then
    render "$DEPLOY_DIR/nginx/clinic-saas.conf" "$SITE"
    ln -sfn "$SITE" /etc/nginx/sites-enabled/clinic-saas
    # Restart (not reload) so www-data's new clinic group membership applies.
    nginx -t && systemctl restart nginx
    mkdir -p /etc/letsencrypt/renewal-hooks/deploy
    printf '#!/bin/sh\nsystemctl reload nginx\n' > /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh
    chmod 755 /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh
    nginx -t && systemctl reload nginx
    systemctl enable --now certbot.timer 2>/dev/null || true
else
    echo "!! No certificate yet (--skip-tls or certbot failed). Re-run provision.sh once DNS points here."
fi

log "Supervisor, cron, logrotate"
render "$DEPLOY_DIR/supervisor/clinic-saas-worker.conf" /etc/supervisor/conf.d/clinic-saas-worker.conf
render "$DEPLOY_DIR/cron/clinic-saas" /etc/cron.d/clinic-saas 644
render "$DEPLOY_DIR/logrotate/clinic-saas" /etc/logrotate.d/clinic-saas 644
systemctl enable --now supervisor

log "Firewall and fail2ban"
ufw allow OpenSSH
ufw allow 'Nginx Full'
ufw --force enable
cat > /etc/fail2ban/jail.d/clinic-saas.local <<EOF
[sshd]
enabled = true

[nginx-limit-req]
enabled  = true
port     = http,https
logpath  = /var/log/nginx/clinic-saas.error.log
maxretry = 20
findtime = 600
bantime  = 3600
EOF
systemctl enable --now fail2ban
systemctl restart fail2ban

log "Done"
cat <<EOF

Next steps:
  1. Fill in the secrets in $APP_PATH/shared/.env (mail, Razorpay, FCM, WhatsApp, LEGAL_*).
  2. Store $OPS_DIR/backup.key in your password manager.
  3. Deploy:   sudo $APP_PATH/current/deploy/scripts/deploy.sh <release.tar.gz>
     (first time: sudo $DEPLOY_DIR/scripts/deploy.sh <release.tar.gz> --first-install)
  4. Verify:   deploy/scripts/smoke-test.sh https://$DOMAIN
EOF
