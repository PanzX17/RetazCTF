#!/usr/bin/env bash
# Builds the Kotak Serang desktop image. Needs Docker and internet access (apt).
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
IMAGE="${KOTAK_IMAGE:-kancil/kotak-serang:1.0.0}"
# Build steps (apt) use the host network: on some hosts the Docker bridge has no outbound route.
# This only affects the build; running desktops stay on their internal booth network.
docker build --network host -t "$IMAGE" "$ROOT/infra/kotak-serang"
echo "Image Kotak Serang siap: $IMAGE"
