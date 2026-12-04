#!/usr/bin/env bash
# deploy-retazctf.sh — jalankan dari akar repo RetazCTF di laptop.
#
#   ./deploy-retazctf.sh "pesan commit"
#
# Commit + push semua perubahan lokal, lalu SSH ke VPS untuk git pull dan
# jalankan deploy.sh di sana. VPS hanya men-deploy dari branch "main", jadi
# kalau kamu sedang di branch lain, skrip akan push branch itu tapi TIDAK
# menjalankan deploy otomatis (supaya kerjaan setengah jadi tidak ikut tayang).
set -Eeuo pipefail
trap 'echo "GAGAL di baris $LINENO." >&2' ERR

# --- Sesuaikan tiga baris ini kalau perlu ---
VPS_USER="root"
VPS_HOST="217.217.46.142"
VPS_PATH="/var/www/retazctf"
# ---------------------------------------------

cd "$(git rev-parse --show-toplevel)"

BRANCH="$(git branch --show-current)"
MSG="${1:-}"

if [ -n "$(git status --porcelain)" ]; then
  [ -n "$MSG" ] || read -rp "Pesan commit: " MSG
  [ -n "$MSG" ] || { echo "Pesan commit kosong, batal." >&2; exit 1; }
  echo "==> Commit perubahan di branch $BRANCH"
  git add -A
  git commit -m "$MSG"
  echo "==> Push ke origin/$BRANCH"
  git push origin "$BRANCH"
else
  echo "==> Tidak ada perubahan lokal, lanjut deploy branch $BRANCH yang sudah ter-push."
fi

if [ "$BRANCH" != "main" ]; then
  echo "==> Branch '$BRANCH' bukan 'main'. VPS deploy dari 'main', jadi deploy OTOMATIS dilewati."
  echo "    Merge/push ke main dulu kalau perubahan ini sudah siap tayang."
  exit 0
fi

echo "==> Deploy ke VPS ($VPS_HOST)"
ssh "$VPS_USER@$VPS_HOST" "cd '$VPS_PATH' && git pull && ./deploy.sh"

echo "==> Selesai. Buka https://retaz.my.id"
