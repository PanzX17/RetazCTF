#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Skrip Pencadangan Basis Data Terenkripsi Harian RetazCTF (Fase 7)
# ==============================================================================
# Sesuai perancangan (Bagian 13 docs/Perancangan.md):
# - Target RPO: 24 jam.
# - Enkripsi simetris: AES-256-CBC dengan PBKDF2 (100.000 iterasi).
# - Verifikasi integritas: Checksum SHA-256.
# - Retensi: 7 hari pencadangan terakhir.
# ==============================================================================

# Rahasia hanya dari lingkungan. Tidak ada nilai bawaan; kosong berarti berhenti.
if [ -z "${BACKUP_ENCRYPTION_KEY:-}" ]; then
    echo "[GALAT] Variabel lingkungan wajib belum diisi: BACKUP_ENCRYPTION_KEY" >&2
    exit 1
fi
export BACKUP_ENCRYPTION_KEY

umask 077

BACKUP_DIR="${BACKUP_DIR:-backups/database}"
mkdir -p "${BACKUP_DIR}"

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_USER="${DB_USERNAME:-root}"
DB_NAME="${DB_DATABASE:-kancil}"

# Kata sandi basis data dikirim lewat MYSQL_PWD, bukan argumen baris perintah (terlihat di `ps`).
if [ -n "${DB_PASSWORD:-}" ]; then
    export MYSQL_PWD="${DB_PASSWORD}"
fi

DATE_TAG=$(date -u '+%Y%m%d_%H%M%SZ')
PLAIN_SQL="${BACKUP_DIR}/${DB_NAME}_${DATE_TAG}.sql"
ENC_BACKUP="${BACKUP_DIR}/${DB_NAME}_${DATE_TAG}.sql.enc"

# Jangan pernah meninggalkan dump polos maupun cadangan setengah jadi bila ada yang gagal.
cleanup_on_failure() {
    rc=$?
    if [ "$rc" -ne 0 ]; then
        rm -f "$PLAIN_SQL" "$ENC_BACKUP" "${ENC_BACKUP}.sha256"
    fi
}
trap cleanup_on_failure EXIT

MYSQLDUMP_BIN=$(command -v mysqldump || true)
if [ -z "$MYSQLDUMP_BIN" ] && [ -x /opt/lampp/bin/mysqldump ]; then
    MYSQLDUMP_BIN=/opt/lampp/bin/mysqldump
fi
if [ -z "$MYSQLDUMP_BIN" ]; then
    echo "[GALAT] mysqldump tidak ditemukan. Pencadangan dibatalkan." >&2
    exit 1
fi

echo "=== Memulai Pencadangan Basis Data Terenkripsi RetazCTF ==="
echo "Waktu Mulai: $(date -u '+%Y-%m-%d %H:%M:%SZ')"
echo "Basis Data : ${DB_NAME} (${DB_HOST}:${DB_PORT})"

# 1. Dump Basis Data. Gagal berarti berhenti: tidak ada cadangan pengganti diam-diam.
START_TIME=$(date +%s%N)
if ! "$MYSQLDUMP_BIN" -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" \
    --single-transaction --quick --routines --triggers "$DB_NAME" > "$PLAIN_SQL"; then
    echo "[GALAT] mysqldump gagal. Pencadangan dibatalkan; tidak ada berkas cadangan dibuat." >&2
    exit 1
fi

# 2. Enkripsi Berkas Dump (AES-256-CBC dengan PBKDF2). Kunci dibaca dari env, bukan argumen CLI.
openssl enc -aes-256-cbc -salt -pbkdf2 -iter 100000 \
    -pass env:BACKUP_ENCRYPTION_KEY \
    -in "$PLAIN_SQL" \
    -out "$ENC_BACKUP"

# Hapus berkas SQL polos demi keamanan (hanya simpan versi terenkripsi)
rm -f "$PLAIN_SQL"

# 3. Hitung Checksum SHA-256
sha256sum "$ENC_BACKUP" > "${ENC_BACKUP}.sha256"

END_TIME=$(date +%s%N)
DURATION_MS=$(( (END_TIME - START_TIME) / 1000000 ))

echo "Pencadangan berhasil diselesaikan!"
echo "- Berkas Terenkripsi : ${ENC_BACKUP}"
echo "- Ukuran Berkas      : $(wc -c < "${ENC_BACKUP}") bytes"
echo "- Checksum SHA-256   : $(cat "${ENC_BACKUP}.sha256" | awk '{print $1}')"
echo "- Durasi Kompresi/Enk: ${DURATION_MS} ms"

# 4. Rotasi Backup: Simpan 7 hari terakhir, hapus yang lebih lama
find "${BACKUP_DIR}" -name "*.sql.enc*" -type f -mtime +7 -delete 2>/dev/null || true
echo "Pembersihan retensi berkas >7 hari selesai."
echo "========================================================="

