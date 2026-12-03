# Rancangan Kotak Serang lewat VNC

Status: DISETUJUI pemilik dan SELESAI DIBANGUN, 24 November 2026 (KEPUTUSAN butir 30). Lihat bagian 14 untuk penyimpangan dari rancangan awal.
Tanggal: 24 November 2026.
Asal: permintaan dosen pembimbing agar mahasiswa bekerja di tampilan Linux (Kali) lewat VNC.

## 1. Tujuan

Mahasiswa membuka satu tab peramban dan mendapat desktop Kali ringan yang sungguhan
(Firefox, Burp Suite Community, terminal). Dari desktop itu mahasiswa hanya bisa
menjangkau aplikasi sasaran di biliknya sendiri. Mahasiswa tidak perlu memasang apa pun.

Bukan tujuan versi ini:
- Desktop Kali penuh dengan semua paket (`kali-linux-everything`).
- Akses internet dari desktop.
- Desktop yang menyimpan berkas antarsesi.
- VPN atau Kali milik mahasiswa yang disambungkan sendiri (butir 6 tetap berlaku).

## 2. Perubahan keputusan

Butir 21 dan 25 di `KEPUTUSAN.md` perlu diubah oleh pemilik. Usulan kalimat ada di
bagian 11. Butir lain tidak berubah; secara khusus butir 6 (tanpa VPN), 7 (tiga zona),
10 (jawaban hanya di server), dan 12 (Mentor tanpa flag).

## 3. Arsitektur

```
Peramban mahasiswa
  │  tab 1: platform Laravel  (http://localhost:8000)
  │  tab 2: Kotak Serang      (http://localhost:8090/kotak/<instanceId>/)   ← origin terpisah
  ▼
Orchestrator (Node.js)
  ├─ listener lab    :8081  /lab/<id>/...      → kontainer sasaran :8080   (sudah ada)
  └─ listener kotak  :8090  /kotak/<id>/...    → kontainer kotak  :6080   (baru, HTTP + WebSocket)
                                                     │
                     jaringan internal per bilik     │  (Internal: true, tanpa egress)
                     kancil-net-<id>                 │
                        ├─ kancil-bilik-<id>   alias "sasaran"
                        └─ kancil-kotak-<id>   Xvnc + XFCE + websockify/noVNC
```

Prinsip yang dijaga:
- Hanya orchestrator yang menyentuh Docker (prinsip 2). Platform tidak tahu IP kontainer.
- API orchestrator tidak bertambah jenisnya: `spawn` mendapat opsi `kotak: true`;
  `kill`, `extend`, dan `status` berlaku untuk bilik beserta kotaknya sekaligus.
- Kontainer kotak tidak menerima flag, rahasia HMAC, kunci API, atau variabel rahasia apa pun.

## 4. Image Kotak Serang

Lokasi: `infra/kotak-serang/` (bukan `challenges/`, karena image ini tidak rentan dengan sengaja).

| Komponen | Pilihan | Alasan |
|---|---|---|
| Dasar | `kalilinux/kali-rolling`, digest dipatok | Resmi, terawat |
| Desktop | `xfce4` minimal tanpa `xfce4-goodies` | Paling ringan yang tetap terasa seperti Kali |
| Server VNC | `tigervnc-standalone-server` (Xvnc) | Terawat, tidak butuh X server terpisah |
| Jembatan peramban | `novnc` + `websockify` dari repo Kali | Terawat, tanpa CDN |
| Alat | `firefox-esr`, `burpsuite`, `curl`, `sqlmap`, `nmap`, `ffuf`, `gobuster`, wordlist kecil | Cukup untuk tantangan 00 sampai 07 |
| Pengguna | `kali` (uid 1000), tanpa sudo | Tidak ada root di dalam desktop |

Konfigurasi bawaan:
- Firefox dibuka ke `http://sasaran:8080/`, dengan profil proxy Burp siap pakai (127.0.0.1:8080 di dalam kotak).
- Resolusi 1366x768, bisa diubah lewat pengaturan noVNC (scaling lokal).
- Xvnc hanya mendengarkan di `127.0.0.1:5901` di dalam kontainer. Yang terbuka ke jaringan bilik hanya websockify `:6080`.
- Xvnc berjalan dengan `-SecurityTypes None` karena autentikasi dilakukan di proxy
  orchestrator (bagian 6), dan port 6080 hanya bisa dijangkau dari orchestrator.
- Tampilan: wallpaper dan panel bernuansa Kali, dengan label "RetazCTF, Kotak Serang"
  di panel atas. Tanpa logo institusi (butir 21).

Perkiraan ukuran image 2,5 sampai 3,5 GB. Image dibangun sekali di node lab.

## 5. Batas sumber daya dan isolasi kontainer kotak

| Parameter | Nilai | Catatan |
|---|---|---|
| Runtime | `runsc` (gVisor), gagal-tertutup | Sama dengan bilik (T-07) |
| Memori | 1536 MB | Burp (Java) memakan sekitar 500 MB |
| CPU | 1,0 inti | |
| PID | 256 | Firefox memakai banyak proses |
| `--cap-drop ALL`, `no-new-privileges` | ya | |
| Root filesystem | read-only | |
| tmpfs | `/home/kali` 256 MB, `/tmp` 128 MB, `/run` 16 MB | Hilang saat kotak mati |
| `/dev/shm` | 256 MB | Firefox butuh |
| `--privileged`, `--net=host`, mount `docker.sock` | dilarang | Ditolak `validateSafeContainerConfig` |
| Masa hidup | sama dengan bilik, maksimal 60 menit | Mati bersama bilik |
| Menganggur | dimatikan setelah 15 menit tanpa koneksi WebSocket | Menghemat RAM |

Kapasitas: variabel `KOTAK_MAX_ACTIVE` (bawaan 3 di localhost). Bila penuh, spawn
dengan `kotak: true` ditolak dengan pesan "Kotak Serang sedang penuh. Coba lagi beberapa
menit lagi, atau kerjakan tantangan ini lewat peramban biasa." Bilik tanpa kotak tetap
bisa dijalankan. Satu mahasiswa hanya boleh punya satu kotak aktif.

Panduan kapasitas: kira-kira 1 kotak per 2 GB RAM bebas di node lab.
VPS 8 GB menampung sekitar 3 kotak; 16 GB sekitar 6 sampai 7.

## 6. Autentikasi dan origin

Masalah yang dicegah: tantangan 02 adalah XSS. Bila kotak berada di origin yang sama
dengan aplikasi sasaran (`/lab/...`), skrip di aplikasi sasaran bisa menjangkau endpoint kotak.

Rancangan:
1. Kotak dilayani di listener dan port terpisah (`:8090`), sehingga origin-nya berbeda
   dari aplikasi sasaran (`:8081`) dan dari platform (`:8000`). Di VPS menjadi subdomain
   sendiri, misalnya `kotak.<domain>`, lewat Caddy.
2. Tiket kotak ditandatangani dengan `scope: "kotak"`. Tiket lab (`scope` lama atau
   `"lab"`) ditolak di listener kotak, dan sebaliknya. Tiket berumur 60 detik; setelah
   dipakai, ditukar dengan cookie `kancil_kotak_session` (`HttpOnly`, `SameSite=Strict`,
   `Path=/kotak/<id>/`, `Secure` di produksi).
3. Setiap permintaan HTTP dan setiap `upgrade` WebSocket diperiksa: tiket atau cookie sah,
   pemilik bilik sama dengan pemilik sesi (anti-IDOR), status bilik `running`.
4. Untuk WebSocket, header `Origin` wajib sama dengan origin kotak. Selain itu ditolak.
5. Header `ticket` dibuang sebelum diteruskan; cookie tidak diteruskan ke kontainer.
6. Kotak dibuka di tab baru (`noopener`). Tidak di-iframe pada versi ini, sehingga
   `X-Frame-Options: DENY` tetap berlaku.

## 7. Jaringan per bilik

Saat ini `createNetwork` memasang `enable_icc=false`, sehingga dua kontainer di jaringan
yang sama tidak bisa saling menjangkau. Kotak harus bisa menjangkau sasaran.

Rancangan:
- Bilik tanpa kotak: tidak berubah (`enable_icc=false`).
- Bilik dengan kotak: jaringan per bilik dibuat dengan `enable_icc=true`. Jaringan ini
  tetap `Internal: true` (tanpa rute keluar) dan hanya berisi dua kontainer milik satu
  mahasiswa. Orchestrator menolak memasang kontainer ketiga ke jaringan itu.
- Kontainer sasaran mendapat alias DNS `sasaran` di jaringan itu.
- Kotak tidak punya rute ke platform, basis data, orchestrator API, metadata cloud, atau internet.
  Firewall node lab (`infra/firewall/`) ditambah aturan yang sama untuk subnet kotak.

Risiko yang tersisa dan diterima: mahasiswa bisa menjalankan alat apa pun terhadap
biliknya sendiri, termasuk membanjirinya. Dampaknya terbatas pada biliknya sendiri
karena batas CPU, memori, dan PID.

## 8. Tingkat dan deskriptor tantangan

Tambahan opsional di `challenge.yaml` (skema zod di `packages/shared/src/descriptor.ts`):

```yaml
kotakSerang:
  tersedia: true        # bawaan false
  alatDisarankan: ["burpsuite", "sqlmap"]   # hanya teks bantuan di layar Briefing
```

Usulan awal: 00 dan 01 tidak memakai kotak (Pemula, cukup peramban). 02, 03, 04, dan 07
menawarkan kotak. Tantangan buatan admin bisa mencentang "Tawarkan Kotak Serang" hanya
bila tantangannya memakai template bilik dari katalog (butir 14).

## 9. Alur mahasiswa (layar Lab, tetap tiga zona)

1. Zona Bilik menampilkan dua pilihan: "Mulai bilik" dan "Mulai bilik dengan Kotak Serang".
   Tombol utama tetap satu; pilihan kedua berupa kotak centang di bawahnya.
2. Setelah siap, zona Bilik berisi tautan "Buka Kotak Serang di tab baru" dan sisa waktu.
3. Flag disalin dari desktop lewat panel papan klip noVNC, lalu ditempel di formulir
   Misi di platform. Flag tetap diperiksa di server (hash).
4. "Akhiri bilik" mematikan sasaran dan kotak sekaligus.

Pemandu tidak melihat layar desktop dan tidak menerima isi terminal. Bila mahasiswa
menempel keluaran terminal ke Ruang Tanya, isinya diperlakukan sebagai data tak tepercaya
(butir 16) dan tetap melewati OutputGuard.

## 10. Peristiwa `learning_events`

Ditambahkan ke `docs/05-peran-ai.md` bagian 7:
- `kotak_mulai`: tantangan, waktu tunggu sampai siap (detik).
- `kotak_dibuka`: koneksi WebSocket pertama.
- `kotak_berhenti`: durasi, alasan (`waktu_habis`, `menganggur`, `diakhiri`, `galat`).
- `kotak_ditolak`: alasan (`kapasitas_penuh`, `sudah_punya_kotak`).

Orchestrator mengirim peristiwa ke platform lewat jalur telemetri bertanda tangan yang
sudah ada (T-05). Isi properti tidak berisi IP, tiket, atau isi layar.

## 11. Usulan perubahan KEPUTUSAN.md

Butir 21, kalimat baru:
"Image Docker bebas dari dosen, VPN pengguna, Kali desktop penuh, papan peringkat global,
logo institusi tanpa izin. Desktop Kali ringan lewat noVNC (Kotak Serang) bukan Kali
desktop penuh dan diatur oleh butir 30."

Butir 30, baru:
"Kotak Serang (T3) berupa desktop Kali ringan yang dibuka di peramban lewat noVNC,
satu per mahasiswa per bilik, hanya menjangkau bilik miliknya, tanpa internet, mati
bersama bilik atau setelah 15 menit menganggur, dan dibatasi jumlahnya per node lab.
Butir ini menggantikan penundaan Kotak Serang di butir 25; jawaban acak per bilik dan
First Blood tetap tertunda. (Permintaan dosen pembimbing; disetujui pemilik, <tanggal>.)"

## 12. Sub-fase pengerjaan

Setiap sub-fase satu commit dengan tes yang lulus, lalu berhenti untuk ditinjau.

| Sub-fase | Isi | Uji | Butuh izin |
|---|---|---|---|
| K0 | Diagnosis dan perbaikan bilik yang gagal di localhost | Enam tantangan bisa dimulai sampai flag diterima | Docker |
| K1 | Image `infra/kotak-serang/` dan skrip build | Uji asap: kontainer hidup, `:6080` menjawab, `sasaran` terjangkau, internet tidak | Docker dan jaringan (apt saat build) |
| K2 | Orchestrator: opsi `kotak` pada spawn, jaringan ICC khusus, listener `:8090` dengan proxy HTTP dan WebSocket, tiket ber-scope, batas kapasitas, pemusnah menganggur | Vitest dengan FakeDocker: IDOR, scope tiket, Origin, kapasitas, kill berpasangan, kontainer ketiga ditolak | Tidak |
| K3 | Platform: skema deskriptor, tombol di layar Lab, pesan galat, `learning_events` | PHPUnit: kotak tidak ditawarkan bila deskriptor tidak mengizinkan, peristiwa tercatat, tidak ada URL kotak untuk bilik milik orang lain | Tidak |
| K4 | Dokumen: KEPUTUSAN, panduan instalasi node lab, catatan keamanan, panduan dosen; uji Playwright manual satu alur | Daftar periksa manual | Docker |

Proxy WebSocket ditulis dengan modul `node:http` dan `node:net` bawaan (sekitar 60 baris)
supaya tidak menambah dependensi; `http-proxy` tidak lagi terawat aktif.

## 13. Yang belum pasti

- Performa Firefox dan Burp di bawah gVisor belum diukur. K1 akan mengukurnya; bila
  terlalu lambat, opsinya adalah menghapus Burp dari image dasar, bukan mematikan gVisor.
- Lisensi Burp Suite Community mengizinkan pemakaian gratis; image tidak didistribusikan
  ke publik, hanya dibangun di node lab sendiri.
- Latensi noVNC lewat internet dari VPS ke mahasiswa baru bisa diuji setelah pindah ke VPS.

## 14. Catatan implementasi (penyimpangan dari rancangan di atas)

- Port proxy kotak `4300` (bukan `8090`) agar berurutan dengan 4100 dan 4200.
- Tiket kotak berumur 60 detik, sehingga tautan tidak dibuat saat spawn. Tombol di layar Lab membuka `/tantangan/{id}/kotak` di platform, yang meminta tautan baru lewat `status` orchestrator untuk bilik milik mahasiswa itu sendiri, lalu mengalihkan ke sana.
- Batas PID kotak 1024, bukan 256: batas ini menghitung thread, dan Firefox crash pada 256.
- Image memasang plugin panel, menu, dan wallpaper Kali, serta konfigurasi wallpaper untuk monitor `VNC-0` di skeleton home.
- Build image memakai `--network host` (bagian 4 panduan instalasi node lab).
- `kotak_berhenti` hanya dicatat platform saat mahasiswa mengakhiri bilik. Penghentian karena menganggur atau waktu habis terjadi di node lab dan belum dilaporkan balik ke platform.
- Pengukuran di laptop pengembangan (runc, tanpa gVisor): desktop siap kurang dari 10 detik, memakai sekitar 750 MB dengan Firefox terbuka.

