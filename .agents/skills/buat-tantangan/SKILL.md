---
name: buat-tantangan
description: Panduan pembuatan dan validasi berkas tantangan Kancil berbasis YAML di folder database/challenges/
---

# Panduan Pembuatan Tantangan Kancil (YAML)

Setiap tantangan di Kancil disimpan sebagai berkas YAML di direktori `database/challenges/<id-tantangan>.yaml`. Format ini memuat metadata pedagogis, Kartu Serangan (5 slot), urutan animasi pemahaman, cerita, daftar tugas, dan petunjuk bertingkat.

## Struktur Skema YAML

```yaml
id: 01-sqli-auth-bypass
versi: 1
tingkat: 1 # 0: Pemula, 1: Dasar, 2: Menengah, 3: Mahir, 4: Ahli
kategori: "A03:2021" # OWASP Top 10 kategori
perkiraan_menit: 20
bilik:
  template: sqli-login # Template image kontainer terisolasi
  umur_menit: 60
  kotak_serang: false # Apakah membutuhkan Kali/terminal peramban

kartu_serangan:
  target: Formulir login otentikasi portal
  celah: Penggabungan string mentah pada kueri SQL tanpa prepared statement
  cara_kerja: Penyerang menyisipkan karakter petik tunggal dan klausa OR 1=1 untuk memanipulasi logika autentikasi
  keuntungan:
    motif: [akses, data]
    uraian: Masuk ke akun administrator tanpa mengetahui kata sandi asli
  pertahanan: Menggunakan parameter kueri (Prepared Statements) dan validasi input ketat

animasi:
  pelaku: [pengguna, aplikasi, basis_data]
  langkah:
    - { dari: pengguna, ke: aplikasi, teks: Pengguna mengirimkan input berbahaya pada kolom kata sandi. }
    - { dari: aplikasi, ke: basis_data, teks: Aplikasi menyusun kueri mentah dengan string masukan pengguna. }
    - { dari: basis_data, ke: aplikasi, teks: Kueri menghasilkan nilai TRUE sehingga otentikasi berhasil dibobol. }

cerita: >
  Sebuah portal inventaris kampus baru saja diluncurkan. Anda diminta menguji apakah sistem
  otentikasinya aman dari manipulasi input SQL oleh pihak yang tidak bertanggung jawab.

tugas:
  - id: t1
    pertanyaan: Karakter apa yang digunakan penyerang untuk memutus sintaks string SQL asli?
    jenis: teks
    poin: 30
    petunjuk:
      - { isi: Perhatikan karakter penutup literal string di SQL standar., potongan: 10 }
      - { isi: Karakter petik tunggal kerap memicu galat sintaks jika tidak di-escape., potongan: 25 }
      - { isi: Masukkan simbol petik tunggal (')., potongan: 40 }
  - id: t2
    pertanyaan: Dapatkan flag rahasia yang tersimpan di dalam sesi admin setelah berhasil login bypass.
    jenis: flag
    poin: 70
    petunjuk:
      - { isi: Bagaimana cara membuat kondisi boolean WHERE selalu bernilai benar?, potongan: 10 }
      - { isi: Gunakan klausa OR diikuti pernyataan yang selalu benar seperti 1=1., potongan: 25 }
      - { isi: Masukkan ' OR 1=1 -- pada kolom kata sandi atau username., potongan: 40 }

rubrik: [konsep, dampak, mitigasi]
```

## Aturan Validasi Tantangan
1. **ID Unik**: Huruf kecil, angka, dan tanda hubung (kebab-case).
2. **Kartu Serangan 5 Slot Wajib**: Target, celah, cara kerja, keuntungan (motif + uraian), pertahanan.
3. **Animasi**: Minimal 3 langkah berurutan dengan pelaku terdefinisi.
4. **Tugas & Tangga Petunjuk**:
   - Tepat 3 petunjuk per tugas.
   - Potongan default bertingkat: 10%, 25%, 40% (mode skor tertinggi $S = P \times (1 - d_{hint}) + A$).
   - Petunjuk tingkat $N$ dilarang membocorkan isi petunjuk tingkat $N+1$.
5. **Keamanan Konten**:
   - Flag, jawaban tugas, atau kredensial rahasia TIDAK BOLEH muncul di cerita, deskripsi modul, Petunjuk 1, atau Petunjuk 2.
   - Kalimat penjelasan diusahakan ringkas dan mudah dibaca (maksimal 25 kata per kalimat).

