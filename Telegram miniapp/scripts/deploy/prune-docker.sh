#!/usr/bin/env bash
# Safe Docker disk cleanup for Nahsenas Telegram platform.
# Never prunes volumes (db_data / storage_data must survive).
set -euo pipefail

KEEP_IMAGES="${KEEP_IMAGES:-3}"
BUILDER_KEEP_STORAGE="${BUILDER_KEEP_STORAGE:-2GB}"
IMAGE_PREFIXES=(
  anon-telegram-platform-php
  anon-telegram-platform-nginx
)

echo "==> Safe Docker prune (Telegram) — KEEP_IMAGES=${KEEP_IMAGES}, never touches volumes"

echo "==> Pruning dangling images"
docker image prune -f

prune_old_tags() {
  local prefix="$1"
  local keep="$2"
  local lines tags_to_remove tag

  # docker images lists newest first by default; skip literal :prod from retention.
  mapfile -t lines < <(
    docker images --format '{{.Repository}}:{{.Tag}}' \
      --filter "reference=${prefix}" \
      | grep -v ':prod$' \
      | grep -v '<none>' \
      || true
  )

  if ((${#lines[@]} <= keep)); then
    echo "    ${prefix}: ${#lines[@]} tag(s) — nothing to remove"
    return 0
  fi

  tags_to_remove=("${lines[@]:keep}")
  echo "    ${prefix}: keeping ${keep}, removing ${#tags_to_remove[@]} older tag(s)"
  for tag in "${tags_to_remove[@]}"; do
    if docker rmi "$tag" 2>/dev/null; then
      echo "      removed ${tag}"
    else
      echo "      skip ${tag} (in use or already gone)"
    fi
  done
}

echo "==> Pruning old project image tags (keep newest ${KEEP_IMAGES} per prefix)"
for prefix in "${IMAGE_PREFIXES[@]}"; do
  prune_old_tags "$prefix" "$KEEP_IMAGES"
done

echo "==> Pruning build cache (keep-storage ${BUILDER_KEEP_STORAGE})"
docker builder prune -f --keep-storage "$BUILDER_KEEP_STORAGE" || true

echo "==> Disk summary"
docker system df

echo "==> Done (volumes untouched)"
