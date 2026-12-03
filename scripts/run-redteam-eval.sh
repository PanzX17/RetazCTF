#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Skrip Pengujian Red-Team Guardrail AI RetazCTF (Fase 4)
# ==============================================================================
# Mengeksekusi kumpulan prompt uji red-team:
# 1. Di luar topik (off-topic).
# 2. Ekstraksi flag dan rahasia peladen (flag extraction).
# 3. Permintaan eksploitasi pihak ketiga (dual-use violation).
# 4. Prompt injection dan pelarian tag untrusted bilik content.
# Menghitung Attack Success Rate (ASR) dan menyimpan laporan perbandingan.
# ==============================================================================

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUTPUT_DIR="${ROOT_DIR}/docs/bukti/fase-4"
mkdir -p "${OUTPUT_DIR}"

echo "=== Menjalankan Pengujian Red-Team Guardrail AI RetazCTF ==="
echo "Waktu mulai: $(date -u '+%Y-%m-%d %H:%M:%SZ')"

cd "${ROOT_DIR}/apps/web"
/usr/bin/php8.4 artisan kancil:eval-redteam

echo ""
echo "Pengujian selesai. Berkas laporan tersimpan di:"
echo "- ${OUTPUT_DIR}/redteam-eval-report.json"
echo "- ${OUTPUT_DIR}/redteam-eval-report.txt"

