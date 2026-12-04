# Walkthrough: Fase 8c - Manajemen Pengguna & Dosen

Implementasi pengelolaan siklus hidup akun pengguna dan dosen untuk Administrator Utama Kancil telah selesai dibangun, terintegrasi pada panel admin ber-sidebar, dan lulus 100% pengujian otomatis.

---

## 1. Apa yang Telah Dibuat

### A. Backend & Keamanan
1. **Controller Manajemen Pengguna (`AdminUserController.php`)**:
   - `index()`: Menampilkan metrik ringkasan (Total Akun, Mahasiswa, Dosen, Admin, Akun Aktif, Ditangguhkan/Diblokir), filter multi-kriteria (`q`, `role`, `status`), dan paginasi data.
   - `store()`: Penambahan akun manual dengan enkripsi kata sandi menggunakan `password_hash()` BCRYPT, pembuatan `correlation_id` UUID, serta derivasi nama samaran riset (`research_pseudonym`).
   - `importCsv()`: Impor akun massal dari berkas CSV dengan pemetaan cerdas kolom (`nama`/`full_name`, `email`/`surel`, `peran`/`role`, `kata_sandi`/`password`). Batas maksimum 500 baris per unggahan, sanitasi karakter, dan pembuatan kata sandi acak jika kosong.
   - `update()`: Pembaruan profil, nama lengkap, profesi, peran (`role`), dan tingkat kemahiran (`skill_level`).
   - `updateStatus()`: Perubahan status akun (`active`, `suspended`, `banned`). Jika akun dibekukan atau diblokir, seluruh sesi login aktif di tabel `sessions` langsung dicabut secara instan.
   - `resetPassword()`: Reset kata sandi sementara oleh administrator secara terkontrol.
2. **Pencegahan Kuncian Diri Sendiri (Self-Lockout Prevention)**:
   - Akun admin pemilik utama (`admin.soc@kampus.ac.id`) dilindungi secara ketat di tingkat controller: perannya tidak dapat diubah menjadi non-admin dan statusnya tidak dapat dibekukan atau diblokir.
3. **Pencatatan Audit Rantai Hash SHA-256 (`AdminAuditService`)**:
   - Setiap operasi mutasi (`create_user`, `bulk_import_users`, `update_user`, `update_user_status`, `reset_user_password`) dicatat ke tabel `admin_audit` dengan penghubung hash kriptografis yang diverifikasi integritasnya.
4. **Proteksi Akses Berlapis & Endpoint Cloaking**:
   - Rute `/admin/pengguna*` berada di bawah middleware `admin.owner`, `admin.totp`, `admin.short_session`, `admin.mode`, dan `admin.audit`. Tamu dan pengguna non-admin menerima respons 404 Not Found.

### B. Antarmuka Panel Admin (`admin-shell.blade.php` & `users/index.blade.php`)
1. **Tautan Navigasi Sidebar**:
   - Ditambahkan menu **Pengguna & Dosen** pada grup **Menu Utama** dengan ikon SVG monokrom, indikator aktif, dan breadcrumb topbar `MANAJEMEN PENGGUNA & DOSEN`.
2. **Tampilan Data & Modal Aksi**:
   - Kartu statistik ringkasan pengguna.
   - Bilah pencarian kata kunci dan filter peran/status.
   - Tabel responsif bertema gelap dengan penanda khusus badge emas untuk akun pemilik sistem.
   - Lima modal aksi interaktif tanpa dependensi eksternal: Modal Tambah Pengguna Baru, Modal Impor Massal CSV, Modal Edit Pengguna, Modal Ubah Status Akun, dan Modal Reset Kata Sandi.

---

## 2. Cara Menjalankan dan Menguji

### Langkah 1: Akses Portal Admin
1. Buka peramban ke alamat:
   ```text
   http://127.0.0.1:8001/<nilai ADMIN_LOGIN_PATH di .env>
   ```
2. Pada lingkungan lokal (`ALLOW_DEV_OAUTH_MOCK=true`), masukkan email pemilik sistem sesuai `ADMIN_OWNER_EMAIL` di `.env`. Tidak ada kata sandi admin; identitas berasal dari alur masuk Google atau simulasi lokal.
3. Masukkan kode TOTP 6 digit (pada lingkungan lokal kode ditampilkan di halaman MFA).
4. Klik menu **Pengguna & Dosen** pada bilah sisi kiri (atau navigasikan langsung ke `http://127.0.0.1:8001/admin/pengguna`).

### Langkah 2: Menguji Penambahan Akun Manual
1. Klik tombol **Tambah Pengguna Baru** di pojok kanan atas.
2. Isi formulir dengan nama, email, peran (misal: Dosen), dan kata sandi minimal 8 karakter.
3. Simpan dan periksa apakah akun langsung muncul pada tabel pengguna.

### Langkah 3: Menguji Impor Massal CSV
1. Klik tombol **Impor Massal CSV**.
2. Unggah berkas berformat CSV dengan baris contoh:
   ```csv
   nama,email,peran,kata_sandi
   Dr. Budi Santoso,budi.santoso@univ.ac.id,dosen,KancilPass2026!
   Siti Aminah,siti.aminah@mhs.ac.id,mahasiswa,KancilPass2026!
   ```
3. Klik **Mulai Impor Akun** dan periksa notifikasi jumlah akun yang berhasil diimpor.

### Langkah 4: Menguji Pencabutan Sesi Instan
1. Pada salah satu akun mahasiswa, klik ikon status.
2. Ubah status menjadi **Ditangguhkan** atau **Diblokir Permanen** dan sertakan alasan.
3. Seluruh sesi aktif pengguna tersebut di tabel `sessions` akan langsung terhapus sehingga pengguna langsung terlempar keluar dari platform.

---

## 3. Hasil Pengujian Otomatis

Seluruh pengujian otomatis dijalankan melalui PHPUnit dengan hasil lulus 100%:

```text
PASS  Tests\Feature\AdminUserManagementTest
✓ guest or regular user cannot access user management                  0.10s
✓ admin owner with totp can view user management page                  0.03s
✓ admin can filter and search users                                    0.05s
✓ admin can create new user with hashed password                       0.16s
✓ admin can bulk import users via csv                                  0.25s
✓ admin can update user profile and role                               0.05s
✓ admin can update user status and revoke active sessions              0.06s
✓ admin cannot demote or suspend owner admin                           0.04s
✓ admin can reset user temporary password                              0.15s
✓ user inputs are protected against stored xss                         0.04s
✓ user management actions are recorded in admin audit chain            0.06s

PASS (Semua 86 pengujian fitur sistem lulus tanpa galat)
Tests:    86 passed (520 assertions)
Duration: 7.26s
```

---

## 4. Hal yang Belum Diuji Melalui Browser Langsung
1. Tampilan pemisah halaman (pagination links) ketika data pengguna melebihi 20 entri pada peramban layar kecil (mobile viewport).
2. Perilaku unduh templat CSV contoh di peramban pengguna non-desktop.

