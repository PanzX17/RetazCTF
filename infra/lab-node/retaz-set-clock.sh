#!/bin/sh
set -eu
t="${1:-}"
case "$t" in *[!0-9.]*|'') echo "waktu tidak sah" >&2; exit 2;; esac
printf '%s' "$t" | grep -Eqx '[0-9]{10}\.[0-9]{1,9}' || { echo "waktu tidak sah" >&2; exit 2; }
before=$(date -u +%s)
date -u -s "@$t" >/dev/null
echo "selisih sebelum disetel: $(( ${t%.*} - before )) detik"
