# Walkthrough K1 sampai K4: Kotak Serang

Tanggal: 24 November 2026. Branch: `feat/kotak-serang-vnc`. Rancangan: `docs/rancangan-kotak-serang-vnc.md` (KEPUTUSAN butir 30).

## Yang dibuat

| Sub-fase | Commit | Isi |
|---|---|---|
| K1 | `6898a3a`, `8b3d331` | Image `kancil/kotak-serang:1.0.0` (`infra/kotak-serang/`): Kali XFCE dengan panel, menu, dan wallpaper Kali; TigerVNC di loopback; websockify/noVNC di port 6080; Firefox (profil siap Burp, beranda `http://sasaran:8080`), Burp Suite Community, curl, nmap, sqlmap, ffuf, gobuster, john, wordlist Kali. |
| K2 | `ae46f79` | Orchestrator: `spawn` dengan `kotak: true`, jaringan dua kontainer, alias `sasaran`, sandbox desktop, batas per mahasiswa dan per node, pembersihan bila gagal, reaper menganggur dan kontainer liar, proxy HTTP dan WebSocket di port 4300 dengan tiket ber-scope. |
| K3 | `df0f8d6` | Platform: blok `kotakSerang` di deskriptor (02, 03, 04, 07 menawarkan desktop), pilihan di zona Bilik, rute `/tantangan/{id}/kotak`, kolom `lab_instances.kotak`, peristiwa `kotak_*`. |
| K4 | `566370a` dan commit dokumen ini | Uji peramban ujung ke ujung menemukan bug lama: alamat bilik sungguhan tidak muat di `VARCHAR(255)`, sehingga setiap mahasiswa asli gagal memulai bilik, dan tiket ikut tercatat di log. Diperbaiki. Dokumen keamanan, instalasi node lab, dan panduan membuat tantangan diperbarui. |

## Cara menjalankan

```bash
bash scripts/build-kotak-serang.sh   # sekali (sekitar 2,4 GB)
pnpm lab:dev                         # API 4100, Lab Proxy 4200, Kotak Serang 4300
php artisan migrate                  # kolom lab_instances.kotak dan pelebaran fake_address
```

Di layar Lab tantangan 02, 03, 04, atau 07: buka zona Bilik, centang "Jalankan bersama Kotak Serang", tekan "Jalankan bilik", lalu "Buka Kotak Serang di tab baru".

## Hasil uji

- Vitest orchestrator: 84 lulus, 2 dilewati (11 tes baru untuk Kotak Serang, termasuk jembatan WebSocket sungguhan, penolakan Origin asing, dan pemisahan tiket lab dan kotak).
- PHPUnit: 668 lulus sebelum perbaikan K4, ditambah 2 tes regresi (`LabInstanceAddressTest`) dan 8 tes `KotakSerangTest`.
- Uji nyata dengan Docker: desktop berjalan read-only, `cap-drop ALL`, sebagai `kali`, tanpa rahasia di env; `sasaran` menjawab 200; internet dan API orchestrator di host tidak terjangkau; Firefox membuka aplikasi sasaran tantangan 04.
- Uji peramban (Playwright, Chromium): masuk sebagai mahasiswa demo, layar Lab, jalankan bilik bersama desktop, buka desktop di tab baru. Tiket tidak tersisa di URL, console tanpa galat.

## Yang belum diuji

- gVisor: laptop ini tidak punya `runsc`. Firefox dan Burp di bawah gVisor perlu diukur di VPS.
- Burp Suite belum dijalankan di dalam desktop (hanya Firefox, sqlmap, dan john).
- Beberapa desktop sekaligus dan perilaku saat `KOTAK_MAX_ACTIVE` penuh hanya diuji lewat Vitest, belum dengan Docker.
- Latensi noVNC lewat internet, dan Caddy dengan subdomain kotak, baru bisa diuji di VPS.
- Penghentian karena menganggur dan waktu habis belum dilaporkan ke `learning_events` platform.
