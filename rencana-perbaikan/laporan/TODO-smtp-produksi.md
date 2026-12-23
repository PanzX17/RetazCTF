# TODO: SMTP produksi belum diisi

Dicatat 18 Desember 2026. Penanggung jawab: pemilik proyek (dikerjakan sendiri, bukan oleh agent, karena menyangkut kredensial). Tenggat: **23 Desember 2026**, batas pendaftaran mahasiswa.

## Status saat ini

- Berkas `.env` di VPS (`/var/www/retazctf/.env`) belum memuat `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, dan `MAIL_PASSWORD`. Laravel lalu memakai bawaan smtp ke `127.0.0.1:2525`, dan tidak ada layanan yang mendengarkan di sana.
- Akibatnya pendaftaran mandiri dengan email dan kata sandi gagal. Pengguna menerima galat 503 `EMAIL_UNAVAILABLE` dengan pesan yang jelas, dan tidak ada akun yang terbuat (transaksi dibatalkan). Penanganan ini sudah live sejak commit `711fba8`.
- Tidak terdampak: masuk dengan Google (konfigurasi OAuth di produksi belum diverifikasi), akun dosen yang dibuat admin, dan impor CSV.

## Yang perlu dilakukan

1. Pilih penyedia SMTP dan buat kredensialnya.
2. Isi `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, dan `MAIL_ENCRYPTION` di `/var/www/retazctf/.env` pada VPS. Jangan memakai `config:cache` (deploy.sh sengaja tidak menjalankannya), dan jangan menaruh nilai itu di repositori.
3. Tambahkan rekaman SPF dan DKIM (dan sebaiknya DMARC) untuk `retaz.my.id` di DNS Cloudflare sesuai petunjuk penyedia, supaya email verifikasi tidak masuk spam.
4. Uji: daftar dengan alamat email nyata di `https://retaz.my.id`, pastikan email verifikasi tiba, dan tautannya mengaktifkan akun.

## Catatan

- Dengan konfigurasi kosong, setiap percobaan daftar kini menulis peringatan `Email verification could not be sent` di log Laravel (tanpa alamat atau tokennya). Itu tanda masalah ini masih ada.
- Item polish tampilan admin yang ditunda ada di `docs/bukti/unifikasi-tema-admin/README.md`.
