# Konfigurasi WAF RetazCTF: ModSecurity & OWASP CRS

Dokumen ini memuat panduan implementasi Web Application Firewall (WAF) untuk platform RetazCTF sesuai prinsip arsitektur pada `docs/Perancangan.md` (bagian 7, 10, dan 11).

## 1. Arsitektur Dua Pintu

RetazCTF menerapkan pemisahan ketat antara lalu lintas portal web dan bilik laboratorium:

1. **Portal Web (`portal-crs.conf`)**:
   - Beroperasi dalam mode pemblokiran aktif (`SecRuleEngine On`).
   - Menerapkan OWASP Core Rule Set (CRS 4.x) dengan batas skor anomali ketat.
   - Melindungi endpoint otentikasi, manajemen kelas, dan pendaftaran dari SQL injection, XSS, scanner otomatis, dan remote code execution.

2. **Bilik Laboratorium (`lab-detection-only.conf`)**:
   - Beroperasi dalam mode telemetri (`SecRuleEngine DetectionOnly`).
   - Mahasiswa memang sedang belajar mengeksploitasi celah di dalam bilik, sehingga serangan tidak boleh diblokir oleh WAF.
   - Deteksi dicatat ke log telemetri dan dialirkan ke Dashboard SOC untuk analisis pembelajaran.

## 2. Penyetelan False Positive (`tuning-rules.conf`)

Sebagai laboratorium keamanan siber, platform sah RetazCTF memproses data yang sering kali memicu rule WAF standar:

- **Analisis Kode (`POST /api/challenges/*/analysis/submit`)**: Mahasiswa mengirimkan patch diff atau penjelasan yang memuat tag skrip, sintaks SQL, atau karakter escape. Aturan `tuning-rules.conf` mengecualikan rule XSS dan SQLi khusus pada parameter `patch_diff` dan `explanation`.
- **Pengiriman Flag (`POST /api/challenges/*/submit-flag`)**: Format flag `KCL{...}` dikecualikan dari batas karakter ketat.
- **Pemandu AI & Ruang Tanya**: Permintaan prompt yang menanyakan konsep keamanan siber diloloskan oleh WAF karena telah difilter oleh Topic Classifier di lapisan Gateway AI RetazCTF.

## 3. Pemasangan di Node Ingress

Untuk Nginx / Caddy dengan modul ModSecurity:

```bash
# Salin konfigurasi ke folder konfigurasi web server
cp infra/waf/portal-crs.conf /etc/modsecurity/portal-crs.conf
cp infra/waf/tuning-rules.conf /etc/modsecurity/tuning-rules.conf
cp infra/waf/lab-detection-only.conf /etc/modsecurity/lab-detection-only.conf

# Uji konfigurasi sebelum reload
nginx -t
systemctl reload nginx
```
