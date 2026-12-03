#!/usr/bin/env bash
# Checks from inside every running booth (and Kotak Serang) that the lab host is not reachable.
# Start at least one booth first. Exit code 1 means a booth can still reach the host.
# Usage: bash scripts/verify-booth-host-block.sh [port ...]   (default: 80 443)
set -euo pipefail

ports=("${@:-}")
[ -n "${ports[0]}" ] || ports=(80 443)

mapfile -t booths < <(docker ps --filter label=kancil.service=orchestrator --format '{{.Names}}')
if [ "${#booths[@]}" -eq 0 ]; then
  echo "Tidak ada bilik berjalan. Jalankan satu bilik, lalu ulangi." >&2
  exit 2
fi

# A port nobody listens on is refused with or without the firewall, so it proves nothing.
tested=()
for port in "${ports[@]}"; do
  if [ -n "$(ss -Hltn "sport = :$port")" ]; then
    tested+=("$port")
  else
    echo "Port $port tidak didengarkan di host, dilewati."
  fi
done
if [ "${#tested[@]}" -eq 0 ]; then
  echo "Tidak ada port yang bisa diuji." >&2
  exit 2
fi

leaks=0
for booth in "${booths[@]}"; do
  network="$(docker inspect "$booth" --format '{{range $name, $v := .NetworkSettings.Networks}}{{$name}}{{end}}')"
  gateway="$(docker network inspect "$network" --format '{{range .IPAM.Config}}{{.Gateway}}{{end}}')"
  bridge="$(docker network inspect "$network" --format '{{index .Options "com.docker.network.bridge.name"}}')"
  if [[ "$bridge" != kz* ]]; then
    echo "GAGAL  $booth: antarmuka jaringan bukan kz* (bilik dibuat oleh orchestrator lama?)"
    leaks=1
  fi
  for port in "${tested[@]}"; do
    if docker exec "$booth" sh -c 'if command -v php >/dev/null; then exec php -r "exit(@fsockopen(\$argv[1], (int) \$argv[2], \$e, \$m, 3) ? 0 : 1);" "$0" "$1"; else exec timeout 3 bash -c "echo > /dev/tcp/$0/$1" 2>/dev/null; fi' "$gateway" "$port"; then
      echo "BOCOR  $booth menjangkau host $gateway:$port"
      leaks=1
    else
      echo "AMAN   $booth tidak menjangkau host $gateway:$port"
    fi
  done
done
exit "$leaks"
