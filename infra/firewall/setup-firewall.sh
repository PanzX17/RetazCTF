#!/usr/bin/env bash
# ==============================================================================
# RetazCTF: Skrip Aturan Firewall Node Lab (Chain DOCKER-USER)
# ==============================================================================
# Sesuai perancangan keamanan RetazCTF (Bagian 7, 8, 11 docs/Perancangan.md):
# 1. Menolak seluruh lalu lintas keluar (egress deny) dari bilik ke internet publik.
# 2. Menolak akses bilik ke endpoint metadata cloud (169.254.169.254).
# 3. Menolak akses bilik ke gateway host atau layanan internal host (misal MySQL, SSH).
# 4. Mematikan seluruh forward IPv6 dari interface bilik.
# 5. Mengizinkan hanya paket balasan yang sah (ESTABLISHED, RELATED).
# ==============================================================================

set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
  echo "[GALAT] Skrip ini wajib dijalankan sebagai root (gunakan sudo)." >&2
  exit 1
fi

IPTABLES=$(command -v iptables || echo "")
IP6TABLES=$(command -v ip6tables || echo "")

if [ -z "$IPTABLES" ]; then
  echo "[GALAT] Biner iptables tidak ditemukan pada sistem." >&2
  exit 1
fi

echo "==> Mengonfigurasi aturan firewall node lab RetazCTF (chain DOCKER-USER)..."

# Pastikan chain DOCKER-USER ada (dibuat otomatis oleh daemon Docker)
$IPTABLES -N DOCKER-USER 2>/dev/null || true

# Bersihkan aturan DOCKER-USER sebelumnya untuk penerapan ulang yang bersih
$IPTABLES -F DOCKER-USER

# 1. Izinkan koneksi yang sudah terbentuk atau berelasi (misal balasan dari proxy bilik)
$IPTABLES -A DOCKER-USER -m conntrack --ctstate ESTABLISHED,RELATED -j ACCEPT

# 2. Blokir akses ke endpoint metadata cloud (AWS, GCP, Azure, OpenStack, DigitalOcean)
$IPTABLES -A DOCKER-USER -d 169.254.169.254/32 -j DROP
$IPTABLES -A DOCKER-USER -d 169.254.0.0/16 -j DROP

# 3. Blokir akses bilik ke alamat loopback atau gateway host
$IPTABLES -A DOCKER-USER -d 127.0.0.0/8 -j DROP

# 4. Blokir akses bilik ke subnet privat host lain (mencegah lateral movement di jaringan kampus / VPS)
# Catatan: Bila ada subnet khusus yang sah, tambahkan aturan ACCEPT sebelum baris ini.
$IPTABLES -A DOCKER-USER -d 10.0.0.0/8 -m conntrack --ctstate NEW -j DROP
$IPTABLES -A DOCKER-USER -d 172.16.0.0/12 -m conntrack --ctstate NEW -j DROP
$IPTABLES -A DOCKER-USER -d 192.168.0.0/16 -m conntrack --ctstate NEW -j DROP

# 5. Tolak seluruh akses keluar (egress) ke internet publik dari jaringan bilik RetazCTF (interface br-*)
$IPTABLES -A DOCKER-USER -i br-+ ! -o br-+ -j DROP
# Antarmuka bilik diberi nama kz* oleh orchestrator, jadi perlu aturan sendiri.
$IPTABLES -A DOCKER-USER -i kz+ ! -o kz+ -j DROP

# 6. Konfigurasi IPv6 (ip6tables)
if [ -n "$IP6TABLES" ]; then
  $IP6TABLES -N DOCKER-USER 2>/dev/null || true
  $IP6TABLES -F DOCKER-USER
  # Izinkan paket yang berelasi
  $IP6TABLES -A DOCKER-USER -m conntrack --ctstate ESTABLISHED,RELATED -j ACCEPT
  # Tolak seluruh egress forward IPv6 dari bilik
  $IP6TABLES -A DOCKER-USER -j DROP
  echo "==> Aturan ip6tables DOCKER-USER berhasil diterapkan."
fi

# 7. DOCKER-USER hanya menyaring lalu lintas terusan. Koneksi dari bilik ke host masuk lewat INPUT.
bash "$(dirname "$0")/block-booth-to-host.sh" apply

echo "==> Konfigurasi firewall DOCKER-USER selesai diterapkan."
echo "==> Jalankan 'iptables -L DOCKER-USER -v -n' untuk memeriksa aturan."

