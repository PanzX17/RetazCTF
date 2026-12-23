#!/usr/bin/env bash
# Menghubungkan bilik ke publik di host platform (root). Satu perintah, dengan pemulihan otomatis.
#   up    : cek DNS, nyalakan terowongan, isi .env, pasang blok Caddy, uji HTTPS; gagal berarti dibatalkan.
#   down  : kembalikan seperti sebelum `up` (terowongan mati, blok Caddy dan kunci .env dihapus).
#   status: tampilkan keadaan sekarang.
# Tidak ada nilai rahasia yang dicetak.
set -Eeuo pipefail

ENV_FILE="${ENV_FILE:-/var/www/retazctf/.env}"
CADDYFILE="${CADDYFILE:-/etc/caddy/Caddyfile}"
LAB_DOMAIN="${LAB_PROXY_DOMAIN:-lab.retaz.my.id}"
KOTAK_DOMAIN="${KOTAK_PROXY_DOMAIN:-kotak.retaz.my.id}"
STATE="${STATE:-/var/lib/retaz-golive}"
TUNNEL=retaz-lab-tunnel.service
KEYS=(ORCHESTRATOR_URL LAB_PROXY_DOMAIN KOTAK_PROXY_DOMAIN)
action="${1:-}"

[ "$(id -u)" -eq 0 ] || { echo "[GALAT] Wajib root." >&2; exit 1; }
[[ "$LAB_DOMAIN$KOTAK_DOMAIN" =~ ^[A-Za-z0-9.-]+$ ]] || { echo "[GALAT] Nama domain tidak sah." >&2; exit 2; }

set_env() { # kunci nilai: ganti atau tambah tanpa mengubah pemilik dan izin berkas
  local tmp; tmp="$(mktemp)"
  grep -vE "^$1=" "$ENV_FILE" > "$tmp" || true
  printf '%s=%s\n' "$1" "$2" >> "$tmp"
  cat "$tmp" > "$ENV_FILE"; rm -f "$tmp"
}
unset_env() {
  local tmp; tmp="$(mktemp)"
  grep -vE "^$1=" "$ENV_FILE" > "$tmp" || true
  cat "$tmp" > "$ENV_FILE"; rm -f "$tmp"
}

# Tanya setiap IP dari setiap name server resmi. Mengembalikan IP hanya bila SEMUANYA menjawab hal yang sama;
# cache resolver publik tidak dipakai (jawaban "tidak ada" bisa tersimpan sampai 24 jam), dan Let's Encrypt
# memverifikasi lewat name server resmi.
resolve_auth() { # nama zona (zona diberikan eksplisit; apex tidak boleh diturunkan dari nama)
  local name="$1" zone="$2" ns ip got first="" n=0
  for ns in $(dig +short NS "$zone" 2>/dev/null); do
    for ip in $(dig +short A "$ns" 2>/dev/null | grep -E '^[0-9.]+$'); do
      got="$(dig +short +time=4 +tries=2 "$name" A @"$ip" 2>/dev/null | grep -E '^[0-9.]+$' | head -1)"
      [ -n "$got" ] || return 1
      [ -z "$first" ] && first="$got"
      [ "$got" = "$first" ] || return 1
      n=$((n + 1))
    done
  done
  [ "$n" -gt 0 ] && echo "$first"
}

fail() { trap - ERR; echo "[GAGAL] $1" >&2; revert; exit 1; }

revert() {
  echo "Memulihkan keadaan sebelumnya..."
  systemctl disable --now "$TUNNEL" >/dev/null 2>&1 || true
  if [ -f "$STATE/Caddyfile.before" ]; then
    install -m 644 "$STATE/Caddyfile.before" "$CADDYFILE"
    systemctl reload caddy >/dev/null 2>&1 || systemctl restart caddy || true
  fi
  for k in "${KEYS[@]}"; do unset_env "$k"; done
}

case "$action" in
  status)
    echo "terowongan: $(systemctl is-active $TUNNEL || true)"
    echo "blok Caddy: lab=$(grep -c "^$LAB_DOMAIN" $CADDYFILE || true) kotak=$(grep -c "^$KOTAK_DOMAIN" $CADDYFILE || true)"
    for k in "${KEYS[@]}"; do printf '%s: ' "$k"; grep -qE "^$k=" "$ENV_FILE" && echo "diisi" || echo "kosong"; done
    ;;

  down)
    revert
    echo "Selesai: bilik tidak lagi tersambung ke publik."
    ;;

  up)
    trap 'echo "[GALAT] gagal sebelum ada perubahan (baris $LINENO). Tidak ada yang diubah." >&2' ERR
    command -v dig >/dev/null || { echo "[GALAT] dig tidak ada (apt install dnsutils)." >&2; exit 1; }
    mkdir -p "$STATE"; chmod 700 "$STATE"
    parent="${LAB_DOMAIN#*.}"
    # IP situs utama diambil dari name server resmi juga, bukan dari cache resolver publik.
    myip="$(resolve_auth "$parent" "$parent" || true)"
    [ -n "$myip" ] || { echo "[BELUM SIAP] Name server resmi belum sepakat untuk $parent. Tidak ada yang diubah." >&2; exit 3; }
    # Lab Proxy wajib. Kotak Serang opsional: dipasang hanya bila DNS-nya sudah konsisten.
    got="$(resolve_auth "$LAB_DOMAIN" "$parent" || true)"
    if [ "$got" != "$myip" ]; then
      echo "[BELUM SIAP] Name server resmi belum sepakat untuk $LAB_DOMAIN (jawaban: '${got:-belum konsisten}', seharusnya $myip). Tidak ada yang diubah." >&2
      exit 3
    fi
    use_kotak=0
    got="$(resolve_auth "$KOTAK_DOMAIN" "$parent" || true)"
    if [ "$got" = "$myip" ]; then
      use_kotak=1
    else
      echo "Catatan: $KOTAK_DOMAIN belum siap di DNS; Kotak Serang dilewati dan bisa ditambahkan nanti dengan menjalankan 'up' lagi."
    fi
    systemctl cat "$TUNNEL" >/dev/null 2>&1 || { echo "[GALAT] unit $TUNNEL belum terpasang." >&2; exit 1; }
    ssh -i /root/.ssh/labvm_ed25519 -o BatchMode=yes -o ConnectTimeout=5 lab@192.168.150.10 \
      'systemctl is-active --quiet retaz-orchestrator' || { echo "[GALAT] orchestrator di VM tidak aktif." >&2; exit 1; }

    cp -p "$CADDYFILE" "$STATE/Caddyfile.before"
    trap 'fail "perintah gagal (baris $LINENO)"' ERR

    set_env ORCHESTRATOR_URL http://127.0.0.1:4100
    set_env LAB_PROXY_DOMAIN "$LAB_DOMAIN"
    if [ "$use_kotak" = 1 ]; then set_env KOTAK_PROXY_DOMAIN "$KOTAK_DOMAIN"; else unset_env KOTAK_PROXY_DOMAIN; fi

    systemctl enable --now "$TUNNEL" >/dev/null
    for i in $(seq 1 15); do ss -tlnH | grep -q '127.0.0.1:4100' && break; sleep 1; done
    ss -tlnH | grep -q '127.0.0.1:4100' || fail "terowongan tidak membuka port 4100."

    pairs=("$LAB_DOMAIN:4200")
    if [ "$use_kotak" = 1 ]; then pairs+=("$KOTAK_DOMAIN:4300"); fi
    for pair in "${pairs[@]}"; do
      grep -q "^${pair%%:*} " "$CADDYFILE" || printf '\n%s {\n\treverse_proxy 127.0.0.1:%s\n}\n' "${pair%%:*}" "${pair##*:}" >> "$CADDYFILE"
    done
    ( set -a; [ -f /etc/caddy/cloudflare.env ] && . /etc/caddy/cloudflare.env; set +a
      caddy validate --config "$CADDYFILE" --adapter caddyfile >/dev/null 2>&1 ) || fail "Caddyfile tidak valid."
    systemctl reload caddy

    # Sertifikat pertama butuh beberapa detik sampai menit.
    code=000
    for i in $(seq 1 18); do
      code="$(curl -s -o /dev/null -m 10 -w '%{http_code}' "https://$LAB_DOMAIN/" || true)"
      [ "$code" != "000" ] && break; sleep 10
    done
    [ "$code" != "000" ] || fail "https://$LAB_DOMAIN tidak menjawab (sertifikat?)."
    main="$(curl -s -o /dev/null -m 15 -w '%{http_code}' "https://$(echo "$LAB_DOMAIN" | cut -d. -f2-)/" || true)"
    [ "$main" = "200" ] || fail "situs utama tidak 200 ($main)."
    trap - ERR
    echo "Selesai. Lab Proxy menjawab $code di https://$LAB_DOMAIN, situs utama $main. Kotak Serang: $([ "$use_kotak" = 1 ] && echo aktif || echo dilewati)."
    ;;

  *)
    echo "Pemakaian: $0 up|down|status" >&2
    exit 2
    ;;
esac
