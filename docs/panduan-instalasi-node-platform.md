# Panduan Instalasi dan Deployment: Node Platform RetazCTF

Dokumen ini memandu pemasangan dan konfigurasi **Node Platform** RetazCTF dari nol pada peladen Linux Ubuntu 22.04 / 24.04 LTS.

---

## 1. Peran dan Batasan Node Platform

Node Platform bertanggung jawab melayani:

- Antarmuka web pengguna (mahasiswa, dosen, asisten, administrator SOC).
- Penyimpanan basis data relasional (MySQL / MariaDB).
- Manajemen siklus hidup kelas, token bergabung, dan persetujuan riset.
- Gateway Pemandu AI (penegakan kuota, filter topik, dan filter kebocoran flag).
- Reverse proxy dan WAF ModSecurity CRS mode aktif (_blocking_).

> **Prinsip Keamanan Mutlak:**  
> Node Platform **TIDAK PERNAH** menjalankan Docker atau menyentuh _socket_ kontainer. Komunikasi ke bilik lab hanya dilakukan lewat API sempit bertanda tangan HMAC ke Node Lab.

---

## 2. Prasyarat Perangkat Lunak

Jalankan pembaruan paket sistem operasi:

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y curl git unzip software-properties-common openssl
```

### A. Memasang PHP 8.4 dan Ekstensi

```bash
sudo add-apt-repository ppa:ondrej/php -y
sudo apt update
sudo apt install -y php8.4-fpm php8.4-cli php8.4-mysql php8.4-curl \
    php8.4-mbstring php8.4-xml php8.4-bcmath php8.4-tokenizer \
    php8.4-zip php8.4-intl
```

### B. Memasang Composer

```bash
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

### C. Memasang Node.js (v20 LTS) dan pnpm

```bash
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install -y nodejs
sudo npm install -g pnpm@9
```

### D. Memasang MariaDB Server

```bash
sudo apt install -y mariadb-server
sudo systemctl enable mariadb
sudo systemctl start mariadb

# Konfigurasi keamanan awal basis data
sudo mysql_secure_installation
```

Buat basis data dan akun pengguna khusus untuk RetazCTF:

```sql
CREATE DATABASE kancil CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'kancil_app'@'localhost' IDENTIFIED BY 'KATA_SANDI_ACAK_SANGAT_KUAT';
GRANT ALL PRIVILEGES ON kancil.* TO 'kancil_app'@'localhost';
FLUSH PRIVILEGES;
```

---

## 3. Pemasangan Aplikasi RetazCTF

### A. Klon Repositori dan Pasang Dependensi

```bash
cd /var/www
sudo git clone https://github.com/sevenpunk/kancil.git
sudo chown -R $USER:$USER /var/www/kancil
cd /var/www/kancil

# Pasang dependensi monorepo
pnpm install

# Pasang dependensi PHP Laravel
cd apps/web
composer install --no-dev --optimize-autoloader
cd ../..
```

### B. Konfigurasi Variabel Lingkungan (.env)

Salin berkas `.env.example`:

```bash
cp .env.example .env
```

Sesuaikan konfigurasi kunci pada `.env`:

```ini
APP_NAME=RetazCTF
APP_ENV=production
APP_KEY=base64:GENERATE_DENGAN_ARTISAN
APP_DEBUG=false
APP_URL=https://kancil.kampus.ac.id

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=kancil
DB_USERNAME=kancil_app
DB_PASSWORD=KATA_SANDI_ACAK_SANGAT_KUAT

# Komunikasi ke Node Lab Orchestrator
ORCHESTRATOR_URL=https://orchestrator.lab.kancil.kampus.ac.id
ORCHESTRATOR_API_SECRET=KUNCI_HMAC_RAHASIA_KOMUNIKASI_LAB_MINIMAL_32_KARAKTER

# FLAG_HMAC_SECRET TIDAK diisi di platform. Rahasia itu hanya ada di node lab
# (services/orchestrator/.env); platform hanya menyimpan hash flag.

# Konfigurasi Proxy Tepercaya (IP Reverse Proxy Caddy / Load Balancer)
TRUSTED_PROXIES=127.0.0.1,10.0.0.1

# AI Gateway
AI_PROVIDER=gemini
GEMINI_API_KEY=KUNCI_API_INSTITUSI_DARI_GOOGLE_AI_STUDIO
AI_DAILY_USER_MESSAGE_QUOTA=50
AI_GLOBAL_DAILY_BUDGET_TOKENS=500000
```

Hasilkan `APP_KEY`:

```bash
/usr/bin/php8.4 artisan key:generate
```

### C. Migrasi dan Optimasi Laravel

```bash
# Jalankan seluruh migrasi basis data
/usr/bin/php8.4 artisan migrate --force

# Sinkronisasi deskriptor tantangan
/usr/bin/php8.4 artisan kancil:validate-challenges

# Caching konfigurasi dan rute untuk performa produksi
/usr/bin/php8.4 artisan config:cache
/usr/bin/php8.4 artisan route:cache
/usr/bin/php8.4 artisan view:cache
```

Atur hak akses direktori storage dan bootstrap:

```bash
sudo chown -R www-data:www-data /var/www/kancil/apps/web/storage /var/www/kancil/apps/web/bootstrap/cache
sudo chmod -R 775 /var/www/kancil/apps/web/storage /var/www/kancil/apps/web/bootstrap/cache
```

---

## 4. Konfigurasi Reverse Proxy (Caddy) dan WAF ModSecurity CRS

Gunakan Caddy untuk mengelola sertifikat TLS otomatis:

```
# /etc/caddy/Caddyfile
kancil.kampus.ac.id {
    root * /var/www/kancil/apps/web/public
    encode zstd gzip

    # Header Keamanan
    header {
        Strict-Transport-Security "max-age=31536000; includeSubDomains"
        X-Content-Type-Options "nosniff"
        X-Frame-Options "SAMEORIGIN"
        Referrer-Policy "strict-origin-when-cross-origin"
        Permissions-Policy "camera=(), microphone=(), geolocation=()"
    }

    # Teruskan permintaan PHP ke PHP-FPM
    php_fastcgi unix//run/php/php8.4-fpm.sock
    file_server
}
```

Pastikan modul ModSecurity CRS (`infra/waf/portal-crs.conf`) dimuat pada tingkat reverse proxy untuk menyaring serangan injeksi umum ke portal.

---

## 5. Otomatisasi Jadwal (Cron Job)

Tambahkan entri cron untuk eksekusi Laravel scheduler dan backup harian terenkripsi:

```bash
sudo crontab -e
```

Isi dengan:

```cron
# Laravel Scheduler (pembersihan pesan AI kedaluwarsa, reset kuota harian, dan penghapusan hash IP sesi
# setelah 14 hari lewat kancil:prune-session-ips; tanpa entri ini hash IP tidak pernah dihapus)
* * * * * cd /var/www/kancil/apps/web && /usr/bin/php8.4 artisan schedule:run >> /dev/null 2>&1

# Pencadangan Basis Data Terenkripsi (Setiap Pukul 02:00 Pagi)
0 2 * * * cd /var/www/kancil && ./scripts/backup-db.sh >> /var/log/kancil-backup.log 2>&1
```
