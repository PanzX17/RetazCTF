#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Verifikasi isolasi runner patch RetazCTF (T-03)
# ==============================================================================
# Skrip ini TIDAK mencetak hasil tetap. Ia menjalankan tes integrasi nyata
# (services/orchestrator/tests/patch-container.test.ts) terhadap kontainer
# sungguhan dan gagal bila salah satu tes gagal atau bila tes tidak dijalankan.
#
# Yang benar-benar diuji oleh tes integrasi:
#   1. Kode patch tidak dapat membaca rahasia host lewat getenv().
#   2. Kode patch tidak dapat membuka koneksi keluar (--network=none).
# Parameter lain (read-only rootfs, cap-drop, pids/memori/cpu, pengguna non-root,
# env bersih) diperiksa pada tes unit argumen `docker run`, bukan di sini.
# Batas waktu dan pembersihan kontainer saat timeout diuji pada tes unit; batas
# memori dan pids di kontainer belum diuji dengan beban nyata.
#
# Prasyarat (semua wajib):
#   PATCH_RUNNER_IMAGE   image PHP CLI untuk runner (disarankan dipin dengan digest)
#   Docker aktif, serta runtime runsc terpasang, ATAU
#   ORCHESTRATOR_ALLOW_RUNC=1 dan NODE_ENV=development (hanya pengembangan lokal)
# ==============================================================================

if [ -z "${PATCH_RUNNER_IMAGE:-}" ]; then
  echo "[GALAT] Variabel PATCH_RUNNER_IMAGE belum diisi. Tes isolasi tidak dijalankan." >&2
  exit 1
fi

if ! command -v docker >/dev/null 2>&1; then
  echo "[GALAT] Docker tidak ditemukan. Tes isolasi tidak dijalankan." >&2
  exit 1
fi

cd "$(dirname "$0")/../services/orchestrator"

echo "=== Menjalankan tes integrasi isolasi runner patch ($(date -u '+%Y-%m-%d %H:%M:%SZ')) ==="
KANCIL_DOCKER_TESTS=1 npx vitest run tests/patch-container.test.ts --reporter=verbose
echo "=== Selesai: tes integrasi isolasi runner patch lulus ==="
