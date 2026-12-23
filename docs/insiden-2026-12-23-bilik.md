# Insiden 23 Desember 2026: bilik tidak bisa dijalankan

## Gejala

Laporan QA: tombol "Jalankan bilik" di semua tantangan yang dicoba (tiga) menjawab "Timestamp permintaan
kedaluwarsa atau selisih lebih dari 60 detik." Jam komputer penguji benar, jadi bukan masalah jam klien.

## Akar masalah 1: jam VM lab bergeser

- Platform menandatangani permintaan ke orchestrator dengan timestamp; orchestrator di VM `retaz-lab` menolak
  selisih lebih dari 60 detik. Satuan dan kodenya benar.
- Jam VM tertinggal sekitar 105 detik dari host. VM tidak punya internet, sehingga tidak tersinkron NTP sejak
  dinyalakan pada 11 Desember.
- `ptp_kvm` tidak bisa dipakai karena VPS sendiri mesin virtual KVM.

## Akar masalah 2: blok bilik hilang dari Caddyfile

- Setelah jam benar, spawn berhasil tetapi `https://lab.retaz.my.id` gagal TLS.
- Caddyfile di VPS tidak lagi memuat blok `lab.` dan `kotak.`. `go-live.sh` menambahkannya pada 11 Desember,
  tetapi `deploy.sh` yang ada di `main` belum membuat blok itu, sehingga deploy 17 Desember menimpanya.
- Sejak deploy itu alamat publik bilik tidak bisa dipakai. Masalah ini tertutup oleh galat timestamp.

## Perbaikan

1. Jam VM disetel dari host.
2. Dua blok dikembalikan ke Caddyfile (dengan cadangan dan `caddy validate`).
3. Perubahan `deploy.sh` dipublikasikan, supaya blok tidak hilang pada deploy berikutnya.
4. Timer di host menyetel jam VM tiap 15 menit (KEPUTUSAN butir 45; berkas di `infra/lab-node/`).

Verifikasi: bilik dibuka lewat alamat publik, lalu dijalankan dari tombol di peramban dengan akun uji mahasiswa.

## Pelajaran

- Sesudah setiap deploy, jalankan satu bilik; `/up` yang 200 tidak membuktikan bilik hidup.
- Perubahan infrastruktur yang sudah berjalan di server harus segera masuk ke skrip deploy yang dipublikasikan.
- Belum ada notifikasi bila sinkronisasi jam gagal.

## Belum diuji

Perilaku setelah host reboot (unit sudah `enabled`), dan `install-clock-sync.sh` pada server baru.
