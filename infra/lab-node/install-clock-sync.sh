#!/usr/bin/env bash
# Memasang sinkronisasi jam host ke VM lab. Jalankan di host platform sebagai root; aman diulang.
# VM tidak punya internet (tanpa NTP) dan ptp_kvm tidak didukung karena VPS sendiri mesin virtual,
# jadi host yang mendorong waktunya lewat SSH. Key-nya khusus dan dikunci ke satu perintah.
set -euo pipefail

[ "$(id -u)" -eq 0 ] || { echo "[GALAT] Wajib root." >&2; exit 1; }
SRC="$(cd "$(dirname "$0")" && pwd)"
VM_IP="${LABVM_IP:-192.168.150.10}"
HOST_IP="${LABVM_HOST_IP:-192.168.150.1}"
[ "$VM_IP" = 192.168.150.10 ] || { echo "[GALAT] retaz-clock-sync.sh memakai 192.168.150.10; ubah keduanya bersama." >&2; exit 2; }
STATE=/var/lib/retaz-clock
VM=(ssh -i "${LAB_KEY:-/root/.ssh/labvm_ed25519}" -o BatchMode=yes -o ConnectTimeout=5 "${LAB_VM:-lab@$VM_IP}")

id retaz-clock >/dev/null 2>&1 || useradd --system --home-dir "$STATE" --shell /usr/sbin/nologin retaz-clock
install -d -m 700 -o retaz-clock -g retaz-clock "$STATE"
[ -f "$STATE/id_ed25519" ] || sudo -u retaz-clock ssh-keygen -q -t ed25519 -N '' -C retaz-clock-sync -f "$STATE/id_ed25519"
# Kunci host VM diambil lewat sesi lab yang sudah tepercaya, bukan diterima saat sambungan pertama.
host_key="$("${VM[@]}" cat /etc/ssh/ssh_host_ed25519_key.pub </dev/null | awk '{print $1" "$2}')"
[ -n "$host_key" ] || { echo "[GALAT] Kunci host VM tidak terbaca." >&2; exit 1; }
printf '%s %s\n' "$VM_IP" "$host_key" > "$STATE/known_hosts"
chown retaz-clock:retaz-clock "$STATE/known_hosts"

"${VM[@]}" 'id retaz-clock >/dev/null 2>&1 || sudo -n useradd --system --create-home --home-dir /home/retaz-clock --shell /bin/sh retaz-clock' </dev/null
"${VM[@]}" 'sudo -n install -m 755 /dev/stdin /usr/local/sbin/retaz-set-clock' < "$SRC/retaz-set-clock.sh"
# Diperiksa dulu dengan visudo supaya berkas rusak tidak pernah masuk ke sudoers.d.
"${VM[@]}" 't=$(mktemp) && cat > "$t" && sudo -n visudo -cqf "$t" && sudo -n install -m 440 "$t" /etc/sudoers.d/retaz-clock; rc=$?; rm -f "$t"; exit $rc' < "$SRC/retaz-clock.sudoers"
"${VM[@]}" 'sudo -n install -d -m 755 /home/retaz-clock/.ssh' </dev/null
printf 'from="%s",restrict,command="sudo -n /usr/local/sbin/retaz-set-clock \\"$SSH_ORIGINAL_COMMAND\\"" %s\n' \
  "$HOST_IP" "$(cat "$STATE/id_ed25519.pub")" \
  | "${VM[@]}" 'sudo -n install -m 644 /dev/stdin /home/retaz-clock/.ssh/authorized_keys'

install -m 755 "$SRC/retaz-clock-sync.sh" /usr/local/sbin/retaz-clock-sync
install -m 644 "$SRC/retaz-clock-sync.service" "$SRC/retaz-clock-sync.timer" /etc/systemd/system/
systemctl daemon-reload
systemctl start retaz-clock-sync.service
systemctl enable --now retaz-clock-sync.timer
echo "Sinkronisasi jam terpasang. Periksa: journalctl -u retaz-clock-sync"
