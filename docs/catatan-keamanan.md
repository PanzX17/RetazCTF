# Catatan Keamanan dan Model Ancaman: RetazCTF Cyber Range

Dokumen ini mendokumentasikan arsitektur keamanan, model ancaman (_threat model_), dan parameter pengerasan (_hardening_) yang diterapkan pada seluruh lapisan platform RetazCTF.

---

## 1. Prinsip Utama Keamanan RetazCTF

1. **Keamanan Lebih Dulu dari Fitur**: Tidak ada fitur baru yang diizinkan memperlemah isolasi sistem.
2. **Pemisahan Platform dan Lab (Dua Node)**: Kode platform tidak memiliki akses ke soket Docker. Hanya orchestrator pada Node Lab yang mengelola kontainer melalui API sempit bertanda tangan HMAC.
3. **Rahasia di Luar Kode**: Seluruh kunci rahasia dilewatkan melalui variabel lingkungan; repositori bebas dari token atau kredensial mentah.
4. **Flag Dinamis per Pengguna per Bilik**: Flag diturunkan melalui algoritma `HMAC-SHA256(user_id, challenge_id, instance_id, FLAG_HMAC_SECRET)`. Kunci rahasia HMAC tidak pernah disuntikkan ke dalam bilik sasaran; peladen hanya menyimpan hash flag.
5. **Kerahasiaan Prompt AI**: Flag dinamis, solusi resmi, dan kode referensi tidak pernah dimasukkan ke dalam konteks prompt Pemandu AI.
6. **Eksekusi Kode Mahasiswa Terisolasi**: Patch mahasiswa hanya diuji di dalam runner sementara (_ephemeral_), tanpa akses jaringan, dengan batas waktu dan memori yang ketat.

---

## 2. Analisis Model Ancaman (STRIDE Matrix)

| Kategori STRIDE                                  | Potensi Ancaman                                                                         | Mitigasi yang Diterapkan di RetazCTF                                                                                                                                               |
| :----------------------------------------------- | :-------------------------------------------------------------------------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Spoofing (Pemalsuan Identitas)**               | Penyerang memalsukan header `X-Forwarded-For` agar IP korban terblokir.                 | `TrustProxyService` memverifikasi alamat IP remote langsung terhadap daftar proxy tepercaya (`TRUSTED_PROXIES`); header mentah dari sumber tak tepercaya diabaikan.              |
| **Tampering (Manipulasi Data)**                  | Mahasiswa memodifikasi nilai skor atau mengubah berkas di luar ruang lingkup tantangan. | Rumus skor dihitung mutlak di sisi peladen; diff patch divalidasi dengan batasan berkas, ukuran (10 KB), dan baris (100 baris).                                                  |
| **Repudiation (Penyangkalan Tindakan)**          | Pengguna menyangkal telah mengirimkan serangan atau melakukan brute force.              | Seluruh mutasi state, kegagalan autentikasi, dan anomali bilik dicatat pada tabel `security_events` dan `admin_audit_logs` dengan `correlation_id` imutabel.                     |
| **Information Disclosure (Kebocoran Informasi)** | Pemandu AI membocorkan flag; penyerang membaca data mahasiswa lain (IDOR).              | Sanitasi keluaran AI (_output sanitizer_) mencegat pola flag; otorisasi kepemilikan objek ditegakkan di setiap endpoint API; asisten tidak dapat melihat data pribadi mahasiswa. |
| **Denial of Service (Penyangkalan Layanan)**     | Penyerang menjalankan fork bomb di bilik atau membanjiri portal login.                  | Pembatasan proses bilik (`pids-limit 64`); batas laju bertahap (_progressive tarpit delay_) pada portal; circuit breaker pada gateway AI.                                        |
| **Elevation of Privilege (Eskalasi Hak Akses)**  | Penyerang keluar dari kontainer bilik ke kernel host (_container breakout_).            | Runtime gVisor (`runsc`), seluruh capabilities dibuang (`cap-drop ALL`), `no-new-privileges: true`, seccomp ketat, dan root filesystem baca-saja.                                |

---

## 3. Parameter Sandbox Bilik dan Runner Patch

Setiap bilik kontainer di Node Lab dijalankan dengan parameter isolasi berlapis:

```
Runtime Engine       : runsc (gVisor application kernel)
Capabilities Linux   : Cap-Drop ALL (seluruh Linux capabilities dibuang)
Privilege Escalation : no-new-privileges: true
Root Filesystem      : Read-Only (ro)
Tmpfs Mounts         : /tmp (16m, rw, noexec, nosuid)
                       /run (8m, rw, noexec, nosuid)
                       /var/tmp (8m, rw, noexec, nosuid)
Alokasi Memori       : 256 MB (Swap: 0)
Alokasi CPU          : 0.5 Core (cgroups quota)
Batas Proses         : 64 PIDs (mencegah fork bomb)
Jaringan             : Bridge internal khusus per bilik (ICC: false)
Egress Jaringan      : DITOLAK MUTLAK (iptables chain DOCKER-USER)
```

Larangan Keras pada Orchestrator:

- Parameter `--privileged` ditolak mutlak.
- Parameter `--net=host` ditolak mutlak.
- Mount `/var/run/docker.sock` ditolak mutlak.

---

## 4. Perlindungan Jaringan dan Firewall Node Lab

Firewall Node Lab (`infra/firewall/setup-firewall.sh`) dikonfigurasi pada chain `DOCKER-USER`:

1. **Pemblokiran Egress**: Seluruh paket keluar dari interface jembatan bilik (`br-+`) ke internet publik di-DROP.
2. **Pemblokiran Metadata Cloud**: Akses bilik ke `169.254.169.254/32` (AWS/GCP/Azure/OpenStack metadata) di-DROP.
3. **Pemblokiran Gateway Host**: Akses bilik ke `127.0.0.0/8` dan subnet privat host di-DROP untuk mencegah _lateral movement_.
4. **Perlindungan IPv6**: Seluruh penerusan IPv6 dari interface bilik di-DROP secara mutlak.
5. **Akses ke Host**: `DOCKER-USER` tidak menyaring koneksi yang ditujukan ke host sendiri. `infra/firewall/block-booth-to-host.sh` menolak koneksi baru dari antarmuka bilik (`kz*`) di chain `INPUT`, IPv4 dan IPv6.

---

## 5. Pertahanan Stored XSS pada Dashboard SOC

Log keamanan pada dashboard SOC sering memuat muatan serangan yang dikirimkan penyerang (seperti `<script>alert(1)</script>`, payload SVG, atau header User-Agent berbahaya).

Mitigasi RetazCTF:

- Seluruh keluaran log pada antarmuka admin (`soc.blade.php`) dirender menggunakan pengodean entitas HTML ketat (`htmlspecialchars` atau sintaks kurung ganda Blade `{{ ... }}`).
- Sintaks Blade mentah `{!! ... !!}` dilarang keras untuk data yang berasal dari masukan pengguna atau log keamanan.
- Header HTTP `X-Content-Type-Options: nosniff` dan `Content-Security-Policy` aktif pada reverse proxy.

---

## 5b. Kotak Serang (desktop Kali lewat noVNC)

Rancangan: `docs/rancangan-kotak-serang-vnc.md` (KEPUTUSAN butir 30).

| Ancaman | Pengendalian |
|---|---|
| Desktop dipakai menyerang selain bilik sendiri | Jaringan bilik `Internal: true` (tanpa egress); ICC hanya dibuka pada jaringan yang berisi tepat dua kontainer milik satu mahasiswa; orchestrator menolak kontainer ketiga; reaper menghapus kontainer liar berlabel bilik itu. Diuji nyata: internet dan API orchestrator di host tidak terjangkau. |
| Lolos dari kontainer | gVisor bila ada (gagal-tertutup), `--cap-drop ALL`, `no-new-privileges`, root filesystem read-only, pengguna `kali` tanpa sudo, batas memori 1,5 GB, CPU 1 inti, 1024 PID (batas ini menghitung thread). |
| Rahasia bocor ke desktop | Kontainer kotak tidak menerima flag, rahasia HMAC, kunci API, atau berkas suntikan. Env hanya `KOTAK_GEOMETRY`. |
| Mahasiswa membuka desktop orang lain (IDOR) | Tiket kotak bertanda tangan HMAC, ber-scope `kotak`, berumur 60 detik, ditukar dengan cookie ber-scope `kotak-session` yang `HttpOnly`, `SameSite=Strict`, dan `Path=/kotak/<id>/`. Pemilik bilik diperiksa di setiap permintaan HTTP dan WebSocket. Platform hanya mengalihkan pemilik ke tautan baru yang diminta ke orchestrator; alamat dan tiket desktop tidak pernah disimpan atau dirender. |
| Tiket lab dipakai untuk desktop atau sebaliknya | Scope diverifikasi: tiket tanpa scope atau `lab` ditolak di proxy kotak, tiket `kotak` ditolak di Lab Proxy. |
| XSS di aplikasi sasaran (misalnya tantangan 02) menjangkau desktop | Desktop dilayani di port atau subdomain sendiri. Catatan: cookie tidak dipisahkan per port dan `SameSite` menganggap port berbeda sebagai situs yang sama, jadi skrip di origin bilik tetap bisa mengirim permintaan ke proxy kotak. Pertahanannya: proxy kotak hanya menerima GET/HEAD, respons lintas origin tidak bisa dibaca, dan upgrade WebSocket ditolak bila header `Origin` bukan origin kotak. |
| Clickjacking desktop | `X-Frame-Options: DENY` dan `frame-ancestors 'none'` pada semua respons proxy kotak. |
| Kehabisan sumber daya node | `KOTAK_MAX_ACTIVE` per node (bawaan 3), satu desktop per mahasiswa, desktop dimatikan setelah 15 menit tanpa koneksi atau bersama biliknya. Bilik tanpa desktop tetap bisa dijalankan saat kotak penuh. |
| Tiket bocor ke log | Galat kueri platform dicatat tanpa nilai bind (perbaikan 566370a); proxy kotak tidak mencatat URL. |

Sisa risiko yang diterima: mahasiswa bisa membanjiri biliknya sendiri dari desktop; dampaknya terbatas pada bilik itu oleh batas CPU, memori, dan PID.

## 5c. Sinyal Mode Ujian dan Data Pribadi

Tantangan token kelas mencatat sinyal pendukung untuk ditinjau dosen. Sinyal ini bukan bukti dan tidak pernah memicu sanksi otomatis.

- **Yang dicatat:** tab disembunyikan atau ditampilkan lagi, keluar dari layar penuh (bila diaktifkan admin), penyalinan teks soal di luar kolom isian, serta waktu penyelesaian. Isi salinan tidak pernah dikirim. Data disimpan di tabel `integrity_events`, terpisah dari log keamanan dan log audit admin, dengan batas laju per jenis dan batas baris per mahasiswa.
- **Yang tidak dilakukan:** tidak ada kamera, rekam layar, pembacaan papan klip, atau pemblokiran klik kanan, tombol, dan penutupan halaman. Ajakan masuk layar penuh hanya mengajak, dapat ditutup, dan tidak menutupi halaman. Sistem tidak mendeteksi tangkapan layar.
- **IP login:** setiap sesi menyimpan hash IP berkunci (HMAC dengan `IP_HASH_SECRET`), bukan IP mentah. Dosen hanya melihat jumlah IP berbeda, tidak pernah hash-nya. Hash IP mentah dihapus setelah 14 hari oleh perintah `kancil:prune-session-ips` (harian), yang lebih dulu menulis satu baris agregat per mahasiswa per hari di `session_ip_daily` (jumlah sesi dan jumlah IP berbeda, tanpa hash) untuk laporan kelas.
- **Syarat operasional:** perintah itu hanya berjalan bila cron memanggil `php artisan schedule:run` setiap menit (lihat panduan instalasi node platform, bagian 5). Tanpa cron, hash IP tidak terhapus dan janji 14 hari tidak terpenuhi. Pemasangan cron di server belum diverifikasi.
- **Batas data:** sesi yang dihapus saat keluar akun tidak masuk hitungan, sehingga angka bisa lebih kecil dari kenyataan. Sesi bersamaan dan jumlah IP bisa positif palsu (beberapa perangkat milik satu orang, jaringan kampus bersama).
- **Editor petunjuk dosen:** hanya untuk dosen pemilik kelas yang diberi tantangan itu dan hanya bila admin memilih `admin_dosen`. Yang diubah hanya teks petunjuk, dan perubahan dicatat sebagai `lecturer_hint_edited` tanpa isi teksnya.

## 6. Prosedur Tanggap Darurat dan Kill-Switch

Bila terjadi anomali kritis pada bilik praktikum:

1. **Kill Instance Individual**:
   ```bash
   curl -X POST http://127.0.0.1:4100/api/v1/instances/<instance_id>/kill \
     -H "Content-Type: application/json" \
     -H "x-kancil-signature: <signature>" \
     -d '{"reason": "emergency_isolation"}'
   ```
2. **Reaper Pembersih Massal**:
   Layanan reaper pada orchestrator secara otomatis mematikan dan membuang kontainer yang melewati masa aktif (TTL) setiap 30 detik.
3. **Emergency Network Cutoff**:
   Jika dicurigai ada kebocoran jaringan, jalankan perintah darurat:
   ```bash
   sudo iptables -I DOCKER-USER -i br-+ -j DROP
   ```
