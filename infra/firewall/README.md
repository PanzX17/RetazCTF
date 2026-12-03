# Panduan Konfigurasi Firewall Node Lab RetazCTF

Dokumen ini menjelaskan konfigurasi firewall pada **Node Lab** menggunakan rantai (_chain_) `DOCKER-USER` di Linux `iptables` dan `ip6tables` sesuai [docs/Perancangan.md](file:///home/sevenpunk/Documents/Kuliah/Project Akhir/docs/Perancangan.md) Bagian 7, 8, dan 11.

---

## 1. Mengapa Menggunakan Chain `DOCKER-USER`?

Docker secara otomatis memanipulasi tabel filter iptables untuk meneruskan paket ke kontainer. Aturan yang dimasukkan ke chain `FORWARD` biasa sering kali terlewati atau tertimpa oleh Docker. Docker secara resmi menyediakan chain khusus bernama `DOCKER-USER` yang dievaluasi **sebelum** aturan internal Docker dijalankan.

Dengan menaruh aturan filter di `DOCKER-USER`:

1. Aturan penyaringan paket dievaluasi pada setiap paket yang masuk atau keluar dari antarmuka kontainer.
2. Aturan tidak akan terhapus saat Docker daemon dimulai ulang (_restart_).

---

## 2. Rincian Aturan Keamanan

| No  | Aturan                                               | Tujuan                                                                                                            |
| --- | ---------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| 1   | `ESTABLISHED,RELATED -j ACCEPT`                      | Mengizinkan paket balasan untuk permintaan yang sah dari luar (misal dari proxy bilik).                           |
| 2   | `DROP 169.254.169.254/32` & `169.254.0.0/16`         | Menolak upaya pencurian kredensial instance / metadata cloud provider (AWS, GCP, Azure, OpenStack, DigitalOcean). |
| 3   | `DROP 127.0.0.0/8`                                   | Menolak upaya penyerangan loopback host dari dalam bilik.                                                         |
| 4   | `DROP 10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16` | Mencegah gerakan lateral (_lateral movement_) ke server kampus atau layanan lokal host (seperti MySQL, SSH).      |
| 5   | `DROP -i br-+ ! -o br-+`                             | Menolak seluruh paket keluar (_egress deny_) ke internet publik dari antarmuka bridge bilik.                      |
| 6   | `ip6tables DOCKER-USER -j DROP`                      | Menolak seluruh forward IPv6 keluar untuk mencegah jalan pintas bypassing via IPv6.                               |

---

## 3. Cara Memasang dan Menguji

### Langkah 1: Eksekusi Skrip Firewall

Jalankan skrip instalasi dengan hak akses _root_:

```bash
sudo bash infra/firewall/setup-firewall.sh
```

### Langkah 2: Verifikasi Aturan yang Aktif

Periksa apakah seluruh aturan telah terpasang dengan benar:

```bash
sudo iptables -L DOCKER-USER -v -n
sudo ip6tables -L DOCKER-USER -v -n
```

Contoh keluaran yang diharapkan:

```text
Chain DOCKER-USER (1 references)
 pkts bytes target     prot opt in     out     source               destination
    0     0 ACCEPT     all  --  *      *       0.0.0.0/0            0.0.0.0/0            ctstate RELATED,ESTABLISHED
    0     0 DROP       all  --  *      *       0.0.0.0/0            169.254.169.254
    0     0 DROP       all  --  *      *       0.0.0.0/0            169.254.0.0/16
    0     0 DROP       all  --  *      *       0.0.0.0/0            127.0.0.0/8
    0     0 DROP       all  --  *      *       0.0.0.0/0            10.0.0.0/8           ctstate NEW
    0     0 DROP       all  --  *      *       0.0.0.0/0            172.16.0.0/12        ctstate NEW
    0     0 DROP       all  --  *      *       0.0.0.0/0            192.168.0.0/16       ctstate NEW
    0     0 DROP       all  --  br-+   !br-+   0.0.0.0/0            0.0.0.0/0
```

---

## 4. Persistensi Setelah Reboot Sistem

Agar aturan tidak hilang ketika server node lab di-boot ulang:

### Pada Ubuntu / Debian:

```bash
sudo apt-get install -y iptables-persistent netfilter-persistent
sudo netfilter-persistent save
```

### Pada RHEL / Rocky Linux / AlmaLinux:

```bash
sudo dnf install -y iptables-services
sudo iptables-save | sudo tee /etc/sysconfig/iptables
sudo ip6tables-save | sudo tee /etc/sysconfig/ip6tables
sudo systemctl enable iptables ip6tables
```

---

## 5. Menutup Akses Bilik ke Host

Chain `DOCKER-USER` hanya menyaring lalu lintas terusan. Koneksi dari bilik ke alamat host sendiri (gateway jaringan bilik) masuk lewat chain `INPUT`. Karena itu orchestrator memberi nama antarmuka jaringan bilik berawalan `kz`, dan skrip berikut menolak koneksi baru dari antarmuka tersebut. Paket balasan tetap diterima agar Lab Proxy bekerja.

```bash
sudo bash infra/firewall/block-booth-to-host.sh apply    # pasang (juga dipanggil setup-firewall.sh)
sudo bash infra/firewall/block-booth-to-host.sh status   # lihat aturan
sudo bash infra/firewall/block-booth-to-host.sh remove   # lepas
```

Skrip ini hanya menyentuh chain `RETAZ-BOOTH-IN`, sehingga aman juga untuk mesin pengembangan. Orchestrator harus versi yang menamai antarmuka `kz*`.

Verifikasi: jalankan satu bilik, lalu `bash scripts/verify-booth-host-block.sh`. Setiap baris harus `AMAN`.

Aturan hilang setelah reboot. Simpan seperti pada bagian 4, atau terapkan ulang. Setelah `ufw reload`, periksa kembali dengan `status`.
