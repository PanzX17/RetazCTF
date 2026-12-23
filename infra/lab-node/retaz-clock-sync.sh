#!/bin/sh
set -eu
[ "$(timedatectl show -p NTPSynchronized --value)" = yes ] || { echo "jam host belum tersinkron" >&2; exit 1; }
exec ssh -i /var/lib/retaz-clock/id_ed25519 -o BatchMode=yes -o ConnectTimeout=5 \
  -o StrictHostKeyChecking=yes -o UserKnownHostsFile=/var/lib/retaz-clock/known_hosts \
  retaz-clock@192.168.150.10 "$(date -u +%s.%N)"
