#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

RELEASE_TAG="${RELEASE_TAG:-}"

# Sync to remote explicitly. After force-pushes, `git pull --ff-only` diverges and aborts;
# reset keeps production on the intended ref without merge/rebase prompts.
git fetch --tags origin
if [[ -n "$RELEASE_TAG" ]]; then
  git checkout "$RELEASE_TAG"
  git reset --hard "$RELEASE_TAG"
else
  git checkout main
  git reset --hard origin/main
fi

export GIT_SHA="$(git rev-parse --short HEAD)"

if [[ -x scripts/deploy/write-env.sh ]] && [[ -n "${WRITE_PRODUCTION_ENV:-}" ]]; then
  scripts/deploy/write-env.sh
fi

make prod-up-build
make prod-setup

if [[ -x scripts/deploy/verify-realtime.sh ]]; then
  scripts/deploy/verify-realtime.sh
fi

echo "Deploy complete: GIT_SHA=${GIT_SHA} RELEASE_TAG=${RELEASE_TAG:-HEAD}"
