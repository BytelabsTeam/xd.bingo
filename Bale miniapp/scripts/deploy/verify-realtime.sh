#!/usr/bin/env bash
# Post-deploy checks for Telegram Mini App realtime (run on production server).
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

if [[ -f .env ]]; then
  set -a
  # shellcheck disable=SC1091
  source .env
  set +a
fi

CORE_URL="${VITE_NAHSENAS_CORE_BASE_URL:-}"
REALTIME_HOST="${VITE_NAHSENAS_REALTIME_HOST:-}"
REALTIME_PORT="${VITE_NAHSENAS_REALTIME_PORT:-443}"
APP_HEALTH="${APP_URL:-http://127.0.0.1}/up"
MINIAPP_URL="${APP_URL:-http://127.0.0.1}/miniapp/stranger-chat"
COMPOSE_PROD=(docker compose -f docker-compose.yml -f docker-compose.prod.yml)

echo "== Telegram platform health =="
curl -fsS "$APP_HEALTH" >/dev/null && echo "OK: $APP_HEALTH" || { echo "FAIL: $APP_HEALTH" >&2; exit 1; }

echo "== Mini App web route =="
curl -fsS "$MINIAPP_URL" >/dev/null && echo "OK: $MINIAPP_URL" || { echo "FAIL: $MINIAPP_URL (expected HTML, got error)" >&2; exit 1; }

echo "== Vite manifest in production container =="
if ! "${COMPOSE_PROD[@]}" exec -T php test -f public/build/manifest.json; then
  echo "FAIL: public/build/manifest.json missing in php container. Run make prod-up-build." >&2
  exit 1
fi
echo "OK: public/build/manifest.json present in php container"

if [[ -n "$CORE_URL" ]]; then
  echo "== Core reachability =="
  curl -fsS "${CORE_URL%/}/up" >/dev/null && echo "OK: ${CORE_URL%/}/up" || { echo "FAIL: Core /up" >&2; exit 1; }
  curl -fsS "${CORE_URL%/}/api/integration/contract" >/dev/null && echo "OK: integration contract" || { echo "FAIL: contract" >&2; exit 1; }
fi

echo "== Baked VITE realtime in frontend bundle =="
BUILD_DIR="${ROOT_DIR}/public/build/assets"
CONTAINER_BUILD_DIR="/var/www/html/public/build/assets"
if [[ ! -d "$BUILD_DIR" ]]; then
  if "${COMPOSE_PROD[@]}" exec -T php test -d "$CONTAINER_BUILD_DIR"; then
    BUILD_DIR="$CONTAINER_BUILD_DIR"
    BUILD_DIR_IN_CONTAINER=1
  else
    echo "WARN: no public/build/assets on host or in container — was prod-up-build run?" >&2
    exit 1
  fi
fi

if [[ -n "${BUILD_DIR_IN_CONTAINER:-}" ]]; then
  grep_assets() {
    "${COMPOSE_PROD[@]}" exec -T php grep -rq "$1" "$CONTAINER_BUILD_DIR"
  }
else
  grep_assets() {
    grep -rq "$1" "$BUILD_DIR"
  }
fi

if [[ -n "$CORE_URL" ]]; then
  HOST_PATTERN="${CORE_URL#https://}"
  HOST_PATTERN="${HOST_PATTERN#http://}"
  HOST_PATTERN="${HOST_PATTERN%%/*}"
  if ! grep_assets "$HOST_PATTERN"; then
    echo "FAIL: Core host '$HOST_PATTERN' not found in build assets. Rebuild with VITE_NAHSENAS_CORE_BASE_URL." >&2
    exit 1
  fi
  echo "OK: Core host '$HOST_PATTERN' embedded in bundle"
fi

if [[ -n "$REALTIME_HOST" ]]; then
  if ! grep_assets "$REALTIME_HOST"; then
    echo "FAIL: Realtime host '$REALTIME_HOST' not in bundle. Rebuild with VITE_NAHSENAS_REALTIME_HOST." >&2
    exit 1
  fi
  echo "OK: Realtime host '$REALTIME_HOST' embedded in bundle"
fi

if [[ "$REALTIME_PORT" == "443" ]]; then
  echo "OK: production realtime port is 443 (nginx /app proxy)"
else
  echo "WARN: VITE_NAHSENAS_REALTIME_PORT=$REALTIME_PORT (production should use 443)" >&2
fi

echo "Realtime verify passed."
