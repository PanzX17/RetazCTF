#!/usr/bin/env bash
# Menolak koneksi baru dari bilik (antarmuka kz*) ke host node lab itu sendiri.
# Paket balasan tetap diterima, sehingga Lab Proxy di host masih bisa menghubungi bilik.
# Hanya menyentuh chain miliknya sendiri; aturan lain di host tidak diubah.
#
# Pemakaian: sudo bash infra/firewall/block-booth-to-host.sh apply|remove|status
set -euo pipefail

CHAIN="RETAZ-BOOTH-IN"
IFACE="kz+"
action="${1:-}"

case "$action" in
  apply | remove | status) ;;
  *)
    echo "Pemakaian: $0 apply|remove|status" >&2
    exit 2
    ;;
esac

if [ "$(id -u)" -ne 0 ]; then
  echo "[GALAT] Skrip ini wajib dijalankan sebagai root (gunakan sudo)." >&2
  exit 1
fi

for ipt in iptables ip6tables; do
  command -v "$ipt" >/dev/null || { echo "[GALAT] $ipt tidak ditemukan." >&2; exit 1; }

  if [ "$action" = "status" ]; then
    echo "== $ipt"
    "$ipt" -S INPUT | grep -- "$CHAIN" || echo "lompatan ke $CHAIN belum terpasang"
    "$ipt" -S "$CHAIN" 2>/dev/null || echo "chain $CHAIN belum ada"
    continue
  fi

  # Lepas lompatan lama supaya penerapan ulang tidak menumpuk aturan.
  while "$ipt" -D INPUT -i "$IFACE" -j "$CHAIN" 2>/dev/null; do :; done

  if [ "$action" = "remove" ]; then
    "$ipt" -F "$CHAIN" 2>/dev/null || true
    "$ipt" -X "$CHAIN" 2>/dev/null || true
    continue
  fi

  "$ipt" -N "$CHAIN" 2>/dev/null || true
  "$ipt" -F "$CHAIN"
  "$ipt" -A "$CHAIN" -m conntrack --ctstate ESTABLISHED,RELATED -j ACCEPT
  "$ipt" -A "$CHAIN" -j DROP
  # Di urutan pertama, sebelum aturan ACCEPT milik ufw atau layanan lain.
  "$ipt" -I INPUT 1 -i "$IFACE" -j "$CHAIN"
done

[ "$action" = "status" ] || echo "Selesai: $action."
