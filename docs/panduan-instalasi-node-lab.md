# Panduan Instalasi dan Konfigurasi: Node Lab RetazCTF

Dokumen ini memandu pemasangan dan penguatan keamanan (_hardening_) **Node Lab** RetazCTF pada peladen Ubuntu 22.04 / 24.04 LTS.

---

## 1. Peran dan Karakteristik Node Lab

Node Lab adalah peladen fisik atau VPS terisolasi yang bertugas:

- Menjalankan kontainer tantangan praktikum yang sengaja rentan.
- Menjalankan layanan `services/orchestrator` untuk mengelola bilik (_spawn, extend, kill, status_).
- Menjalankan runner verifikasi patch kode mahasiswa dalam sandbox _ephemeral_ tanpa jaringan.
- Menjalankan proxy bilik berotentikasi kepemilikan pada domain lab terpisah (`*.lab.kancil.kampus.ac.id`).

> **Prinsip Keamanan Mutlak:**  
> Node Lab **TIDAK MENYIMPAN STATE** basis data mahasiswa. Bilik sasaran bersifat _stateless_ dan dapat dibangun ulang dari deskriptor tantangan kapan saja. Seluruh rute _egress_ ke internet diblokir.

---

## 2. Pemasangan Docker Engine dan gVisor (runsc)

### A. Memasang Docker Engine

```bash
sudo apt update && sudo apt install -y ca-certificates curl gnupg
sudo install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg | sudo gpg --dearmor -o /etc/apt/keyrings/docker.gpg
sudo chmod a+r /etc/apt/keyrings/docker.gpg

echo \
  "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/ubuntu \
  $(. /etc/os-release && echo "$VERSION_CODENAME") stable" | \
  sudo tee /etc/apt/sources.list.d/docker.list > /dev/null

sudo apt update
sudo apt install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin
```

### B. Memasang gVisor (runsc)

gVisor menyediakan isolasi kernel virtual tingkat proses (_application kernel sandbox_) untuk mencegah eksploitasi kernel host:

```bash
(
  set -e
  ARCH=$(uname -m)
  URL=https://storage.googleapis.com/gvisor/releases/release/latest/${ARCH}
  wget ${URL}/runsc ${URL}/runsc.sha512
  sha512sum -c runsc.sha512
  rm -f runsc.sha512
  chmod a+rx runsc
  sudo mv runsc /usr/bin/
)
sudo /usr/bin/runsc install
```

### C. Konfigurasi Hardening Docker Daemon (/etc/docker/daemon.json)

Salin konfigurasi rekomendasi CIS Benchmark dari `infra/docker/daemon.json.example`:

```bash
sudo cp infra/docker/daemon.json.example /etc/docker/daemon.json
sudo systemctl daemon-reload
sudo systemctl restart docker
```

Pastikan runtime `runsc` terdaftar:

```bash
docker info | grep -i runsc
```

---

## 3. Konfigurasi Firewall Node Lab (Chain DOCKER-USER)

Terapkan aturan firewall ketat untuk menolak koneksi keluar dari bilik mahasiswa:

```bash
cd /opt/kancil
sudo ./infra/firewall/setup-firewall.sh
```

Aturan ini menegakkan:

1. Penolakan akses bilik ke seluruh internet publik (`egress DROP`).
2. Pemblokiran akses ke layanan metadata cloud `169.254.169.254/32`.
3. Pemblokiran akses ke gateway host `127.0.0.0/8` dan port manajemen.
4. Pemblokiran seluruh lalu lintas forward IPv6 dari interface bilik.
5. Penolakan koneksi baru dari bilik ke host node lab (`infra/firewall/block-booth-to-host.sh`, chain `INPUT`).

Setelah satu bilik berjalan, pastikan dengan `bash scripts/verify-booth-host-block.sh`.

Untuk mempertahankan aturan ini setelah reboot peladen, pasang paket `iptables-persistent`:

```bash
sudo apt install -y iptables-persistent
sudo netfilter-persistent save
```

---

## 4. Pemasangan dan Menjalankan Layanan Orchestrator

### A. Persiapan Direktori dan Dependensi

```bash
sudo mkdir -p /opt/kancil
sudo chown -R $USER:$USER /opt/kancil
git clone https://github.com/sevenpunk/kancil.git /opt/kancil
cd /opt/kancil

pnpm install
pnpm --filter @kancil/orchestrator build
```

### B. Konfigurasi Lingkungan Orchestrator

Buat berkas konfigurasi `/opt/kancil/services/orchestrator/.env`:

```ini
NODE_ENV=production
PORT=4100
ORCHESTRATOR_SECRET=KUNCI_HMAC_RAHASIA_KOMUNIKASI_LAB_MINIMAL_32_KARAKTER
LAB_DOMAIN=lab.kancil.kampus.ac.id
CHALLENGES_DIR=/opt/kancil/challenges

# Batas Sumber Daya Bilik
DEFAULT_MEMORY_MB=256
DEFAULT_CPU_CORES=0.5
DEFAULT_PIDS_LIMIT=64
MAX_CONCURRENT_INSTANCES=50
REAPER_INTERVAL_MS=30000
```

### C. Membuat Layanan Systemd (kancil-orchestrator.service)

Buat berkas unit systemd:

```ini
# /etc/systemd/system/kancil-orchestrator.service
[Unit]
Description=RetazCTF Lab Orchestrator and Reaper Service
After=network.target docker.service
Requires=docker.service

[Service]
Type=simple
User=root
WorkingDirectory=/opt/kancil/services/orchestrator
ExecStart=/usr/bin/node dist/server.js
Restart=always
RestartSec=5
EnvironmentFile=/opt/kancil/services/orchestrator/.env

# Hardening Systemd
ProtectSystem=full
ProtectHome=true
NoNewPrivileges=true

[Install]
WantedBy=multi-user.target
```

Aktifkan dan jalankan layanan:

```bash
sudo systemctl daemon-reload
sudo systemctl enable kancil-orchestrator
sudo systemctl start kancil-orchestrator
sudo systemctl status kancil-orchestrator
```

Periksa kesehatan orchestrator:

```bash
curl -s http://127.0.0.1:4100/health | jq .
```

Layanan akan membalas dengan status `{"status": "ok"}`.

## 5. Image Bilik dan Kotak Serang

```bash
pnpm lab:build                       # image semua tantangan dan image runner patch
bash scripts/build-kotak-serang.sh   # desktop Kali (sekitar 2,4 GB), butuh akses apt
pnpm lab:smoke                       # spawn, eksploitasi, dan cocokkan flag keenam bilik
```

Build Kotak Serang memakai `--network host` karena pada sebagian host jaringan bridge Docker tidak punya rute keluar. Ini hanya berlaku saat build; desktop yang berjalan tetap berada di jaringan internal biliknya.

Variabel Kotak Serang di `services/orchestrator/.env` (lihat `.env.example`): `KOTAK_PROXY_PORT`, `KOTAK_PROXY_URL`, `KOTAK_COOKIE_SECURE`, `KOTAK_IMAGE`, `KOTAK_MAX_ACTIVE`, `KOTAK_MEMORY_MB`, `KOTAK_IDLE_MINUTES`.

Di produksi, layani Kotak Serang di subdomain sendiri lewat Caddy (misalnya `kotak.<domain>`), dengan dukungan WebSocket, `KOTAK_PROXY_URL=https://kotak.<domain>`, dan `KOTAK_COOKIE_SECURE=1`. Kapasitas kira-kira 1 desktop per 2 GB RAM bebas: VPS 8 GB untuk sekitar 3 desktop, 16 GB untuk 6 sampai 7.

