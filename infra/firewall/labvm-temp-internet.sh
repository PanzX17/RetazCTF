#!/usr/bin/env bash
# Akses internet sementara untuk VM node lab, hanya untuk memasang paket.
# Dibatasi ke satu IP VM, TCP 80/443 dan DNS; alamat privat dan link-local
# (termasuk layanan metadata penyedia) selalu ditolak. Dicabut otomatis oleh
# timer systemd bila lupa dicabut.
#
# Pemakaian: sudo bash labvm-temp-internet.sh on [menit]|off|status
set -euo pipefail

VM_IP="${LABVM_IP:-192.168.150.10}"
BRIDGE="virbr-lab"
TAG="retaz-labvm-temp"
action="${1:-}"
minutes="${2:-20}"

[ "$(id -u)" -eq 0 ] || { echo "[GALAT] Wajib root." >&2; exit 1; }
[[ "$minutes" =~ ^[0-9]+$ ]] && [ "$minutes" -ge 1 ] && [ "$minutes" -le 60 ] || { echo "[GALAT] Menit 1 sampai 60." >&2; exit 2; }

uplink="$(ip -4 route get 1.1.1.1 | sed -n 's/.* dev \([^ ]*\).*/\1/p' | head -1)"
[ -n "$uplink" ] || { echo "[GALAT] Antarmuka keluar tidak ditemukan." >&2; exit 1; }

rules_filter() {
  # Urutan dari atas: tolak jaringan privat, izinkan web dan DNS, izinkan balasan.
  for net in 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16 169.254.0.0/16 100.64.0.0/10; do
    echo "FORWARD -i $BRIDGE -o $uplink -s $VM_IP -d $net -j DROP"
  done
  echo "FORWARD -i $BRIDGE -o $uplink -s $VM_IP -p tcp -m multiport --dports 80,443 -j ACCEPT"
  echo "FORWARD -i $BRIDGE -o $uplink -s $VM_IP -p udp --dport 53 -j ACCEPT"
  echo "FORWARD -i $BRIDGE -o $uplink -s $VM_IP -p tcp --dport 53 -j ACCEPT"
  echo "FORWARD -i $uplink -o $BRIDGE -d $VM_IP -m conntrack --ctstate ESTABLISHED,RELATED -j ACCEPT"
}
rule_nat="POSTROUTING -s $VM_IP -o $uplink -m comment --comment $TAG -j MASQUERADE"

remove_all() {
  iptables -t nat -D $rule_nat 2>/dev/null || true
  while read -r r; do while iptables -D $r 2>/dev/null; do :; done; done < <(rules_filter)
  systemctl stop "$TAG.timer" 2>/dev/null || true
}

case "$action" in
  on)
    remove_all
    iptables -t nat -I $rule_nat
    # Dimasukkan dari bawah ke atas supaya urutan akhirnya sama dengan daftar.
    mapfile -t list < <(rules_filter | tac)
    for r in "${list[@]}"; do iptables -I $r; done
    systemd-run --quiet --unit="$TAG" --on-active="${minutes}m" "$0" off
    echo "Akses sementara aktif untuk $VM_IP selama $minutes menit lewat $uplink."
    ;;
  off)
    remove_all
    echo "Akses sementara dicabut."
    ;;
  status)
    iptables -t nat -S POSTROUTING | grep -- "$TAG" || echo "NAT sementara: tidak ada"
    iptables -S FORWARD | grep -- "$VM_IP" || echo "aturan FORWARD sementara: tidak ada"
    systemctl list-timers "$TAG.timer" --no-legend 2>/dev/null | head -1 || true
    ;;
  *)
    echo "Pemakaian: $0 on [menit]|off|status" >&2
    exit 2
    ;;
esac
