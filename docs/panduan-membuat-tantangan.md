# Panduan Pembuatan Tantangan Baru: RetazCTF Cyber Range

Dokumen ini memandu penyusun tantangan (_challenge author_ / asisten pengajar) dalam membuat dan mempublikasikan tantangan praktikum baru di platform RetazCTF.

---

## 1. Struktur Direktori Tantangan

Setiap tantangan disimpan dalam subdirektori tersendiri pada direktori `challenges/` dengan struktur baku:

```
challenges/XX-nama-tantangan/
├── challenge.yaml              # Deskriptor tantangan (skema Zod divalidasi)
├── Dockerfile                  # Berkas build image kontainer bilik
├── src/                        # Kode sumber aplikasi rentan
│   └── index.php
└── tests/                      # Spesifikasi uji otomatis & patch referensi
    ├── exploit.spec.json       # Uji eksploitasi (harus gagal setelah patch)
    ├── functional.spec.json    # Uji fungsional (harus tetap lulus)
    ├── reference.patch         # Patch solusi resmi (lulus kedua uji)
    ├── broken_functional.patch # Patch negatif yang merusak fungsi (harus ditolak)
    └── symptom_hiding.patch    # Patch negatif yang menyamarkan celah (harus ditolak)
```

---

## 2. Format Berkas Deskriptor (challenge.yaml)

Berkas `challenge.yaml` wajib mematuhi skema Zod pada `@kancil/shared/descriptor.ts`. Contoh deskriptor lengkap:

```yaml
id: "08-idor-profil-mahasiswa"
version: "1.0.0"
title: "IDOR: Eksfiltrasi Dokumen Sensitif Antar-Pengguna"
summary: "Mengeksploitasi parameter identifikasi numerik pada endpoint dokumen tanpa otorisasi kepemilikan."
description: |
  Aplikasi manajemen berkas digital mengizinkan pengguna melihat ringkasan profil dokumen melalui parameter id.
  Namun, peladen tidak memvalidasi apakah pengguna yang meminta memiliki hak akses atas dokumen target.

  Tugas Anda:
  1. Nyalakan bilik sasaran dan amati parameter permintaan dokumen.
  2. Akses dokumen rahasia milik pengguna lain untuk menemukan flag.
  3. Perbaiki baris kode otorisasi pada panel Analisis Kode.
owaspCategory: "A01:2021 - Broken Access Control"
skillLevel: "Dasar"
learningObjectives:
  - code: "CPL-KK01"
    description: "Mahasiswa mampu mengidentifikasi celah Insecure Direct Object References (IDOR) pada API web."
  - code: "CPL-KK02"
    description: "Mahasiswa mampu menerapkan validasi otorisasi berbasis sesi pada lapisan pengontrol aplikasi."
prerequisites:
  - slug: "dasar-http"
    title: "Dasar Protokol HTTP dan Parameter Kueri"
    summary: "Memahami bagaimana parameter GET/POST dikirimkan ke skrip backend peladen."
image:
  repository: "registry.kancil.local/challenges/08-idor-profil-mahasiswa"
  tag: "1.0.0"
  digest: "sha256:0000000000000000000000000000000000000000000000000000000000000800"
resources:
  memoryMb: 256
  cpuCores: 0.5
  pidsLimit: 64
  readOnlyRootfs: true
flag:
  type: "dynamic_hmac"
  prefix: "KANCIL"
hints:
  - level: 1
    tier: "konsep"
    text: "Otorisasi memeriksa apakah pengguna yang sudah terotentikasi berhak mengakses objek yang diminta."
  - level: 2
    tier: "arah"
    text: "Amati parameter kueri ?id=1 pada URL. Cobalah mengganti nilai parameter dengan identitas dokumen lain."
  - level: 3
    tier: "langkah"
    text: "Ubah parameter menjadi ?id=2 pada bilik Anda untuk membuka dokumen rahasia yang memuat flag."
codeAnalysis:
  files:
    - path: "src/dokumen.php"
      language: "php"
      vulnerableLines: [15]
  exploitTestPath: "tests/exploit.spec.json"
  functionalTestPath: "tests/functional.spec.json"
referenceSolution:
  summary: "Celah IDOR ditutup dengan menambahkan klausa WHERE user_id = :session_user_id sebelum menyajikan dokumen."
  reproductionSteps:
    - "Buka bilik sasaran dan navigasikan ke /dokumen.php?id=2."
    - "Salin flag dinamis yang tercantum pada dokumen milik pengguna lain."
```

### Aturan Ketat Deskriptor:

1. **Petunjuk (Hints)**: Wajib tepat 3 tingkat secara berjenjang (`konsep`, `arah`, `langkah`). Tidak boleh kurang atau lebih.
2. **Kategori OWASP**: Wajib memilih dari 10 kategori standar OWASP Top 10 (edisi 2021).
3. **Kunci Digest**: Seluruh image wajib memiliki format sha256 digest `sha256:[a-f0-9]{64}`.
4. **Solusi Referensi**: Wajib menyertakan `referenceSolution` lengkap dengan langkah reproduksi.

---

### Kotak Serang (opsional)

Tambahkan blok ini agar layar Lab menawarkan desktop Kali di peramban (KEPUTUSAN butir 30). Tanpa blok ini, atau dengan `tersedia: false`, orchestrator menolak membuat desktop untuk tantangan tersebut.

```yaml
kotakSerang:
  tersedia: true
  alatDisarankan: ["sqlmap", "burpsuite"]   # maksimal 10, hanya teks bantuan di layar Lab
```

Di dalam desktop, aplikasi sasaran selalu bernama `http://sasaran:8080`. Tawarkan desktop untuk tantangan yang memang butuh alat (Burp, sqlmap, john); tantangan Pemula cukup lewat peramban biasa agar kapasitas node tidak cepat habis.

### Flag di aplikasi bilik

Root filesystem bilik read-only. Flag bilik disuntikkan orchestrator ke `/var/www/kancil/` lewat `flag.files` (misalnya `path: "/var/www/kancil/flag.txt"`, `content: "{{flag}}"`), lalu dibaca oleh `runtime/router.php` tantangan. Jangan menulis flag tetap di kode atau image. Contoh lengkap ada di `challenges/04-masuk-tanpa-sandi-sqli/runtime/`.

## 3. Penulisan Spesifikasi Uji Otomatis

### A. Uji Eksploitasi (tests/exploit.spec.json)

Uji ini memverifikasi keberhasilan serangan. Pada aplikasi yang sudah di-patch dengan benar, uji ini **HARUS GAGAL**:

```json
{
  "name": "Eksploitasi Akses Dokumen Pengguna Lain",
  "method": "GET",
  "url": "/dokumen.php?id=2",
  "expectedStatus": 200,
  "bodyContains": "DOKUMEN_RAHASIA_FLAG"
}
```

### B. Uji Fungsional (tests/functional.spec.json)

Uji ini memverifikasi bahwa aplikasi tetap berfungsi normal bagi pengguna yang sah. Uji ini **HARUS TETAP LULUS**:

```json
{
  "name": "Akses Dokumen Sah Milik Sendiri",
  "method": "GET",
  "url": "/dokumen.php?id=1",
  "expectedStatus": 200,
  "bodyContains": "Dokumen Publik Saya"
}
```

---

## 4. Penulisan Patch Referensi (tests/reference.patch)

Patch dibuat dalam format standar Unified Diff (`diff -u`):

```diff
--- src/dokumen.php
+++ src/dokumen.php
@@ -14,3 +14,5 @@
-$query = "SELECT * FROM documents WHERE id = " . (int)$_GET['id'];
+$docId = (int)($_GET['id'] ?? 0);
+$userId = (int)($_SESSION['user_id'] ?? 0);
+$query = "SELECT * FROM documents WHERE id = $docId AND owner_id = $userId";
```

Batasan Patch:

- Hanya berkas yang terdaftar pada `codeAnalysis.files` yang boleh diubah.
- Ukuran diff maksimal 10 KB dan maksimal 100 baris diff.
- Tidak boleh mengandung upaya path traversal (`../`).

---

## 5. Validasi Melalui CLI

Sebelum mengajukan _pull request_, jalankan perintah validasi otomatis:

```bash
# Memvalidasi skema YAML, hint 3 tingkat, dan digest image
pnpm challenges:validate

# Memvalidasi runner patch dan spesifikasi uji otomatis
pnpm vitest run services/orchestrator/tests/patch-runner.test.ts
```

Jika seluruh tantangan berstatus `[LULUS]`, tantangan siap diintegrasikan ke platform RetazCTF.

---

## 6. Membuat Tantangan Lewat Panel Admin

Selain berkas `challenge.yaml`, admin dapat membuat dan menyunting tantangan teks dari panel admin. Aturan di bagian ini berlaku untuk panel itu.

### Teaser nav

Setiap tantangan memerlukan teaser satu kalimat (5 sampai 80 karakter) yang tampil di menu Tantangan. Teaser ditulis manual oleh admin dan tidak pernah diisi AI. Isinya memancing rasa ingin tahu tanpa membocorkan celah, solusi, atau flag.

### Tiga skenario AI

Penyusun AI mengusulkan tepat tiga skenario, dan sistem memberi satu rekomendasi berdasarkan data: tingkat keberhasilan historis pada kategori dan tingkat yang sama (minimal 5 peserta), atau, tanpa riwayat, skenario dengan langkah rantai paling sedikit. AI hanya mengusulkan; admin yang memilih dan menyunting. Tidak ada penerbitan otomatis. Panduan pembuat dan kerangka kode dari draf AI hanya terlihat oleh pembuat, ditandai "Tinjau sebelum publish", dan tidak pernah dijalankan.

### Pengaturan panel

| Pengaturan | Aturan |
| :--- | :--- |
| Kuota petunjuk | Batas petunjuk yang boleh dibuka tiap mahasiswa. Kosong berarti tanpa batas, 0 berarti tidak ada. Hanya berlaku untuk tantangan token kelas. Ditegakkan di server. |
| Editor petunjuk | `admin` (bawaan) atau `admin_dosen`. Dengan `admin_dosen`, dosen pengampu kelas pemilik tantangan boleh menulis ulang teks petunjuk setelah terbit. |
| Video simulasi | Hanya untuk tingkat Pemula atau Dasar dan bukan tantangan token kelas (mode ujian). Aturan dijaga di server, bukan hanya di formulir. Saat ini baru penanda di layar Pahami yang tersedia; sumber video dan pemutarnya belum dibuat. |
| Catat layar penuh | Mencatat keluar dari layar penuh pada tantangan token kelas untuk ditinjau dosen, dan menampilkan ajakan masuk layar penuh kepada mahasiswa. Tidak memaksa atau memblokir apa pun. |

### Status dan tinjauan

Tantangan berstatus draf, ditinjau, atau terbit. Admin menerbitkan tantangan biasa langsung. Tantangan yang sudah diberikan ke kelas (token kelas) hanya terbit dari status ditinjau lewat halaman Tinjauan, dan kuis dosen mengikuti butir 40: wajib ditinjau, dengan sakelar admin untuk mematikan kewajiban itu.

### Dosen belum memakai alur AI

Alur AI pembuat tantangan untuk dosen masih nonaktif (KEPUTUSAN butir 40). Dosen menulis kuis lewat formulir manual yang sama dengan formulir panel admin, tanpa draf AI untuk sementara.

