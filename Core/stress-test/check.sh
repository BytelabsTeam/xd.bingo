#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

ROOT_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
PROD_ENV="${ROOT_DIR}/.env"

failures=0
warnings=0

ok() {
    echo "  OK   $1"
}

warn() {
    echo "  WARN $1"
    warnings=$((warnings + 1))
}

fail() {
    echo "  FAIL $1"
    failures=$((failures + 1))
}

echo "==> Nahsenas stress test preflight"

if [[ ! -f "${SCRIPT_DIR}/.env" ]]; then
    fail "stress-test/.env missing — copy stress-test/.env.example to stress-test/.env"
else
    ok "stress-test/.env exists"
    set -a
    # shellcheck disable=SC1091
    source "${SCRIPT_DIR}/.env"
    set +a
fi

if command -v docker >/dev/null 2>&1 && docker info >/dev/null 2>&1; then
    ok "Docker available (required for k6)"
else
    fail "Docker not available — install Docker or ensure the daemon is running"
fi

if command -v node >/dev/null 2>&1; then
    ok "Node.js available ($(node -v))"
elif command -v docker >/dev/null 2>&1; then
    ok "Node.js not installed — run.sh will use ${NODE_IMAGE:-node:20-alpine} via Docker"
else
    fail "Need Node.js or Docker for bootstrap/WebSocket steps"
fi

if [[ -f "${SCRIPT_DIR}/node_modules/dotenv/package.json" ]] || [[ -d "${SCRIPT_DIR}/node_modules" ]]; then
    ok "stress-test dependencies installed"
else
    warn "node_modules missing — run.sh will install on first run (via npm or Docker)"
fi

if [[ -n "${BASE_URL:-}" ]]; then
    if curl -fsS --max-time 10 "${BASE_URL%/}/up" >/dev/null 2>&1; then
        ok "API reachable at ${BASE_URL} (/up → 200)"
    else
        fail "Cannot reach ${BASE_URL}/up — is the stack up? (make prod-up / docker compose ps)"
    fi
else
    fail "BASE_URL not set in stress-test/.env"
fi

auth_mode="${AUTH_MODE:-local}"
if [[ "$auth_mode" == "integration" ]]; then
    if [[ -n "${INTEGRATION_SECRET:-}" ]]; then
        ok "AUTH_MODE=integration with INTEGRATION_SECRET set"
    else
        fail "AUTH_MODE=integration requires INTEGRATION_SECRET (NAHSENAS_BALE_INTEGRATION_SECRET or NAHSENAS_TELEGRAM_INTEGRATION_SECRET)"
    fi
elif [[ "$auth_mode" == "local" ]]; then
    warn "AUTH_MODE=local only works when APP_ENV=local|testing — use integration on production"
else
    fail "Unknown AUTH_MODE=${auth_mode} (expected local or integration)"
fi

if [[ "${ENABLE_WS:-true}" == "true" ]]; then
    ws_host="${WS_HOST:-localhost}"
    ws_port="${WS_PORT:-8080}"
    ws_scheme="${WS_SCHEME:-ws}"

    if [[ "$ws_scheme" == "ws" && "$ws_port" == "8080" ]]; then
        ok "WebSocket target ${ws_scheme}://${ws_host}:${ws_port} (direct Reverb — recommended on-server)"
    else
        ok "WebSocket target ${ws_scheme}://${ws_host}:${ws_port}"
    fi

    if [[ -z "${REVERB_APP_KEY:-}" ]]; then
        warn "REVERB_APP_KEY empty — bootstrap will try /api/realtime/config"
    else
        ok "REVERB_APP_KEY set"
    fi
fi

if [[ -f "$PROD_ENV" ]]; then
    throttle_api="$(grep -E '^THROTTLE_API=' "$PROD_ENV" 2>/dev/null | tail -1 | cut -d= -f2- || true)"
    case "${throttle_api,,}" in
        false|0|no|off)
            ok "THROTTLE_API=false in server .env (good for stress test)"
            ;;
        "")
            warn "THROTTLE_API not set in server .env (defaults to true — expect 429 under load)"
            ;;
        *)
            warn "THROTTLE_API=${throttle_api} — set THROTTLE_API=false before stress test, restore after"
            ;;
    esac

    reverb_limit="$(grep -E '^REVERB_APP_RATE_LIMITING_ENABLED=' "$PROD_ENV" 2>/dev/null | tail -1 | cut -d= -f2- || true)"
    case "${reverb_limit,,}" in
        true|1|yes|on)
            warn "REVERB_APP_RATE_LIMITING_ENABLED=true — consider false for WS load test"
            ;;
        *)
            ok "Reverb rate limiting disabled or unset"
            ;;
    esac
else
    warn "Server .env not found at ${PROD_ENV} — cannot verify THROTTLE_API"
fi

echo ""
if [[ "$failures" -gt 0 ]]; then
    echo "Preflight failed (${failures} error(s), ${warnings} warning(s))."
    echo "Fix the FAIL items, then run: make stress-test"
    exit 1
fi

if [[ "$warnings" -gt 0 ]]; then
    echo "Preflight passed with ${warnings} warning(s). Review WARN items before load test."
else
    echo "Preflight passed. Run: make stress-test"
fi

exit 0
