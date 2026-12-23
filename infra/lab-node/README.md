# Node lab (VM KVM di VPS platform)

Penyimpangan sementara dari dua node: KEPUTUSAN butir 44. Semua yang menyentuh Docker berada
di dalam VM `retaz-lab`; host platform tidak menjalankan Docker bilik.

## Susunan

| Bagian | Lokasi | Berkas |
|---|---|---|
| VM Debian 12 (2 vCPU, 2 GB, 12 GB), jaringan privat `lab-priv` 192.168.150.0/24 tanpa gateway | host | dibuat dengan `virt-install` (seed cloud-init sebagai disk virtio, bukan CD-ROM) |
| Firewall host: VM tidak boleh menjangkau host | host | `infra/firewall/block-labvm-to-host.sh`, `retaz-labvm-firewall.service` |
| Jendela internet sementara untuk memasang paket | host | `infra/firewall/labvm-temp-internet.sh on [menit]` (otomatis dicabut) |
| Docker, gVisor (`runsc`, repositori apt resmi), buildx | VM | `daemon.json` |
| Orchestrator, Lab Proxy, Kotak Serang Proxy (satu bundel esbuild) | VM | `retaz-orchestrator.service`, `provision-env.sh` |
| Firewall bilik ke VM | VM | `retaz-booth-firewall.service` memanggil `block-booth-to-host.sh` |
| Terowongan SSH host ke orchestrator (hanya port 4100, 4200, 4300) | host | `retaz-lab-tunnel.service` |

Orchestrator hanya mendengarkan di 127.0.0.1 dalam VM. Host menjangkaunya lewat terowongan yang
dibuka host sendiri, jadi VM tidak punya jalan masuk ke host sama sekali.

## Rahasia

`provision-env.sh` menyalin `ORCHESTRATOR_API_SECRET`, `LAB_PROXY_HMAC_SECRET`, dan
`TELEMETRY_HMAC_SECRET` dari `.env` platform ke `/etc/retaz/orchestrator.env` di VM (640,
`root:retaz-orch`). `FLAG_HMAC_SECRET` dibuat baru di VM dan tidak pernah ada di platform.
Tidak ada nilai rahasia yang dicetak.

## Verifikasi

- `verify-isolation.sh` (root di VM): menjalankan satu bilik, memeriksa runtime gVisor, rootfs baca-saja,
  capability, pids dan memori, lalu mencoba menjangkau gateway, internet, metadata, dan host dari dalam bilik.
  Memuat kontrol positif supaya probe yang rusak tidak terbaca sebagai aman.
- `scripts/smoke-bilik.mjs`: spawn, eksploitasi lewat Lab Proxy, cocokkan flag dengan hash, kill.
  Di VM ia membuka `LAB_PROXY_URL`; jalankan salinan yang mengarah ke `http://127.0.0.1:4200`
  selama domain publik belum ada.

## Menyambungkan ke publik (go-live)

Prasyarat: record A `lab.retaz.my.id` menjawab konsisten dari seluruh name server resmi. `kotak.retaz.my.id` opsional:
bila belum siap, `up` melewatinya dan bisa dijalankan lagi nanti untuk menambahkannya.
Di host platform, sebagai root, setelah `go-live.sh` dipasang sebagai `/usr/local/sbin/retaz-golive.sh`:

- `retaz-golive.sh up` memeriksa DNS (berhenti tanpa mengubah apa pun bila belum siap), menyalakan terowongan,
  mengisi `ORCHESTRATOR_URL`, `LAB_PROXY_DOMAIN`, dan `KOTAK_PROXY_DOMAIN` di `.env` platform, memasang blok Caddy,
  lalu menguji HTTPS. Bila ada langkah gagal, semuanya dikembalikan otomatis.
- `retaz-golive.sh down` mengembalikan keadaan sebelum `up`; `status` menampilkan keadaan sekarang.
- `deploy.sh` ikut membuat blok Caddy itu selama `LAB_PROXY_DOMAIN` dan `KOTAK_PROXY_DOMAIN` ada di `.env`,
  sehingga deploy berikutnya tidak menghapusnya.

## Sinkronisasi jam VM

VM tidak punya internet sehingga tidak bisa memakai NTP, dan `ptp_kvm` tidak didukung karena VPS sendiri mesin
virtual. Tanpa sinkronisasi jamnya bergeser sekitar 8,5 detik per hari; lewat 60 detik, orchestrator menolak semua
permintaan bilik ("Timestamp permintaan kedaluwarsa"). Host mendorong waktunya ke VM tiap 15 menit.

| Berkas | Dipasang di |
|---|---|
| `install-clock-sync.sh` | dijalankan di host sebagai root; memasang semua berkas di bawah |
| `retaz-clock-sync.sh`, `.service`, `.timer` | host |
| `retaz-set-clock.sh`, `retaz-clock.sudoers` | VM, untuk user `retaz-clock` |

Key SSH dibuat saat pemasangan dan tidak disimpan di repo. Di VM ia dikunci ke satu perintah dan alamat host.
Tidak ada notifikasi aktif: periksa `journalctl -u retaz-clock-sync` atau `systemctl --failed` di host.

## Belum selesai

- Record DNS `lab` (dan `kotak`) di Cloudflare; terakhir keduanya belum ada di zona.
- Menyalakan terowongan mengubah perilaku situs produksi; lakukan hanya lewat `retaz-golive.sh up`.
- Image Kotak Serang (desktop Kali), uji dengan akun mahasiswa, uji reboot host, pengukuran kapasitas di bawah beban.
