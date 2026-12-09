#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

RELEASE_TAG="${RELEASE_TAG:-}"

if [[ -n "$RELEASE_TAG" ]] && [[ -d .git ]]; then
  git fetch --tags origin
  git checkout "$RELEASE_TAG"
fi

if [[ -z "${GIT_SHA:-}" ]]; then
  export GIT_SHA="$(git rev-parse --short HEAD 2>/dev/null || echo prod)"
fi

if [[ -x scripts/deploy/write-env.sh ]] && [[ -n "${WRITE_PRODUCTION_ENV:-}" ]]; then
  scripts/deploy/write-env.sh
fi

make prod-up-build
make prod-setup

if [[ -x scripts/deploy/verify-realtime.sh ]]; then
  scripts/deploy/verify-realtime.sh
fi

echo "Deploy complete: GIT_SHA=${GIT_SHA} RELEASE_TAG=${RELEASE_TAG:-HEAD}"
