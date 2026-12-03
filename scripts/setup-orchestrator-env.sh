#!/usr/bin/env bash
# Creates services/orchestrator/.env for local development.
# Shared secrets are copied from apps/web/.env; FLAG_HMAC_SECRET is taken over from there
# if present (it must not stay in the platform), otherwise a new one is generated.
# Values are never printed.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WEB_ENV="$ROOT/apps/web/.env"
OUT="$ROOT/services/orchestrator/.env"
EXAMPLE="$ROOT/services/orchestrator/.env.example"

if [[ -e "$OUT" ]]; then
  echo "services/orchestrator/.env sudah ada; tidak ditimpa. Hapus dulu bila ingin membuat ulang."
  exit 1
fi
if [[ ! -f "$WEB_ENV" ]]; then
  echo "apps/web/.env tidak ditemukan. Siapkan platform terlebih dahulu."
  exit 1
fi

read_web() {
  # Last assignment wins, like dotenv. Surrounding quotes are removed.
  grep -E "^$1=" "$WEB_ENV" | tail -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' || true
}

umask 077
cp "$EXAMPLE" "$OUT"

set_value() {
  local key="$1" value="$2"
  # Values are hex or URL-safe; use a separator that cannot appear in them.
  sed -i "s|^$key=.*|$key=$value|" "$OUT"
}

missing=()
for key in ORCHESTRATOR_API_SECRET LAB_PROXY_HMAC_SECRET TELEMETRY_HMAC_SECRET; do
  value="$(read_web "$key")"
  if [[ -z "$value" ]]; then
    missing+=("$key")
  else
    set_value "$key" "$value"
  fi
done

flag_secret="$(read_web FLAG_HMAC_SECRET)"
if [[ -n "$flag_secret" ]]; then
  set_value FLAG_HMAC_SECRET "$flag_secret"
  moved_flag=1
else
  set_value FLAG_HMAC_SECRET "$(openssl rand -hex 32)"
  moved_flag=0
fi

for key in LAB_PROXY_URL CONCURRENT_INSTANCES_PER_USER POSTGRES_ORCHESTRATOR_URL; do
  value="$(read_web "$key")"
  [[ -n "$value" ]] && set_value "$key" "$value"
done

echo "services/orchestrator/.env dibuat (izin 600)."
if [[ ${#missing[@]} -gt 0 ]]; then
  echo "Belum terisi di apps/web/.env, isi di kedua berkas dengan nilai yang sama: ${missing[*]}"
fi
if [[ $moved_flag -eq 1 ]]; then
  echo "FLAG_HMAC_SECRET sudah disalin ke orchestrator. Hapus baris FLAG_HMAC_SECRET dari apps/web/.env:"
  echo "  sed -i '/^FLAG_HMAC_SECRET=/d' apps/web/.env"
fi
