# RetazCTF: Laboratorium Virtual Keamanan Siber Berbahasa Indonesia

**RetazCTF** adalah platform laboratorium virtual keamanan siber (_cyber range_) berbahasa Indonesia yang dirancang untuk pembelajaran mahasiswa perguruan tinggi. Mahasiswa berlatih menyerang aplikasi rentan yang sengaja diisolasi di dalam bilik (_ephemeral container sandbox_), dipandu oleh Pemandu AI yang memberikan petunjuk bertahap tanpa membocorkan solusi, lalu memperbaiki kode sumber dan membuktikan perbaikannya lolos pengujian otomatis.

Slogan: _Cerdik menyerang, cermat bertahan._

---

## Arsitektur Sistem (Prinsip Dua Node)

Platform RetazCTF memisahkan node web aplikasi (_Node Platform_) dan node pengeksekusi kontainer rentan (_Node Lab_) demi keamanan isolasi:

```
[ Mahasiswa / Dosen / Admin ]
               │ (HTTPS)
               ▼
   [ Node Platform: Caddy + WAF ModSecurity CRS ]
   - Laravel 11 (PHP 8.4 + Blade)
   - Basis Data MySQL / MariaDB (LAMPP)
   - Gateway Pemandu AI (Key Institusi + Guardrails)
   - Dashboard Dosen, Integritas, dan SOC
               │
               │ (mTLS / HMAC Signed API - Port 4100)
               ▼
   [ Node Lab: Layanan Orchestrator (Node.js/TS) ]
   - Runner Sandbox (gVisor runsc / Linux Cgroups)
   - Bilik Kontainer Sasaran (Cap-drop ALL, No Egress, Read-only Rootfs)
   - Runner Verifikasi Patch Kode (Ephemeral, Tanpa Jaringan)
   - Proxy Bilik Berotentikasi Kepemilikan (*.lab.kancil.local)
```

---

## Prasyarat Lingkungan Pengembangan

1. **Sistem Operasi**: Linux (Ubuntu 22.04/24.04 LTS direkomendasikan).
2. **Bahasa Pemrograman & Runtime**:
   - PHP 8.4+ dengan ekstensi: `pdo_mysql`, `curl`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`.
   - Composer 2.x.
   - Node.js v20.x+ dan pnpm v9.x+.
3. **Basis Data**: MySQL 8.x atau MariaDB 10.11+ (atau lingkungan lokal LAMPP pada port 3306).
4. **Kontainer & Sandbox**: Docker Engine 24+ dengan dukungan gVisor (`runsc`).
5. **Reverse Proxy & WAF**: Caddy v2 dengan ModSecurity CRS (atau Coraza).

---

## Panduan Mulai Cepat (Quick Start)

### 1. Klon Repositori dan Pasang Dependensi

```bash
# Pasang dependensi Node.js / TypeScript
pnpm install

# Pasang dependensi PHP Laravel
cd apps/web
composer install
cd ../..
```

### 2. Konfigurasi Lingkungan (.env)

Salin berkas template lingkungan:

```bash
cp .env.example .env
```

Sesuaikan konfigurasi basis data dan kunci rahasia:

- `APP_KEY`: Kunci aplikasi Laravel (hasil `php artisan key:generate`).
- `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`: Kredensial MySQL lokal.
- `ORCHESTRATOR_API_SECRET`, `LAB_PROXY_HMAC_SECRET`, `TELEMETRY_HMAC_SECRET`: rahasia bersama dengan orchestrator (nilainya harus sama di kedua sisi).
- `FLAG_HMAC_SECRET` tidak diisi di platform. Rahasia itu hanya ada di `services/orchestrator/.env`.
- `AI_PROVIDER`: `mock` untuk mode luring atau `gemini` dengan `GEMINI_API_KEY`.

### 3. Migrasi dan Seeding Basis Data

```bash
# Jalankan migrasi seluruh tabel (Fase 1 sampai Fase 6)
/usr/bin/php8.4 artisan migrate --force

# Isi data awal tantangan, kelas, dan akun pengujian
/usr/bin/php8.4 artisan db:seed --force
```

### 4. Menjalankan Peladen Lokal

```bash
# Terminal 1: Portal Web RetazCTF (Port 3000)
/usr/bin/php8.4 artisan serve --host=127.0.0.1 --port=3000

# Sekali saja: buat services/orchestrator/.env dan bangun image bilik (butuh Docker)
pnpm lab:env
pnpm lab:build

# Terminal 2: Orchestrator (API 4100, Lab Proxy 4200)
pnpm lab:dev

# Opsional: uji asap keenam bilik dari spawn sampai flag (orchestrator harus aktif)
pnpm lab:smoke
```

Buka peramban di `http://127.0.0.1:3000`. Biarkan `ORCHESTRATOR_FALLBACK` kosong di `apps/web/.env`
agar platform memakai bilik sungguhan, bukan bilik tiruan.

---

## Rangkaian Pengujian Otomatis

Platform RetazCTF dilengkapi pengujian otomatis berlapis:

```bash
# 1. Pengujian Fitur & Keamanan Laravel (PHPUnit)
/usr/bin/php8.4 artisan test

# 2. Pengujian Unit & Runner Sandbox (Vitest)
pnpm vitest run

# 3. Pengujian Ujung ke Ujung Peramban (Playwright E2E)
pnpm --filter @kancil/web test:e2e

# 4. Validasi Seluruh Deskriptor Tantangan
pnpm challenges:validate

# 5. Audit Kerapian & Format Kode
pnpm lint
pnpm format
```

---

## Indeks Dokumentasi Sistem

- [Panduan Instalasi Node Platform](docs/panduan-instalasi-node-platform.md)
- [Panduan Instalasi Node Lab](docs/panduan-instalasi-node-lab.md)
- [Panduan Pembuatan Tantangan Baru](docs/panduan-membuat-tantangan.md)
- [Panduan Dosen & Tata Kelola Kelas](docs/panduan-dosen.md)
- [Catatan Keamanan & Model Ancaman](docs/catatan-keamanan.md)
- [Dokumen Perancangan Sistem](docs/Perancangan.md)

---

## Lisensi dan Hak Cipta

Hak Cipta (c) 2026 Proyek Skripsi RetazCTF. Seluruh hak cipta dilindungi undang-undang.
