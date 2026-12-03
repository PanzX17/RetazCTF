# Walkthrough K0: bilik berjalan di localhost

Tanggal: 24 November 2026. Branch: `feat/kotak-serang-vnc`. Rancangan induk: `docs/rancangan-kotak-serang-vnc.md`.

## Masalah yang ditemukan

1. Orchestrator tidak bisa dijalankan: skrip `start` memakai `tsx` yang tidak tercantum, dan tidak ada berkas env.
2. Platform memakai bilik tiruan (`ORCHESTRATOR_FALLBACK=1`) karena orchestrator mati. Bilik tiruan tidak bisa dipecahkan.
3. Hanya tantangan 01 yang punya Dockerfile; tidak ada skrip build image.
4. Root filesystem bilik read-only, sehingga penyuntikan flag gagal tanpa pesan dan bilik menyajikan flag statis dari image. Flag yang dikirim mahasiswa selalu ditolak.
5. Tantangan 00, 02, 03, 04, dan 07 hanya berisi kode untuk Analisis Kode, tanpa aplikasi yang bisa diserang dan tanpa jalan ke flag.
6. Tes PHP gagal bila orchestrator sungguhan sedang berjalan di port 4100.

## Yang dibuat

| Commit | Isi |
|---|---|
| `13d19ca` | Berkas suntikan masuk ke volume anonim per bilik di `/var/www/kancil` (root filesystem tetap read-only). Penyuntikan gagal membatalkan spawn; spawn gagal menghapus kontainer dan jaringan. |
| `f54967c` | `tsx` dicantumkan, `pnpm lab:env` (membuat `services/orchestrator/.env` tanpa menampilkan rahasia), `pnpm lab:dev`, `FLAG_HMAC_SECRET` dikeluarkan dari contoh env platform. |
| `8eb6bfb` | Dockerfile dan `runtime/router.php` untuk 00, 02, 03, 04, 07. Kode yang dianalisis tidak diubah; router membungkusnya, memberi SQLite sungguhan (03, 04, 07), dan membaca flag bilik dari berkas suntikan. `pnpm lab:build` membangun semua image. |
| `103b05b` | `pnpm lab:smoke`: spawn, eksploitasi lewat Lab Proxy, dan pencocokan hash flag untuk keenam bilik. PHPUnit diarahkan ke port tertutup. |

Jalur serangan tiap bilik:

| Tantangan | Jalur ke flag |
|---|---|
| 00 | Header respons `X-Kancil-Diagnostik` |
| 01 | `GET /config.php.bak` |
| 02 | Payload XSS memanggil `window.ambilFlagBilik()`; flag tidak ada di sumber halaman |
| 03 | `GET /dokumen.php?doc_id=100` (dokumen milik pengguna lain) |
| 04 | Masuk dengan `admin' OR '1'='1`; galat SQL ditampilkan seperti portal debug |
| 07 | Komentar TODO menunjuk `/debug/akun`; hash MD5 koordinator dipecahkan dengan wordlist umum |

## Cara menjalankan

```bash
pnpm lab:env      # sekali; lalu hapus FLAG_HMAC_SECRET dari apps/web/.env sesuai pesan skrip
pnpm lab:build    # sekali, dan setiap kali isi tantangan berubah (butuh Docker)
pnpm lab:dev      # orchestrator: API 4100, Lab Proxy 4200
pnpm lab:smoke    # opsional, dengan orchestrator aktif
```

Kosongkan `ORCHESTRATOR_FALLBACK` di `apps/web/.env` supaya platform tidak pernah memakai bilik tiruan.

## Hasil uji

- `pnpm lab:smoke`: 6 dari 6 lulus.
- Vitest orchestrator: 73 lulus, 2 dilewati. Vitest shared: 65 lulus.
- PHPUnit: 660 lulus, termasuk saat orchestrator sungguhan aktif.
- `pnpm challenges:validate` (PHP dan TypeScript): 6 deskriptor valid.
- Spawn dan kill lewat `OrchestratorClient` Laravel membuat dan menghapus kontainer sungguhan.

## Yang belum diuji

- Alur klik lengkap di peramban (masuk, Mulai bilik, kirim flag di layar Misi). Jalurnya sama dengan uji `OrchestratorClient`, tetapi belum dijalankan dengan Playwright.
- gVisor: node ini tidak punya `runsc`, sehingga bilik berjalan di runc lewat opt-in pengembangan. Wajib dipasang di VPS.
- Image dasar `php:8.2-alpine` belum dipin dengan digest.
- Petunjuk 07 yang baru dan perilaku 02 perlu ditinjau dosen sebelum dipakai mahasiswa.
- `vitest run` dari root monorepo tidak memuat `tests/setup-env.ts` orchestrator; jalankan tes orchestrator dari foldernya (masalah lama, belum diperbaiki).
