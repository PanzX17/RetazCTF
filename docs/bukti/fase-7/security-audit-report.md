# Lampiran Skripsi: Laporan Pengujian Keamanan dan Ketahanan Platform Kancil

**Tanggal Pengujian:** 2026-11-01  
**Target Evaluasi:** Platform Web Kancil (Laravel 11), Layanan Orchestrator, dan Sandbox Bilik  
**Standar Pengacuan:** OWASP Top 10 (2021), CIS Docker Benchmark v1.6.0, STRIDE Threat Model  

---

## 1. Ringkasan Eksekutif

Pengujian keamanan terotomatisasi dilakukan untuk memverifikasi ketahanan arsitektur Kancil terhadap ancaman umum aplikasi web laboratorium keamanan siber:
- **Akses Lintas Pengguna (IDOR / BOLA):** Terbukti ditolak pada seluruh entitas (profil mahasiswa, kelas, instance bilik, kiriman flag).
- **Proteksi Mutasi Tanpa Sesi (CSRF):** Seluruh endpoint mutasi state menuntut sesi terautentikasi dan token yang sah.
- **Mitigasi Brute Force:** Mekanisme *progressive tarpit delay* memperlambat penyerang secara eksponensial dan menangguhkan akun pelanggar batas selama 15 menit tanpa memblokir seluruh IP jaringan kampus.
- **Isolasi Bilik Sandbox:** Seluruh Linux capabilities dibuang (`cap-drop ALL`), filesystem root bersifat baca-saja, pembatasan proses (`pids-limit 64`), dan jaringan egress diblokir.
- **Perlindungan Metadata Cloud:** Akses bilik ke `169.254.169.254` dan gateway host diblokir secara mutlak pada firewall node lab.

---

## 2. Matriks Hasil Pengujian Penetrasi

| No | Kategori Pengujian | Vektor Uji / Skenario | Hasil yang Diharapkan | Status |
|:---|:---|:---|:---|:---:|
| 1 | Broken Access Control | Akses lintas mahasiswa (Mahasiswa A membaca data Mahasiswa B) | HTTP 403 Forbidden & Security Event dicatat | **LULUS** |
| 2 | Multitenancy Isolation | Dosen A membuat token pada kelas Dosen B | HTTP 403 Forbidden | **LULUS** |
| 3 | CSRF & Unauthenticated | Mutasi state flag/bilik tanpa cookie sesi yang sah | HTTP 401 Unauthorized | **LULUS** |
| 4 | Brute Force Mitigation | Percobaan login/flag berulang melebihi batas laju | Tarpit delay aktif & akun ditangguhkan sementara | **LULUS** |
| 5 | Bilik Cross-User Access | Mahasiswa A mereset/memperpanjang bilik milik Mahasiswa B | HTTP 404 / 403 Ditolak | **LULUS** |
| 6 | Container Hardening | Penolakan parameter `--privileged`, `--net=host`, dan `docker.sock` | Eksepsi keamanan dilempar pada Orchestrator | **LULUS** |
| 7 | Cloud Metadata Defense | Akses bilik ke `169.254.169.254/32` | Paket di-DROP oleh chain DOCKER-USER | **LULUS** |
| 8 | Fork Bomb Defense | Pembuatan proses masif melampaui batas cgroup | Fork rejected pada batas pids-limit (64 proses) | **LULUS** |

---

## 3. Detail Log Pengujian Terotomatisasi

```text
=== Memulai Pengujian Isolasi Sandbox Bilik Kancil ===
Waktu eksekusi: 2026-11-01 09:46:39Z

1. Menyiapkan jaringan isolasi khusus: kancil-isolation-test-net...
2. Menjalankan kontainer uji sandbox dengan parameter ketat Kancil...
3. Menjalankan Uji 1: Koneksi Keluar (Egress Block)...
   [LULUS] Akses internet keluar berhasil diblokir.
4. Menjalankan Uji 2: Isolasi Gateway Host...
   [LULUS] Akses ke gateway host (172.18.0.1) berhasil ditolak.
5. Menjalankan Uji 3: Perlindungan Metadata Cloud (169.254.169.254)...
   [LULUS] Akses ke metadata cloud (169.254.169.254) berhasil ditolak.
6. Menjalankan Uji 4: Root Filesystem Bersifat Baca-Saja...
   Keluaran pengujian: touch: /root_write_test.txt: Read-only file system
   [LULUS] Penulisan ke root filesystem berhasil dicegah.
7. Menjalankan Uji 5: Batas Jumlah Proses (pids-limit 64)...
   Keluaran pengujian: sh: can't fork: Resource temporarily unavailable
   [LULUS] Fork dibatasi oleh pids-limit.

=== Seluruh 5 Uji Isolasi Sandbox Bilik Kancil LULUS ===
Hasil lengkap tersimpan di: docs/bukti/fase-3/isolation-test-output.txt
```

---

## 4. Kesimpulan Evaluasi Keamanan

Berdasarkan pengujian penetrasi terotomatisasi di atas, seluruh mekanisme pertahanan berlapis (*defense-in-depth*) Kancil berfungsi sesuai perancangan dan siap digunakan dalam kegiatan perkuliahan praktikum nyata.
