#!/usr/bin/env bash
# Builds every booth image under challenges/ with the repository and tag from its challenge.yaml,
# and pulls the patch runner image. Pass challenge IDs to build only those.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

yaml_image() {
  # Prints "<repository>:<tag>" from the image block of a challenge.yaml.
  awk '
    /^image:/ { inside = 1; next }
    inside && /^[^ ]/ { inside = 0 }
    inside && $1 == "repository:" { gsub(/"/, "", $2); repo = $2 }
    inside && $1 == "tag:" { gsub(/"/, "", $2); tag = $2 }
    END { if (repo != "" && tag != "") print repo ":" tag }
  ' "$1"
}

if [[ $# -gt 0 ]]; then
  ids=("$@")
else
  ids=()
  for dir in challenges/*/; do
    ids+=("$(basename "$dir")")
  done
fi

failed=0
for id in "${ids[@]}"; do
  if [[ ! "$id" =~ ^[0-9]{2}-[a-z0-9-]+$ ]]; then
    echo "Lewati '$id': bukan ID tantangan yang sah."
    failed=1
    continue
  fi
  dir="challenges/$id"
  if [[ ! -f "$dir/Dockerfile" || ! -f "$dir/challenge.yaml" ]]; then
    echo "Lewati $id: Dockerfile atau challenge.yaml tidak ada."
    failed=1
    continue
  fi
  image="$(yaml_image "$dir/challenge.yaml")"
  if [[ -z "$image" ]]; then
    echo "Lewati $id: image.repository atau image.tag kosong."
    failed=1
    continue
  fi
  echo "Membangun $image"
  if ! docker build --quiet --build-context booth-runtime=infra/booth-runtime -t "$image" "$dir" >/dev/null; then
    echo "Gagal membangun $id."
    failed=1
  fi
done

patch_image="$(grep -E '^PATCH_RUNNER_IMAGE=' services/orchestrator/.env 2>/dev/null | cut -d= -f2- || true)"
patch_image="${patch_image:-php:8.2-cli-alpine}"
if ! docker image inspect "$patch_image" >/dev/null 2>&1; then
  echo "Menarik image runner patch $patch_image"
  docker pull --quiet "$patch_image" >/dev/null || { echo "Gagal menarik $patch_image."; failed=1; }
fi

if [[ $failed -ne 0 ]]; then
  echo "Selesai dengan galat."
  exit 1
fi
echo "Semua image bilik siap."
