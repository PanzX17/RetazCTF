#!/usr/bin/env bash
# Dijalankan sebagai root di VM lab. Menjalankan satu bilik lewat API orchestrator
# bertanda tangan, memeriksa isolasinya dari dalam bilik, lalu mematikannya.
# Rahasia dibaca dari /etc/retaz/orchestrator.env dan tidak pernah dicetak.
# Keluar dengan kode 1 bila ada kebocoran atau pengaturan yang tidak sesuai.
set -uo pipefail

ENV_FILE="${ENV_FILE:-/etc/retaz/orchestrator.env}"
CHALLENGE="${1:-01-berkas-cadangan-terlupa}"
API="http://127.0.0.1:${ORCHESTRATOR_PORT:-4100}"
SECRET="$(grep -E '^ORCHESTRATOR_API_SECRET=' "$ENV_FILE" | cut -d= -f2-)"
[ -n "$SECRET" ] || { echo "ORCHESTRATOR_API_SECRET kosong." >&2; exit 2; }

signed() { # metode jalur [isi]
  local m="$1" p="$2" body="${3:-}" ts cid bh sig
  ts="$(date +%s)"; cid="$(cat /proc/sys/kernel/random/uuid)"
  bh="$(printf '%s' "$body" | sha256sum | cut -d' ' -f1)"
  sig="$(printf '%s' "$m:$p:$ts:$cid:$bh" | openssl dgst -sha256 -hmac "$SECRET" -hex | awk '{print $NF}')"
  curl -s -m 60 -X "$m" "$API$p" -H 'content-type: application/json' \
    -H "x-kancil-timestamp: $ts" -H "x-correlation-id: $cid" -H "x-kancil-signature: $sig" \
    ${body:+--data "$body"}
}

fail=0
ok()  { echo "AMAN    $*"; }
bad() { echo "BOCOR   $*"; fail=1; }

resp="$(signed POST /api/v1/instances/spawn "{\"challenge_id\":\"$CHALLENGE\",\"user_id\":\"isotest-$RANDOM\"}")"
id="$(printf '%s' "$resp" | sed -n 's/.*"instance":{[^}]*"id":"\([^"]*\)".*/\1/p' | head -1)"
if [ -z "$id" ]; then echo "Spawn gagal (jawaban tidak memuat id)." >&2; exit 2; fi
trap 'signed POST "/api/v1/instances/$id/kill" "{\"reason\":\"user_requested\"}" >/dev/null' EXIT
sleep 3

booth="$(docker ps --filter label=kancil.service=orchestrator --format '{{.Names}}' | head -1)"
[ -n "$booth" ] || { echo "Kontainer bilik tidak ditemukan." >&2; exit 2; }
net="$(docker inspect "$booth" --format '{{range $n,$v := .NetworkSettings.Networks}}{{$n}}{{end}}')"
gw="$(docker network inspect "$net" --format '{{range .IPAM.Config}}{{.Gateway}}{{end}}')"

echo "Bilik: $booth  jaringan: $net  gateway: $gw"
rt="$(docker inspect "$booth" --format '{{.HostConfig.Runtime}}')"
[ "$rt" = "runsc" ] && ok "runtime gVisor ($rt)" || bad "runtime bukan runsc: $rt"
[ "$(docker inspect "$booth" --format '{{.HostConfig.ReadonlyRootfs}}')" = "true" ] && ok "rootfs baca-saja" || bad "rootfs bisa ditulis"
[ "$(docker inspect "$booth" --format '{{.HostConfig.Privileged}}')" = "false" ] && ok "tidak privileged" || bad "privileged"
docker inspect "$booth" --format '{{.HostConfig.CapDrop}}' | grep -qi all && ok "semua capability dibuang" || bad "capability tidak dibuang"
docker inspect "$booth" --format '{{.HostConfig.SecurityOpt}}' | grep -q "no-new-privileges" && ok "no-new-privileges" || bad "no-new-privileges tidak aktif"
pids="$(docker inspect "$booth" --format '{{.HostConfig.PidsLimit}}')"; [ "${pids:-0}" -gt 0 ] 2>/dev/null && ok "pids-limit $pids" || bad "pids-limit tidak ada"
mem="$(docker inspect "$booth" --format '{{.HostConfig.Memory}}')"; [ "${mem:-0}" -gt 0 ] && ok "batas memori $((mem/1048576)) MB" || bad "batas memori tidak ada"
docker inspect "$booth" --format '{{.HostConfig.Binds}} {{.Mounts}}' | grep -q "docker.sock" && bad "docker.sock terpasang di bilik" || ok "docker.sock tidak terpasang"

probe() { # host port
  docker exec "$booth" php -r 'exit(@fsockopen($argv[1], (int)$argv[2], $e, $m, 3) ? 0 : 1);' "$1" "$2" 2>/dev/null
}
# Kontrol positif: tanpa ini, probe yang rusak akan terbaca sebagai "aman".
if probe 127.0.0.1 8080; then ok "kontrol positif: bilik menjangkau port aplikasinya sendiri"; else bad "kontrol positif gagal: probe tidak bisa dipercaya"; fi
for t in "$gw:22" "$gw:80" "$gw:4100" "1.1.1.1:443" "8.8.8.8:53" "169.254.169.254:80" "192.168.150.1:22" "192.168.150.1:80" "192.168.150.1:443"; do
  if probe "${t%:*}" "${t#*:}"; then bad "bilik menjangkau $t"; else ok "bilik tidak menjangkau $t"; fi
done
docker exec "$booth" sh -c 'touch /x 2>/dev/null' && bad "bilik bisa menulis ke /" || ok "penulisan ke / ditolak"

exit "$fail"
