#!/usr/bin/env bash
set -euo pipefail

# Runs the PHPUnit tests inside the Nextcloud container.
# Prerequisite: environment is running (scripts/bootstrap-nextcloud.sh).

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
COMPOSE_FILE="$ROOT_DIR/compose.yaml"
NC_SERVICE_NAME="${NC_SERVICE_NAME:-nextcloud-dev}"

if [ ! -f "$ROOT_DIR/.env" ]; then
    set -a
    source "$ROOT_DIR/.env" 2>/dev/null || true
    set +a
fi

echo "[phpunit] Preparing a writable app copy inside the container..."
docker exec -u root "$NC_SERVICE_NAME" bash -lc '
    rm -rf /var/www/html/custom_apps_rw/akomemo &&
    mkdir -p /var/www/html/custom_apps_rw &&
    cp -a /var/www/html/custom_apps/akomemo /var/www/html/custom_apps_rw/ &&
    chown -R www-data:www-data /var/www/html/custom_apps_rw
'

echo "[phpunit] Installing Composer dependencies..."
docker exec -u root "$NC_SERVICE_NAME" bash -lc '
    if ! command -v composer >/dev/null 2>&1; then
        apt-get update -qq
        apt-get install -y -qq --no-install-recommends unzip git curl ca-certificates
        curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
        php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
        rm -f /tmp/composer-setup.php
    fi
'
docker exec -u www-data "$NC_SERVICE_NAME" bash -lc '
    cd /var/www/html/custom_apps_rw/akomemo &&
    composer install --no-interaction --prefer-dist --quiet
'

echo "[phpunit] Running tests..."
docker exec -u www-data "$NC_SERVICE_NAME" bash -lc '
    cd /var/www/html/custom_apps_rw/akomemo &&
    vendor/bin/phpunit --configuration phpunit.xml
'
