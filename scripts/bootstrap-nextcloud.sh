#!/usr/bin/env bash
set -euo pipefail

# Starts the Nextcloud environment and installs the app.
# Requires: .env in the repo root (see .env.example)

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
COMPOSE_FILE="$ROOT_DIR/compose.yaml"
NC_SERVICE_NAME="${NC_SERVICE_NAME:-nextcloud-dev}"
NC_URL="${NC_URL:-http://localhost:8080}"

if [ ! -f "$ROOT_DIR/.env" ]; then
    echo "[bootstrap] .env is missing. Copy .env.example to .env and adjust the values." >&2
    exit 1
fi

set -a
source "$ROOT_DIR/.env"
set +a

compose_exec() {
    docker compose -f "$COMPOSE_FILE" exec -T "$@"
}

echo "[bootstrap] Starting Nextcloud..."
docker compose -f "$COMPOSE_FILE" up -d

echo "[bootstrap] Fixing permissions..."
compose_exec -u root "$NC_SERVICE_NAME" bash -lc '
    for d in /var/www/html/custom_apps /var/www/html/apps /var/www/html/config; do
        if [ -d "$d" ]; then chown -R www-data:www-data "$d" || true; chmod -R 775 "$d" || true; fi
    done
' || true

echo "[bootstrap] Waiting for Nextcloud ($NC_URL)..."
MAX_WAIT="${MAX_WAIT:-120}"
elapsed=0
while [ "$elapsed" -lt "$MAX_WAIT" ]; do
    status_json=$(curl -fsS "$NC_URL/status.php" 2>/dev/null || true)
    installed=$(echo "$status_json" | grep -o '"installed"\s*:\s*\(true\|false\)' | head -n1 | grep -o 'true\|false' || true)
    maintenance=$(echo "$status_json" | grep -o '"maintenance"\s*:\s*\(true\|false\)' | head -n1 | grep -o 'true\|false' || true)
    if [ "$installed" = "true" ] && [ "$maintenance" = "false" ]; then
        echo "[bootstrap] Nextcloud is ready."
        break
    fi
    if [ "$installed" != "true" ] && [ "$elapsed" -ge 10 ]; then
        echo "[bootstrap] Nextcloud not installed; run occ maintenance:install..."
        compose_exec -u www-data "$NC_SERVICE_NAME" \
            php occ maintenance:install \
            --admin-user "${ADMIN_USER:-admin}" \
            --admin-pass "${NEXTCLOUD_ADMIN_PASSWORD}" || true
    fi
    sleep 3
    elapsed=$((elapsed + 3))
done

if [ "${installed:-}" != "true" ]; then
    echo "[bootstrap] Nextcloud did not become ready." >&2
    exit 1
fi

echo "[bootstrap] Enabling the app and applying migrations..."
compose_exec -u www-data "$NC_SERVICE_NAME" php occ app:disable akomemo >/dev/null 2>&1 || true
compose_exec -u www-data "$NC_SERVICE_NAME" php occ app:enable akomemo
compose_exec -u www-data "$NC_SERVICE_NAME" php occ upgrade

echo "[bootstrap] Done. Nextcloud is running at $NC_URL"
