# P6: rapikan dan operasional

Status: **DRAFT. Jangan dikerjakan** sampai pemilik mengaktifkannya. Branch: `chore/p6-rapi`. Laporan: `laporan/P6-LAPORAN.md`.

## Cakupan

- **T-33.** Migrasi indeks untuk `sessions.expires_at`, `lab_instances.expires_at`, `lab_instances.state`, `users.status`, `security_events.created_at`, `security_events.severity`, `ai_messages.created_at`; email disimpan huruf kecil dan dicari tanpa `LOWER()` pada kolom. Migrasi tidak diterapkan ke database pengembangan oleh Claude Code.
- **T-34.** `docker-compose.yml` disinkronkan ke MySQL/MariaDB (tanpa PostgreSQL dan Redis yang tidak dipakai); skrip backup sudah diperbaiki di P1.
- **T-36.** Landing: pasang halaman yang sudah dirapikan di `rencana-perbaikan/bahan/kancil-profil-rapi.html` ke `landing.blade.php` (membuang klaim `100%`, logo BSSN/CSIRT, tiga titik macOS, gradien dan blur; token warna sesuai `.agents/rules/desain.md`). Pecah bagian menjadi partial Blade, dan suntikkan data mitra dari `PageController` alih-alih memanggil service di template.
- **T-37.** Sinkronkan dokumen sesuai K5: perbarui tabel teknologi di `docs/Perancangan.md` (Laravel dan MySQL), `docs/alur-sistem-kancil.md` (rute admin, potongan 10/25/40, jumlah tes), dan cocokkan nomor keputusan Kotak Serang. Hapus berkas duplikat `perancangan.md` yang hanya beda huruf besar.
- **T-38.** Hapus kode mati peninggalan Next.js/React (`apps/web/src/`, `components/ui/`, `resources/js/components/` bila tidak dipakai) dan dependensi yang tidak terpakai di `package.json` (konfirmasi pemakaian dulu); jalankan Pint pada satu commit terpisah; injeksi berkas orchestrator mengikuti deskriptor; logout mengarah ke `/`; hapus baris ganda di `.gitignore`; pecah `ApiController`, `ChallengeScoringService`, dan `AuthService` per domain bila waktu mengizinkan (boleh ditunda).

## Selesai bila

Indeks ada; `docker-compose.yml` sesuai MySQL; landing bersih dari klaim yang tidak terverifikasi; dokumen sinkron dengan kode; Pint lulus.
