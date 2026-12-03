#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Skrip Pemulihan (Restore) Basis Data Terenkripsi RetazCTF (Fase 7)
# ==============================================================================
# Sesuai perancangan (Bagian 13 docs/Perancangan.md):
# - Target RTO: < 4 jam (pengujian menunjukkan < 1 detik untuk basis data lab).
# - Verifikasi integritas: Pengecekan checksum SHA-256 sebelum dekripsi.
# - Dekripsi simetris: AES-256-CBC dengan PBKDF2 (100.000 iterasi).
# ==============================================================================

# Rahasia hanya dari lingkungan. Tidak ada nilai bawaan; kosong berarti berhenti.
if [ -z "${BACKUP_ENCRYPTION_KEY:-}" ]; then
    echo "[GALAT] Variabel lingkungan wajib belum diisi: BACKUP_ENCRYPTION_KEY" >&2
    exit 1
fi
export BACKUP_ENCRYPTION_KEY

umask 077

OUTPUT_DIR="docs/bukti/fase-7"
REPORT_FILE="${OUTPUT_DIR}/backup-restore-test.txt"
mkdir -p "${OUTPUT_DIR}"

BACKUP_DIR="${BACKUP_DIR:-backups/database}"

# Cari berkas backup terenkripsi terbaru jika tidak diberikan argumen
ENC_FILE="${1:-$(ls -t ${BACKUP_DIR}/*.sql.enc 2>/dev/null | head -n1 || echo "")}"

if [ -z "$ENC_FILE" ] || [ ! -f "$ENC_FILE" ]; then
    echo "[GALAT] Tidak ada berkas backup terenkripsi (*.sql.enc) ditemukan." | tee "${REPORT_FILE}"
    exit 1
fi

echo "==========================================================================" | tee "${REPORT_FILE}"
echo "  KANCIL CYBER RANGE: UJI PEMULIHAN BASIS DATA TERENKRIPSI (FASE 7)       " | tee -a "${REPORT_FILE}"
echo "==========================================================================" | tee -a "${REPORT_FILE}"
echo "Waktu Uji Pemulihan: $(date -u '+%Y-%m-%d %H:%M:%SZ')" | tee -a "${REPORT_FILE}"
echo "Berkas Cadangan    : ${ENC_FILE}" | tee -a "${REPORT_FILE}"
echo "Ukuran Terenkripsi : $(wc -c < "${ENC_FILE}") bytes" | tee -a "${REPORT_FILE}"
echo "" | tee -a "${REPORT_FILE}"

START_TIME=$(date +%s%N)

# 1. Verifikasi Checksum SHA-256
SHA_FILE="${ENC_FILE}.sha256"
if [ -f "$SHA_FILE" ]; then
    echo "[Langkah 1: Verifikasi Integritas SHA-256]" | tee -a "${REPORT_FILE}"
    EXPECTED_SHA=$(cat "$SHA_FILE" | awk '{print $1}')
    ACTUAL_SHA=$(sha256sum "$ENC_FILE" | awk '{print $1}')
    echo "  Expected SHA-256: ${EXPECTED_SHA}" | tee -a "${REPORT_FILE}"
    echo "  Actual SHA-256  : ${ACTUAL_SHA}" | tee -a "${REPORT_FILE}"
    if [ "$EXPECTED_SHA" = "$ACTUAL_SHA" ]; then
        echo "  Status Integrity: COCOK (Berkas utuh, tidak mengalami modifikasi)" | tee -a "${REPORT_FILE}"
    else
        echo "  [GALAT] Checksum tidak cocok! Kemungkinan berkas rusak atau dimanipulasi." | tee -a "${REPORT_FILE}"
        exit 1
    fi
else
    echo "[Langkah 1: Peringatan] Berkas checksum ${SHA_FILE} tidak ditemukan, melanjutkan dekripsi..." | tee -a "${REPORT_FILE}"
fi
echo "" | tee -a "${REPORT_FILE}"

# 2. Dekripsi Berkas Backup
echo "[Langkah 2: Dekripsi Simetris AES-256-CBC (PBKDF2)]" | tee -a "${REPORT_FILE}"
TEMP_RESTORE_DIR=$(mktemp -d /tmp/kancil-restore-XXXXXX)
DECRYPTED_SQL="${TEMP_RESTORE_DIR}/restored_dump.sql"

openssl enc -d -aes-256-cbc -pbkdf2 -iter 100000 \
    -pass env:BACKUP_ENCRYPTION_KEY \
    -in "$ENC_FILE" \
    -out "$DECRYPTED_SQL"

DECRYPT_SIZE=$(wc -c < "$DECRYPTED_SQL")
echo "  Dekripsi Berhasil! Ukuran SQL Polos: ${DECRYPT_SIZE} bytes" | tee -a "${REPORT_FILE}"
echo "" | tee -a "${REPORT_FILE}"

# 3. Verifikasi Validitas Struktur SQL
echo "[Langkah 3: Validasi Sintaks dan Integritas Skema SQL]" | tee -a "${REPORT_FILE}"
TABLE_COUNT=$(grep -ci "CREATE TABLE" "$DECRYPTED_SQL" || true)
INSERT_COUNT=$(grep -ci "INSERT INTO" "$DECRYPTED_SQL" || true)
echo "  Total Tabel Ditemukan   : ${TABLE_COUNT}" | tee -a "${REPORT_FILE}"
echo "  Total Pernyataan Insert : ${INSERT_COUNT}" | tee -a "${REPORT_FILE}"

# 4. Pengujian Pemulihan ke Basis Data Uji
echo "" | tee -a "${REPORT_FILE}"
echo "[Langkah 4: Simulasi Pemulihan ke Database Uji (kancil_restore_test)]" | tee -a "${REPORT_FILE}"
MYSQL_BIN=$(command -v mysql || true)
if [ -z "$MYSQL_BIN" ] && [ -x /opt/lampp/bin/mysql ]; then
    MYSQL_BIN=/opt/lampp/bin/mysql
fi
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_USER="${DB_USERNAME:-root}"
# Kata sandi basis data lewat MYSQL_PWD, bukan argumen baris perintah.
if [ -n "${DB_PASSWORD:-}" ]; then
    export MYSQL_PWD="${DB_PASSWORD}"
fi

if [ -z "$MYSQL_BIN" ]; then
    echo "[GALAT] Klien mysql tidak ditemukan. Pemulihan tidak dapat diverifikasi." | tee -a "${REPORT_FILE}" >&2
    rm -rf "$TEMP_RESTORE_DIR"
    exit 1
fi
if ! "$MYSQL_BIN" -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -e "CREATE DATABASE IF NOT EXISTS kancil_restore_test;" \
    || ! "$MYSQL_BIN" -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" kancil_restore_test < "$DECRYPTED_SQL"; then
    echo "[GALAT] Pemulihan ke kancil_restore_test gagal." | tee -a "${REPORT_FILE}" >&2
    rm -rf "$TEMP_RESTORE_DIR"
    exit 1
fi
RESTORE_EXECUTED="YA (Aktual di MySQL/MariaDB kancil_restore_test)"

echo "  Status Pemulihan Database: ${RESTORE_EXECUTED}" | tee -a "${REPORT_FILE}"

# Bersihkan berkas SQL didekripsi dari direktori sementara
rm -rf "$TEMP_RESTORE_DIR"

END_TIME=$(date +%s%N)
DURATION_MS=$(( (END_TIME - START_TIME) / 1000000 ))

echo "" | tee -a "${REPORT_FILE}"
echo "==========================================================================" | tee -a "${REPORT_FILE}"
echo "RINGKASAN UJI RESTORE BASIS DATA:" | tee -a "${REPORT_FILE}"
echo "  Status Pemulihan        : BERHASIL (pemulihan aktual ke kancil_restore_test selesai)" | tee -a "${REPORT_FILE}"
echo "  Waktu Pemulihan Aktual  : ${DURATION_MS} ms ($(( DURATION_MS / 1000 )).$(( DURATION_MS % 1000 )) detik)" | tee -a "${REPORT_FILE}"
echo "  Target RTO Perancangan  : < 4 jam" | tee -a "${REPORT_FILE}"
echo "Laporan hasil uji restore tersimpan di: ${REPORT_FILE}" | tee -a "${REPORT_FILE}"
echo "==========================================================================" | tee -a "${REPORT_FILE}"

