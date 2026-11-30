#!/usr/bin/env bash
# Sets up the Nextcloud dev container: installs Composer, enables the app,
# installs dependencies, and runs the test suite once.
set -euo pipefail

echo "[setup] Installing Composer..."
if ! command -v composer >/dev/null 2>&1; then
    apt-get update -qq
    apt-get install -y -qq --no-install-recommends unzip git curl ca-certificates
    curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
    php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
    rm -f /tmp/composer-setup.php
fi

APP_DIR="/var/www/html/custom_apps/akomemo"
mkdir -p "$(dirname "$APP_DIR")"

echo "[setup] Waiting for Nextcloud to be installed..."
for i in $(seq 1 40); do
    if php /var/www/html/occ status --no-ansi >/dev/null 2>&1; then
        break
    fi
    sleep 3
done

echo "[setup] Enabling the app and applying migrations..."
php /var/www/html/occ app:enable akomemo
php /var/www/html/occ upgrade

echo "[setup] Installing Composer dependencies..."
cd "$APP_DIR"
composer install --no-interaction --prefer-dist --quiet

echo "[setup] Running the test suite..."
NEXTCLOUD_ROOT=/var/www/html vendor/bin/phpunit

echo "[setup] Done. Nextcloud is running at http://localhost:8080 (map the port in devcontainer.json if needed)."
