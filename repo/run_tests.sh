#!/usr/bin/env bash
# Orchestrates the full LexRoute test suite inside Docker (plan §10).
# The host needs only Docker + bash. No local PHP, Node, or Postgres.
# All test logic lives in Pest / Vitest / Dusk — this script only sequences steps.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

COMPOSE=(docker compose -f docker/compose.test.yml -p lexroute_test)

cleanup() {
  "${COMPOSE[@]}" down -v --remove-orphans >/dev/null 2>&1 || true
}
trap cleanup EXIT

echo "==> building images"
"${COMPOSE[@]}" build

echo "==> starting database, web server, and chrome"
"${COMPOSE[@]}" up -d db app_web chrome

echo "==> waiting for database"
for _ in $(seq 1 60); do
  if "${COMPOSE[@]}" exec -T db pg_isready -U lexroute -d lexroute_test >/dev/null 2>&1; then
    break
  fi
  sleep 1
done
"${COMPOSE[@]}" exec -T db pg_isready -U lexroute -d lexroute_test >/dev/null

echo "==> installing dependencies"
"${COMPOSE[@]}" run --rm -e COMPOSER_ALLOW_SUPERUSER=1 app bash -lc '
  if [ ! -d vendor ] || [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction --prefer-dist --no-progress
  fi
  if [ ! -d node_modules ] || [ ! -f node_modules/.package-lock.json ]; then
    npm install --no-audit --no-fund --loglevel=error
  fi
'

echo "==> clearing Laravel caches (config / views / compiled / bootstrap)"
"${COMPOSE[@]}" run --rm app bash -lc '
  php artisan config:clear >/dev/null 2>&1 || true
  php artisan view:clear >/dev/null 2>&1 || true
  php artisan cache:clear >/dev/null 2>&1 || true
  rm -f storage/framework/views/*.php storage/framework/cache/*.php 2>/dev/null || true
  rm -f bootstrap/cache/config.php bootstrap/cache/routes-v7.php bootstrap/cache/events.php 2>/dev/null || true
  rm -f bootstrap/cache/packages.php bootstrap/cache/services.php 2>/dev/null || true
'

echo "==> running migrations"
"${COMPOSE[@]}" run --rm app php artisan migrate --force --no-interaction --env=testing

echo "==> waiting for Chrome"
for _ in $(seq 1 60); do
  if "${COMPOSE[@]}" exec -T chrome curl -fs http://localhost:4444/status >/dev/null 2>&1; then
    break
  fi
  sleep 1
done

echo "==> running Pest (with coverage via pcov, min=90%)"
"${COMPOSE[@]}" run --rm app ./vendor/bin/pest --coverage --min=90

echo "==> running JS (Vitest, with coverage gate ≥90%)"
"${COMPOSE[@]}" run --rm app npm test --silent

echo "==> running Dusk browser E2E"
"${COMPOSE[@]}" run --rm app php artisan dusk

echo "==> done"
