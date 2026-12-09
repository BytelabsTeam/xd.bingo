#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TEMPLATE="${ROOT_DIR}/.env.production.template"
OUTPUT="${ROOT_DIR}/.env"

if [[ ! -f "$TEMPLATE" ]]; then
  echo "Missing template: $TEMPLATE" >&2
  exit 1
fi

# Export all current env vars for envsubst (GitHub Actions / GitLab CI secrets)
envsubst < "$TEMPLATE" > "$OUTPUT"
chmod 600 "$OUTPUT"
echo "Wrote ${OUTPUT}"
