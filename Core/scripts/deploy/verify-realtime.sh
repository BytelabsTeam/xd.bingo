#!/usr/bin/env bash
# Post-deploy checks for Core Reverb (run on production server).
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

COMPOSE="docker compose -f docker-compose.yml -f docker-compose.prod.yml"

if [[ -f .env ]]; then
  set -a
  # shellcheck disable=SC1091
  source .env
  set +a
fi

APP_HEALTH="${APP_URL:-http://127.0.0.1}/up"
CLIENT_HOST="${REVERB_CLIENT_HOST:-${VITE_REVERB_HOST:-}}"
CLIENT_PORT="${REVERB_CLIENT_PORT:-${VITE_REVERB_PORT:-443}}"

echo "== Core health =="
curl -fsS "$APP_HEALTH" >/dev/null && echo "OK: $APP_HEALTH" || { echo "FAIL: $APP_HEALTH" >&2; exit 1; }

echo "== Reverb container =="
if $COMPOSE ps reverb 2>/dev/null | grep -qE 'running|Up'; then
  echo "OK: reverb service running"
else
  echo "FAIL: reverb service not running" >&2
  $COMPOSE ps reverb || true
  exit 1
fi

echo "== Client Reverb config =="
if [[ -n "$CLIENT_HOST" ]]; then
  echo "REVERB_CLIENT_HOST=$CLIENT_HOST REVERB_CLIENT_PORT=$CLIENT_PORT"
else
  echo "WARN: REVERB_CLIENT_HOST unset — /api/realtime/config may return Docker-internal host" >&2
fi

if [[ "$CLIENT_PORT" == "443" ]]; then
  echo "OK: client port 443 (TLS via CDN/nginx /app)"
else
  echo "WARN: REVERB_CLIENT_PORT=$CLIENT_PORT (browsers on HTTPS should use 443)" >&2
fi

if [[ -n "${NAHSENAS_TELEGRAM_WEBHOOK_URL:-}" ]]; then
  echo "OK: NAHSENAS_TELEGRAM_WEBHOOK_URL=$NAHSENAS_TELEGRAM_WEBHOOK_URL"
else
  echo "WARN: NAHSENAS_TELEGRAM_WEBHOOK_URL not set" >&2
fi

echo "Core realtime verify passed."
