#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

if [[ ! -f .env ]]; then
    echo "Missing .env — copy .env.example to .env and edit it."
    exit 1
fi

set -a
# shellcheck disable=SC1091
source .env
set +a

STRESS_MODE="${STRESS_MODE:-full}"

if [[ "$STRESS_MODE" == "chat_send" ]]; then
    THINK_TIME_MS="${CHAT_STRESS_THINK_TIME_MS:-0}"
    ENABLE_WS="${CHAT_STRESS_ENABLE_WS:-false}"
    RAMP_UP="${CHAT_STRESS_RAMP_UP:-30s}"
    DURATION="${CHAT_STRESS_DURATION:-3m}"
    K6_SCRIPT="chat-send.js"
    export THINK_TIME_MS ENABLE_WS RAMP_UP DURATION
else
    K6_SCRIPT="main.js"
fi

export STRESS_MODE

NODE_IMAGE="${NODE_IMAGE:-node:20-alpine}"

TIMESTAMP="$(date -u +"%Y-%m-%dT%H-%M-%SZ")"
REPORT_DIR="${SCRIPT_DIR}/reports/${TIMESTAMP}"
REPORT_DIR_DOCKER="/stress-test/reports/${TIMESTAMP}"
mkdir -p "$REPORT_DIR" "${SCRIPT_DIR}/logs"

export REPORT_DIR

has_local_node() {
    command -v node >/dev/null 2>&1
}

has_docker() {
    command -v docker >/dev/null 2>&1 && docker info >/dev/null 2>&1
}

docker_node_run() {
    local detach=false
    local name=""
    local log_file=""

    while [[ $# -gt 0 ]]; do
        case "$1" in
            --detach)
                detach=true
                shift
                ;;
            --name)
                name="$2"
                shift 2
                ;;
            --log-file)
                log_file="$2"
                shift 2
                ;;
            --)
                shift
                break
                ;;
            *)
                break
                ;;
        esac
    done

    local args=(
        run --rm
        --network host
        --user "$(id -u):$(id -g)"
        -v "${SCRIPT_DIR}:/stress-test"
        -w /stress-test
        --env-file "${SCRIPT_DIR}/.env"
        -e "REPORT_DIR=${REPORT_DIR_DOCKER}"
    )

    if [[ "$detach" == true ]]; then
        args=(run --rm -d)
        args+=(--network host)
        args+=(--user "$(id -u):$(id -g)")
        args+=(-v "${SCRIPT_DIR}:/stress-test")
        args+=(-w /stress-test)
        args+=(--env-file "${SCRIPT_DIR}/.env")
        args+=(-e "REPORT_DIR=${REPORT_DIR_DOCKER}")
        if [[ -n "$name" ]]; then
            args+=(--name "$name")
        fi
    fi

    if [[ -n "${WS_GRACE_MS:-}" ]]; then
        args+=(-e "WS_GRACE_MS=${WS_GRACE_MS}")
    fi

    if [[ "$detach" == true ]]; then
        if [[ -n "$log_file" ]]; then
            docker "${args[@]}" "$NODE_IMAGE" node "$@" >"$log_file" 2>&1
        else
            docker "${args[@]}" "$NODE_IMAGE" node "$@"
        fi
    else
        docker "${args[@]}" "$NODE_IMAGE" node "$@"
    fi
}

run_node() {
    if has_local_node; then
        node "$@"
    else
        docker_node_run -- "$@"
    fi
}

install_deps() {
    if [[ -d node_modules ]]; then
        return
    fi

    echo "==> Installing dependencies"

    if [[ -f pnpm-lock.yaml ]] && command -v pnpm >/dev/null 2>&1; then
        pnpm install --silent
        return
    fi

    if command -v npm >/dev/null 2>&1; then
        npm install --silent
        return
    fi

    if ! has_docker; then
        echo "No local npm/pnpm and Docker is unavailable."
        echo "Install Node.js 20+ or Docker, then re-run."
        exit 127
    fi

    echo "    (via Docker — no local Node.js/npm on this host)"
    docker run --rm \
        --user "$(id -u):$(id -g)" \
        -v "${SCRIPT_DIR}:/stress-test" \
        -w /stress-test \
        "$NODE_IMAGE" \
        npm install --silent
}

echo "==> Nahsenas stress test"
if [[ "$STRESS_MODE" == "chat_send" ]]; then
    echo "    Mode:   chat_send only (POST /api/chat/messages spam)"
    echo "    Think:  ${THINK_TIME_MS} ms between sends (0 = max throughput)"
else
    echo "    Mode:   full (mixed HTTP + optional WebSocket)"
fi
echo "    Target: ${BASE_URL}"
echo "    Report: ${REPORT_DIR}"

if ! has_local_node && ! has_docker; then
    echo "Need Node.js or Docker to run the stress test."
    exit 127
fi

if ! has_docker; then
    echo "Warning: Docker unavailable — k6 HTTP load cannot run."
    exit 127
fi

install_deps

if [[ "${SKIP_BOOTSTRAP:-false}" != "true" ]]; then
    echo "==> Bootstrap users and chat sessions"
    run_node setup/bootstrap.mjs
else
    echo "==> Skipping bootstrap (SKIP_BOOTSTRAP=true)"
fi

run_node setup/write-env-snapshot.mjs

K6_ENV=(
    -e "STRESS_MODE=${STRESS_MODE}"
    -e "BASE_URL=${BASE_URL}"
    -e "AUTH_MODE=${AUTH_MODE:-local}"
    -e "INTEGRATION_SECRET=${INTEGRATION_SECRET:-}"
    -e "VUS=${VUS:-50}"
    -e "RAMP_UP=${RAMP_UP:-1m}"
    -e "DURATION=${DURATION:-3m}"
    -e "THINK_TIME_MS=${THINK_TIME_MS:-1000}"
    -e "ENABLE_CHAT_SEND=${ENABLE_CHAT_SEND:-true}"
    -e "ENABLE_RANDOM_MATCH=${ENABLE_RANDOM_MATCH:-false}"
    -e "WEIGHT_HEALTH=${WEIGHT_HEALTH:-5}"
    -e "WEIGHT_ACCOUNT_ME=${WEIGHT_ACCOUNT_ME:-15}"
    -e "WEIGHT_DISCOVERY=${WEIGHT_DISCOVERY:-20}"
    -e "WEIGHT_CHAT_SESSIONS=${WEIGHT_CHAT_SESSIONS:-20}"
    -e "WEIGHT_WALLET=${WEIGHT_WALLET:-10}"
    -e "WEIGHT_RANDOM_MATCH_STATUS=${WEIGHT_RANDOM_MATCH_STATUS:-10}"
    -e "WEIGHT_CHAT_SEND=${WEIGHT_CHAT_SEND:-20}"
    -e "THRESHOLD_CHAT_SEND_P95_MS=${THRESHOLD_CHAT_SEND_P95_MS:-100}"
    -e "THRESHOLD_READ_P95_MS=${THRESHOLD_READ_P95_MS:-500}"
    -e "THRESHOLD_ERROR_RATE=${THRESHOLD_ERROR_RATE:-0.01}"
    -e "REPORT_DIR=/stress-test/reports/${TIMESTAMP}"
    -e "WS_GRACE_MS=${WS_GRACE_MS:-45000}"
)

WS_PID=""
WS_CONTAINER=""
if [[ "${ENABLE_WS:-true}" == "true" ]]; then
    echo "==> Starting WebSocket load (background)"
    if has_local_node; then
        REPORT_DIR="$REPORT_DIR" WS_GRACE_MS="${WS_GRACE_MS:-45000}" node ws/load.mjs > "${REPORT_DIR}/ws-runner.log" 2>&1 &
        WS_PID=$!
    else
        WS_CONTAINER="nahsenas-stress-ws-${TIMESTAMP}"
        docker_node_run --detach --name "$WS_CONTAINER" --log-file "${REPORT_DIR}/ws-runner.log" ws/load.mjs
    fi
fi

echo "==> Running k6 HTTP load"
K6_REQUESTS="${REPORT_DIR}/requests.jsonl"
: > "$K6_REQUESTS"

chmod -R a+rwX "$REPORT_DIR"

set +e
docker run --rm -i \
    --network host \
    --user "$(id -u):$(id -g)" \
    -v "${SCRIPT_DIR}:/stress-test" \
    "${K6_IMAGE:-grafana/k6:latest}" run \
    "${K6_ENV[@]}" \
    "/stress-test/k6/${K6_SCRIPT}" 2>&1 | tee "${REPORT_DIR}/k6-console.log" | while IFS= read -r line; do
        if [[ "$line" == *"@@REQUEST@@"* ]]; then
            echo "${line#*@@REQUEST@@}" >> "$K6_REQUESTS"
        fi
        printf '%s\n' "$line"
    done
K6_EXIT=${PIPESTATUS[0]}
set -e

if [[ -n "$WS_PID" ]]; then
    echo "==> Waiting for WebSocket load to finish"
    wait "$WS_PID" || true
elif [[ -n "$WS_CONTAINER" ]]; then
    echo "==> Waiting for WebSocket load to finish"
    docker wait "$WS_CONTAINER" >/dev/null 2>&1 || true
    docker logs "$WS_CONTAINER" >> "${REPORT_DIR}/ws-runner.log" 2>&1 || true
    docker rm -f "$WS_CONTAINER" >/dev/null 2>&1 || true
fi

if [[ ! -f "${REPORT_DIR}/ws-events.jsonl" ]]; then
    touch "${REPORT_DIR}/ws-events.jsonl"
fi

echo ""
echo "==> Done (k6 exit: ${K6_EXIT})"
echo "    summary.json     → ${REPORT_DIR}/summary.json"
echo "    requests.jsonl   → ${K6_REQUESTS}"
echo "    ws-events.jsonl  → ${REPORT_DIR}/ws-events.jsonl"
echo "    report.md        → ${REPORT_DIR}/report.md"
echo ""
echo "Feed the report folder to an AI agent for latency analysis."

exit "$K6_EXIT"
