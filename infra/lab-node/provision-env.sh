#!/usr/bin/env bash
# Dijalankan di host platform (root). Membuat /etc/retaz/orchestrator.env di VM lab:
# tiga rahasia bersama disalin dari .env platform, FLAG_HMAC_SECRET dibuat baru di VM
# dan tidak pernah ada di platform. Nilai rahasia tidak pernah dicetak.
set -euo pipefail

WEB_ENV="${WEB_ENV:-/var/www/retazctf/.env}"
VM="${LAB_VM:-lab@192.168.150.10}"
KEY="${LAB_KEY:-/root/.ssh/labvm_ed25519}"
LAB_PROXY_URL="${LAB_PROXY_URL:?isi LAB_PROXY_URL (alamat publik Lab Proxy)}"
KOTAK_PROXY_URL="${KOTAK_PROXY_URL:?isi KOTAK_PROXY_URL (alamat publik Kotak Serang)}"

read_web() { grep -E "^$1=" "$WEB_ENV" | tail -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

for k in ORCHESTRATOR_API_SECRET LAB_PROXY_HMAC_SECRET TELEMETRY_HMAC_SECRET; do
  [ -n "$(read_web "$k")" ] || { echo "[GALAT] $k kosong di $WEB_ENV" >&2; exit 1; }
done

ssh -i "$KEY" -o BatchMode=yes "$VM" 'test -s /etc/retaz/orchestrator.env' 2>/dev/null \
  && { echo "orchestrator.env sudah ada di VM; tidak ditimpa."; exit 0; }

umask 077
{
  echo "NODE_ENV=production"
  echo "ORCHESTRATOR_PORT=4100"
  echo "LAB_PROXY_PORT=4200"
  echo "LAB_PROXY_URL=$LAB_PROXY_URL"
  echo "ORCHESTRATOR_API_SECRET=$(read_web ORCHESTRATOR_API_SECRET)"
  echo "LAB_PROXY_HMAC_SECRET=$(read_web LAB_PROXY_HMAC_SECRET)"
  echo "TELEMETRY_HMAC_SECRET=$(read_web TELEMETRY_HMAC_SECRET)"
  echo "FLAG_HMAC_SECRET=$(openssl rand -hex 32)"
  echo "CONCURRENT_INSTANCES_PER_USER=1"
  echo "SPAWN_ESTIMATED_SECONDS=6"
  echo "PATCH_RUNNER_IMAGE=php:8.2-cli-alpine"
  echo "KOTAK_PROXY_PORT=4300"
  echo "KOTAK_PROXY_URL=$KOTAK_PROXY_URL"
  echo "KOTAK_COOKIE_SECURE=1"
  echo "KOTAK_MAX_ACTIVE=1"
  echo "KOTAK_MEMORY_MB=1536"
} | ssh -i "$KEY" -o BatchMode=yes "$VM" \
  'sudo install -m 0640 -o root -g retaz-orch /dev/stdin /etc/retaz/orchestrator.env'
echo "orchestrator.env dibuat di VM (nilai tidak ditampilkan)."
