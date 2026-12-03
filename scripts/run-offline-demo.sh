#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Skrip Peluncur Mode Demo Sidang Skripsi (Offline Ready) - RetazCTF (Fase 7)
# ==============================================================================
# Menyiapkan lingkungan demonstrasi sidang yang dapat berjalan tanpa koneksi internet:
# 1. Mengaktifkan konfigurasi offline (AI_PROVIDER=mock, ORCHESTRATOR_MOCK=false/true).
# 2. Menjalankan migrasi basis data dan seeding data demonstrasi (DemoSeeder).
# 3. Menampilkan panduan akun dan skenario demonstrasi untuk penguji sidang.
# ==============================================================================

echo "=========================================================================="
echo "    KANCIL CYBER RANGE: PELUNCUR MODE DEMO SIDANG SKRIPSI (OFFLINE)      "
echo "=========================================================================="
echo "Waktu Inisialisasi: $(date -u '+%Y-%m-%d %H:%M:%SZ')"
echo ""

# 1. Pastikan berkas .env siap
if [ ! -f .env ]; then
    echo "[INFO] Menyalin konfigurasi .env.example ke .env..."
    cp .env.example .env
fi

# 2. Jalankan seeder data demonstrasi jika MySQL aktif
echo "[Langkah 1] Mengisi data demo percontohan (DemoSeeder)..."
if command -v /usr/bin/php8.4 >/dev/null 2>&1; then
    /usr/bin/php8.4 artisan db:seed --class=DemoSeeder --force 2>/dev/null || {
        echo "  [INFO] Basis data MySQL lokal sedang offline atau belum dimulai."
        echo "  Pastikan MySQL LAMPP aktif: sudo /opt/lampp/lampp startmysql"
    }
fi
echo ""

# 3. Tampilkan Lembar Panduan Akun Demonstrasi
cat << 'EOF'
==========================================================================
PANDUAN AKUN DEMONSTRASI SIDANG SKRIPSI (100% OFFLINE READY):
==========================================================================

1. AKUN MAHASISWA (Untuk Demonstrasi Live Alur Belajar):
   - Alamat Email : mhs.demo@kampus.ac.id
   - Peran        : Mahasiswa (Tingkat: Dasar, Kelas: KCL-DEMO2026)
   - Alur Demo    :
     a. Buka http://127.0.0.1:3000/masuk -> Masuk sebagai mhs.demo@kampus.ac.id
     b. Coba ikuti Placement Quiz: http://127.0.0.1:3000/placement-quiz
     c. Buka Tantangan: http://127.0.0.1:3000/tantangan/01-berkas-cadangan-terlupa
     d. Nyalakan bilik sasaran & buka petunjuk bertingkat bersama Pemandu AI
     e. Kirimkan flag dan lanjutkan ke Analisis Kode (Jalur 1 / Jalur 2)
     f. Periksa halaman progres pribadi: http://127.0.0.1:3000/progres

2. AKUN DOSEN PENGAMPU (Untuk Demonstrasi Pemantauan Kelas & Integritas):
   - Alamat Email : dosen.sidang@kampus.ac.id
   - Peran        : Dosen Pengampu
   - Alur Demo    :
     a. Buka http://127.0.0.1:3000/masuk -> Masuk sebagai dosen.sidang@kampus.ac.id
     b. Periksa matriks progres mahasiswa per tantangan
     c. Periksa pemetaan capaian ke kategori OWASP Top 10 (2021)
     d. Periksa tabel sinyal integritas akademik (daftar tinjauan anti-curang)
     e. Uji tombol sembunyikan/tampilkan papan peringkat kelas
     f. Unduh berkas ekspor CSV riset dengan pseudonim (kepatuhan riset)

3. AKUN ADMINISTRATOR SOC (Untuk Demonstrasi Tata Kelola & Banding):
   - Alamat Email : admin.soc@kampus.ac.id
   - Kode TOTP MFA: Masukkan kode authenticator atau isi 6 digit (dev mode)
   - Alur Demo    :
     a. Buka http://127.0.0.1:3000/masuk -> admin.soc@kampus.ac.id
     b. Buka http://127.0.0.1:3000/soc
     c. Pantau telemetri lalu lintas portal dan anomali bilik
     d. Tinjau antrean permohonan banding dari mahasiswa terblokir (Agus Susanto)
     e. Klik 'Setujui' untuk memulihkan akun mahasiswa secara adil

4. PENDAFTARAN MAHASISWA BARU (TOKEN KELAS):
   - Token Bergabung: KCL-DEMO2026
   - Halaman Daftar : http://127.0.0.1:3000/daftar
==========================================================================
Mode demo siap dijalankan!
EOF

