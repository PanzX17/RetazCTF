# RetazCTF: aturan proyek

## Konteks
RetazCTF adalah laboratorium virtual keamanan siber berbahasa Indonesia untuk mahasiswa (proyek skripsi). Mahasiswa menyerang aplikasi rentan yang sengaja dibuat di dalam bilik (kontainer terisolasi), dipandu Pemandu AI yang hanya memberi petunjuk bertahap, lalu memperbaiki kode dan membuktikan perbaikannya lolos uji otomatis.
Dokumen acuan: docs/Perancangan.md. Jika sebuah prompt bertentangan dengan dokumen itu, berhenti dan tanyakan dulu.

## Prinsip yang tidak boleh dilanggar
1. Keamanan lebih dulu dari fitur. Jangan menambah fitur yang melemahkan isolasi.
2. Platform dan lab adalah dua node. Kode platform tidak boleh mengakses Docker. Hanya layanan orchestrator yang menyentuh Docker, lewat API sempit (spawn, extend, kill, status) dan hanya dengan challenge_id dari allowlist.
3. Tidak ada rahasia di repositori. Semua rahasia lewat variabel lingkungan; sediakan .env.example tanpa nilai asli. Jangan pernah mencatat key API, flag, atau token ke log.
4. Flag bersifat dinamis per pengguna per bilik (HMAC). Rahasia HMAC tidak pernah masuk ke bilik, konteks AI, atau respons API. Platform hanya menyimpan hash flag.
5. Flag, solusi, dan rahasia server tidak pernah masuk ke prompt model AI.
6. Semua masukan pengguna divalidasi di server dengan skema, semua kueri berparameter, dan setiap objek diotorisasi berdasarkan pemiliknya (cegah IDOR).
7. Aplikasi tantangan yang sengaja rentan hanya boleh ada di folder challenges/ dan hanya berjalan di dalam bilik. Jangan pernah menyalin pola rentan ke kode platform.
8. Jangan menulis kriptografi sendiri. Pakai pustaka mapan.
9. Kode tak tepercaya (patch mahasiswa) hanya berjalan di runner ber-sandbox, tanpa jaringan, dengan batas waktu dan sumber daya.

## Teknologi
Monorepo pnpm dengan Laravel dan TypeScript.
- apps/web: Laravel 11 (PHP + Blade) dengan wrapper artisan di root monorepo
- services/orchestrator: layanan Node.js/TypeScript terpisah
- packages/shared: skema zod dan tipe bersama
- challenges/: satu folder per tantangan beserta deskriptornya
- docs/: dokumen perancangan
MySQL/MariaDB (LAMPP di lingkungan pengembangan lokal) dengan migrasi terversi dan tabel batas laju atomik, Caddy sebagai reverse proxy. Pengujian: PHPUnit (`php artisan test`), Vitest, dan Playwright. Lint dan format: ESLint dan Prettier.

## Cara bekerja
- Mulai dengan Implementation Plan dan tunggu persetujuan sebelum menulis kode.
- Kerjakan hanya fase yang diminta. Jangan menyentuh fase lain.
- Tulis uji bersama kodenya. Fase dianggap selesai bila uji lulus dan semua kriteria selesai di prompt terpenuhi.
- Perubahan kecil dan commit atomik. Pesan commit dalam bahasa Inggris (Conventional Commits).
- Bila ada celah spesifikasi, tanyakan. Jangan menebak untuk hal yang menyangkut keamanan.
- Jangan menambah dependensi tanpa menyebut alasannya, dan hindari paket yang tidak terawat.
- Jangan menjalankan perintah Docker atau jaringan tanpa meminta persetujuan saya.
- Setelah selesai, buat Walkthrough singkat: apa yang dibuat, cara menjalankannya, dan apa yang belum diuji.

## Bahasa
- Teks antarmuka dan pesan galat untuk pengguna: Bahasa Indonesia, nada wajar, tanpa tanda seru berlebihan dan tanpa emoji.
- Kode, nama variabel, komentar, dan commit: Bahasa Inggris.

## Istilah antarmuka
Tantangan, Bilik, Pemandu, Ruang Tanya, Celah, Analisis Kode.
Tingkat: Pemula, Dasar, Menengah, Mahir, Ahli.

## Konsep pembelajaran dan AI
- Baca docs/KEPUTUSAN.md sebelum menyusun rencana. Jangan membuka ulang keputusan di dalamnya.
- Susun Implementation Plan dulu dan tunggu persetujuan sebelum menulis kode. Kerjakan satu sub-fase, lalu berhenti untuk ditinjau.
- Satu layar, satu tugas. Tidak lebih dari tiga blok konten per layar.
- Jawaban, flag, dan isi petunjuk tidak pernah dikirim ke peramban sebelum waktunya dan tidak pernah masuk prompt Mentor.
- Setiap panggilan AI lewat App\Services\Ai\AiGateway. Tes memakai FakeProvider, bukan penyedia nyata.
- Setiap fitur baru menulis peristiwa ke learning_events sesuai docs/05-peran-ai.md, bagian 7.
- Satu commit per sub-fase, dengan tes yang lulus.

