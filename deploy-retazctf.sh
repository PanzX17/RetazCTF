#!/usr/bin/env bash
# deploy-retazctf.sh — jalankan dari akar repo RetazCTF di laptop.
#
#   ./deploy-retazctf.sh
#
# Menunjukkan file apa saja yang berubah, minta konfirmasi, lalu commit + push
# + deploy ke VPS. Semua output asli dari git/ssh/deploy.sh tetap tampil apa
# adanya di terminal — tidak ada yang disembunyikan.
set -Eeuo pipefail
trap 'echo "GAGAL di baris $LINENO." >&2' ERR

# --- Sesuaikan baris ini kalau perlu ---
VPS_USER="root"
VPS_HOST="217.217.46.142"
VPS_PORT="20266"
VPS_PATH="/var/www/retazctf"
# ----------------------------------------

cd "$(git rev-parse --show-toplevel)"
BRANCH="$(git branch --show-current)"

echo "=================================================="
echo " DEPLOY RETAZCTF — branch: $BRANCH"
echo "=================================================="

if [ -n "$(git status --porcelain)" ]; then
  echo
  echo "--- File yang berubah ---"
  git status --short
  echo
  echo "--- Ringkasan perubahan ---"
  git diff --stat HEAD
  echo

  read -rp "Pesan commit: " MSG
  [ -n "$MSG" ] || { echo "Pesan commit kosong, batal." >&2; exit 1; }

  read -rp "Commit + push + deploy ke VPS sekarang? (y/N) " OK
  [[ "$OK" =~ ^[Yy]$ ]] || { echo "Dibatalkan."; exit 0; }

  echo
  echo "--- git add + commit ---"
  git add -A
  git commit -m "$MSG"

  echo
  echo "--- git push origin $BRANCH ---"
  git push origin "$BRANCH"
else
  echo
  echo "Tidak ada perubahan lokal yang belum di-push."
  read -rp "Tetap jalankan deploy di VPS (pull + deploy.sh)? (y/N) " OK
  [[ "$OK" =~ ^[Yy]$ ]] || { echo "Dibatalkan."; exit 0; }
fi

if [ "$BRANCH" != "main" ]; then
  echo
  echo "Branch '$BRANCH' bukan 'main'. VPS hanya deploy dari 'main'."
  echo "Merge/push ke main dulu kalau perubahan ini sudah siap tayang."
  exit 0
fi

echo
echo "--- Deploy ke VPS ($VPS_HOST) ---"
echo "Commit yang akan tayang:"
git log -1 --oneline
echo
ssh -p "$VPS_PORT" "$VPS_USER@$VPS_HOST" "cd '$VPS_PATH' && echo '--- git pull di VPS ---' && git pull && echo && echo '--- menjalankan deploy.sh ---' && ./deploy.sh"

echo
echo "=================================================="
echo " SELESAI — https://retaz.my.id"
echo "=================================================="
