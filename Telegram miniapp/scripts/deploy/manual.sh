#!/usr/bin/env bash
set -euo pipefail

# Run exactly one manual recovery Make target on the production server.
# Usage: scripts/deploy/manual.sh prod-migrate
#        scripts/deploy/manual.sh prod-composer-install COMPOSER_MIRROR=https://packagist.ir

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

TARGET="${1:-}"
shift || true

if [[ -z "$TARGET" ]]; then
  echo "Usage: $0 <make-target> [MAKE_VAR=value ...]" >&2
  exit 1
fi

case "$TARGET" in
  prod-composer-install|prod-npm-install|prod-npm-build|prod-migrate)
    ;;
  *)
    echo "Unsupported target: $TARGET" >&2
    exit 1
    ;;
esac

make "$TARGET" "$@"
