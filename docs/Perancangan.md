# RetazCTF: Dokumen Perancangan Sistem

Nov 1, 2026 · @irfan

## 1. Ringkasan dan nama

**RetazCTF** adalah laboratorium virtual keamanan siber berbahasa Indonesia untuk mahasiswa. Mahasiswa menyerang aplikasi rentan yang terisolasi, dipandu mentor AI yang hanya memberi petunjuk bertahap, lalu memperbaiki kodenya dan membuktikan perbaikan itu lolos uji otomatis. Dokumen ini menggabungkan rancangan awal "Celah.ai" dengan hasil dua putaran review: kritik arsitektur dan saran sebelum perancangan.

Slogan yang disarankan: *cerdik menyerang, cermat bertahan.*

### Mengapa "RetazCTF"

- **Dikenal semua orang.** Tokoh dongeng yang tidak perlu dijelaskan, dua suku kata, dan mudah diucapkan lidah Indonesia dari Sabang sampai Merauke.
- **Maknanya sejalan dengan tujuan belajar.** RetazCTF menang karena akal, bukan kekuatan. Itu sikap yang ingin diajarkan: memahami cara sistem bekerja, bukan menghafal alat.
- **Tidak norak.** Tanpa kata "cyber", "hack", atau akhiran ".ai", sehingga cocok dipakai di lingkungan akademik dan tidak terbaca seperti produk generik.
- **Nama lama tetap hidup.** "Celah" menjadi istilah antarmuka: setiap tantangan adalah celah yang harus ditemukan, lalu ditutup.

### Alternatif yang dipertimbangkan

| Nama | Makna | Kelebihan | Catatan |
| --- | --- | --- | --- |
| RetazCTF | Hewan cerdik dalam dongeng | Akrab, dua suku kata, mudah dieja | Kata umum, jadi butuh pembeda visual |
| Siasat | Strategi, akal | Serius dan akademik, mudah dieja | Lebih abstrak, kurang mudah divisualkan |
| Telisik | Menyelidiki dengan teliti | Pas untuk analisis dan forensik | Kurang akrab diucapkan sehari-hari |
| Celah | Kerentanan | Langsung ke inti | Kata biasa, sulit dicari di mesin pencari |

### Uji nama sebelum dikunci

1. **Tes telepon.** Ucapkan nama itu ke lima orang tanpa mengeja, lalu minta mereka menuliskannya. Semua harus benar.
2. **Cek ketersediaan resmi.** Periksa merek di pangkalan data DJKI, domain (.id, .my.id, atau .ac.id), dan nama organisasi di GitHub. Pencarian cepat saya tidak menemukan platform CTF atau keamanan bernama RetazCTF, tetapi itu bukan pengganti pemeriksaan resmi.
3. **Cek konotasi lokal.** Tanyakan ke teman dari beberapa daerah apakah ada arti lain yang mengganggu.

### Istilah antarmuka

Istilah ini dipakai konsisten di seluruh antarmuka dan dokumen.

| Rancangan awal | Istilah di RetazCTF | Alasan |
| --- | --- | --- |
| Soal, challenge | Tantangan | Natural dalam bahasa Indonesia |
| Instance lab | Bilik | Ruang kerja pribadi yang bisa dibuka dan ditutup |
| Mentor AI | Pemandu | Menekankan peran mengarahkan, bukan menjawab |
| Lapak AI | Ruang Tanya | "Lapak" berkonotasi berdagang |
| Noob sampai Elite | Pemula, Dasar, Menengah, Mahir, Ahli | "Noob" bisa terasa merendahkan pemula |
| Kerentanan | Celah | Mempertahankan nama lama |

## 2. Masalah, kontribusi, dan ruang lingkup

Skripsi ini sebaiknya bukan "membangun platform lengkap", melainkan menguji satu gagasan: **mentor AI bertingkat plus verifikasi patch membuat latihan CTF lebih efektif untuk pemula**, di atas sandbox yang aman dan murah untuk kampus.

### Rumusan masalah (usulan)

1. Bagaimana merancang lingkungan laboratorium keamanan siber yang terisolasi, aman, dan terjangkau untuk kampus?
2. Bagaimana pengaruh pemandu AI berpetunjuk bertingkat terhadap ketuntasan tantangan dan waktu penyelesaian dibanding latihan tanpa pemandu?
3. Apakah siklus serang, analisis kode, dan verifikasi patch meningkatkan pemahaman pemrograman aman?

### Kontribusi

- **Utama:** pemandu AI dengan hint ladder yang dikurasi server, dan verifikasi patch otomatis sebagai penutup siklus belajar.
- **Pendukung:** arsitektur sandbox berlapis untuk cyber range kampus, lengkap dengan bukti uji isolasi.

Jika pembimbing meminta satu kontribusi saja, pertahankan yang utama dan turunkan sandbox menjadi bagian perancangan.

### Hipotesis

- **H1:** kelompok dengan Pemandu memiliki skor post-test lebih tinggi daripada kelompok kontrol.
- **H2:** kelompok dengan Pemandu menyelesaikan lebih banyak tantangan dalam waktu yang sama.
- **H3:** mahasiswa yang menyelesaikan verifikasi patch menjawab soal pemrograman aman lebih baik daripada yang hanya mendapat flag.

Semua hipotesis diuji pada bab evaluasi (bagian 14), bukan diasumsikan benar.

### Ruang lingkup

| Kategori | Isi |
| --- | --- |
| **MVP, wajib ada saat sidang** | Tingkat 0 dengan placement quiz; 6 tantangan dengan bilik (keputusan K4 = A; 8 sampai 12 menjadi target pengembangan lanjutan); flag dinamis; bilik terisolasi di node lab terpisah; orchestrator dengan state machine; Pemandu dengan hint ladder memakai key institusi; Analisis Kode dengan verifikasi patch untuk 4 sampai 6 tantangan; leaderboard per kelas; dashboard dosen dasar; throttle dan ban akun di portal; consent riset; backup terenkripsi |
| **Opsional, jika waktu cukup** | Ruang Tanya penuh; BYOK versi sederhana; dashboard SOC lengkap; lencana penguasaan; writeup resmi |
| **Future work** | Subscription Sync; terminal web atau attacker box; auto-ban lanjutan; lab jaringan multi-host; SSO kampus |

Batas ini dikunci sebagai *scope freeze*. Fitur di luar kolom MVP tidak boleh menggeser waktu evaluasi.

## 3. Pengguna, peran, dan alur UX

Alur dirancang agar pemula tidak buntu di tantangan pertama dan mahasiswa berpengalaman tidak dipaksa mengulang dasar.

### Peran

| Peran | Tugas utama | Batas akses |
| --- | --- | --- |
| Mahasiswa | Mengerjakan tantangan, bertanya ke Pemandu, mengirim patch | Hanya bilik dan data miliknya |
| Dosen | Membuat kelas, memantau progres, membuka atau menutup tantangan | Data kelasnya; riwayat chat Pemandu hanya jika diberitahukan sejak awal |
| Asisten | Menyusun dan meninjau tantangan | Tidak melihat data pribadi mahasiswa |
| Admin | Operasional, SOC, backup | Lewat VPN atau IP allowlist dengan MFA |

### Alur utama mahasiswa

1. **Daftar lewat token kelas** dari dosen, memakai email kampus. Ini mencegah akun massal.
2. **Setujui Aturan Main** (dua arah) dan, secara terpisah, consent penggunaan data untuk penelitian.
3. **Tes penempatan** singkat, satu pertanyaan per layar. Hasilnya berupa saran tingkat awal (0 sampai 3), dan mahasiswa memilih sendiri tingkat yang sama, lebih rendah, atau satu di atas saran (`KEPUTUSAN.md` butir 42).
4. **Tingkat 0 (Pengenalan)** dengan layar terbagi: kiri Pemandu dan misi, kanan bilik. Isinya melatih cara berpikir (amati, buat dugaan, uji), dengan pola contoh lengkap, lalu contoh sebagian, lalu mandiri.
5. **Tantangan:** buka bilik, kerjakan, minta petunjuk bertingkat bila buntu, kirim flag.
6. **Analisis Kode** setelah flag benar: tunjuk baris rentan atau kirim patch, dan sistem menguji bahwa serangan gagal sementara aplikasi tetap berfungsi.
7. **Hasil:** skor, kemajuan tingkat, dan writeup resmi yang terbuka setelah tantangan selesai.

### Keputusan UX penting

- **Tingkat awal dipilih mahasiswa** dalam batas saran tes penempatan: sama, lebih rendah, atau satu tingkat di atasnya. Tantangan di tingkat lain tetap bisa dibuka dari katalog.
- **Bilik bisa dibuka di tab sendiri.** Layar terbagi dengan iFrame bermasalah di cookie lintas situs dan di ponsel. Di layar sempit, tampilkan satu panel dengan penukar.
- **Kontrol bilik terlihat:** sisa waktu, perpanjang (dengan batas), reset, dan estimasi waktu spawn.
- **Hint ladder tiga tingkat:** konsep, arah, langkah. Tiap tingkat mengurangi sedikit poin, dan nilainya ditetapkan server.
- **Jalur prasyarat:** mini-modul HTTP, dasar Linux, dan dasar SQL yang tertaut ke tantangan. Pemandu menunjuk ke modul itu saat mahasiswa kekurangan bekal.
- **Leaderboard per kelas**, dengan opsi menyembunyikannya, ditambah progres pribadi.
- **Semua teks antarmuka berbahasa Indonesia** dengan nada wajar, tanpa seruan berlebihan.

## 4. Tantangan, flag dinamis, dan Analisis Kode

Setiap tantangan adalah paket deskriptor yang bisa diuji otomatis, sehingga kualitas soal tidak bergantung pada ketelitian manual.

### Deskriptor tantangan

Satu tantangan = satu folder berisi: metadata (judul, kategori OWASP, tingkat, tujuan belajar yang dipetakan ke CPL), image dengan digest terkunci, batas sumber daya, tipe flag, tiga teks hint, kode sumber untuk Analisis Kode, uji eksploit dan uji fungsional untuk verifikasi patch, solusi referensi, modul prasyarat, dan writeup. Tantangan dibuat sendiri oleh tim, bukan memakai image publik yang tidak dikenal.

Uji otomatis di pipeline: solusi referensi harus berhasil, flag harus valid, tidak ada jalur tak sengaja, dan patch referensi harus lolos kedua rangkaian uji.

### Flag dinamis

- Orchestrator membangkitkan flag per pengguna per bilik dengan HMAC atas rahasia server, `user_id`, `challenge_id`, dan `instance_id`, lalu menyuntikkannya ke bilik saat spawn.
- Platform hanya menyimpan hash flag dan membandingkannya dengan waktu konstan. Rahasia server tidak pernah masuk ke bilik atau konteks AI.
- Flag milik teman tidak valid. Pengiriman flag milik orang lain dicatat sebagai sinyal tinjauan.
- Batas kirim flag: 5 kali per menit per pengguna per tantangan, dengan penundaan bertahap sesudahnya.

### Analisis Kode dan verifikasi patch

Ini fitur pembeda utama RetazCTF.

1. Setelah flag benar, editor menampilkan file rentan.
2. Mahasiswa memilih salah satu: menunjuk baris rentan beserta penjelasan, atau mengirim patch (diff).
3. Runner terisolasi membangun versi yang di-patch: tanpa jaringan, dengan batas waktu dan sumber daya.
4. Dua rangkaian uji berjalan: **uji eksploit harus gagal** dan **uji fungsional harus lulus**.
5. Hasilnya lulus atau tidak, disertai umpan balik, dan poin tambahan jika lulus.

Patch mahasiswa adalah kode tak tepercaya. Runner patch wajib memakai sandbox yang sama kuatnya dengan bilik, dan berjalan di node lab, bukan di node platform.

### Tantangan MVP (usulan 10 + Tingkat 0)

Pemetaan memakai OWASP Top 10 edisi 2021. Sesuaikan jika prodi Anda memakai edisi yang lebih baru.

| # | Tantangan (nama kerja) | Kategori OWASP | Tingkat | Perbaikan yang diverifikasi |
| --- | --- | --- | --- | --- |
| 0 | Pengenalan: membaca halaman dan mengamati respons | n/a | Pengenalan | n/a |
| 1 | Berkas cadangan terlupa | A05 Security Misconfiguration | Dasar | Hapus berkas dan batasi akses |
| 2 | Pencarian yang memantulkan masukan | A03 Injection (XSS) | Dasar | Encoding keluaran |
| 3 | Dokumen milik orang lain | A01 Broken Access Control (IDOR) | Dasar | Cek kepemilikan di server |
| 4 | Masuk tanpa kata sandi | A03 Injection (SQL) | Menengah | Query berparameter |
| 5 | Sesi yang bisa ditebak | A07 Authentication Failures | Menengah | Token acak kuat |
| 6 | Berkas di luar folder | A01 Broken Access Control (path traversal) | Menengah | Normalisasi dan batasi path |
| 7 | Kata sandi tersimpan lemah | A02 Cryptographic Failures | Menengah | Hash kata sandi yang layak |
| 8 | Komentar yang tersimpan | A03 Injection (XSS tersimpan) | Mahir | Sanitasi dan encoding |
| 9 | Fitur ping di panel | A03 Injection (perintah OS) | Mahir | Hindari shell, validasi masukan |
| 10 | Ubah email tanpa sepengetahuan | A01 Broken Access Control (CSRF) | Mahir | Token CSRF dan SameSite |

Verifikasi patch diprioritaskan pada 4 sampai 6 tantangan yang paling mudah diuji otomatis (misalnya 2, 3, 4, 7).

## 5. Pemandu AI dan tingkat akses

Pemandu bukan chatbot bebas. Ia penyampai petunjuk yang dikurasi server, dibungkus gateway yang menegakkan topik, anggaran, dan privasi.

### Dua tempat Pemandu hadir

- **Panel di tantangan:** mode terarah. Konteksnya hanya deskripsi tantangan dan hint yang tingkatnya sudah dibuka mahasiswa.
- **Ruang Tanya** (pengganti Lapak AI): halaman chat penuh untuk topik TI dan keamanan siber. Berstatus opsional di MVP.

### Gateway dan guardrail berlapis

System prompt yang ketat hanyalah permintaan sopan dan bisa dijebol. Batas keamanannya harus dipasang di luar model:

1. **Klasifier topik** murah di depan, menolak yang di luar TI dan keamanan siber.
2. **Konteks bersih:** flag, solusi, dan rahasia server tidak pernah masuk ke konteks AI. Pemandu hanya menyampaikan hint tingkat yang sudah dibuka.
3. **Konten bilik sebagai data tak tepercaya.** Halaman target bisa memuat instruksi jahat (prompt injection), jadi tidak boleh diperlakukan sebagai perintah.
4. **Filter keluaran** di belakang model.
5. **Kebijakan dual-use** di Ruang Tanya: konsep dan pertahanan boleh; langkah operasional terhadap pihak ketiga tidak. Semua dicatat, dan Terms of Use merujuk UU ITE Pasal 30 dan 32.
6. **Anggaran:** kuota per pengguna per hari, anggaran global dengan *circuit breaker*, dan model cadangan saat model utama kena limit.
7. **Gateway netral penyedia:** model bisa diganti tanpa mengubah aplikasi.

### Tingkat akses (definisi baru: siapa yang menanggung biaya)

| Tingkat | Penanggung biaya | Status |
| --- | --- | --- |
| Institusi (bawaan) | Kampus atau proyek penelitian, dengan kuota per pengguna; model ringan | MVP |
| BYOK | Mahasiswa dengan key API sendiri | Opsional |
| Subscription Sync | Ditunda | Future work |

Subscription Sync ditunda karena langganan AI konsumen atau Workspace setahu saya bukan hak akses API, dan menyiasatinya dengan token sesi berisiko melanggar ketentuan layanan. Verifikasi ke dokumentasi dan ToS terbaru penyedia sebelum dipertimbangkan lagi. Login Google dipakai untuk identitas dan verifikasi domain kampus, bukan untuk kuota AI.

### Keamanan BYOK (jika dibangun)

- Simpan key dengan envelope encryption, dengan kunci terpisah dari database. Tidak pernah dikirim balik ke frontend (tampilkan 4 digit terakhir).
- Bersihkan (scrub) log aplikasi dan audit log WAF dari body request yang memuat key.
- Beri rate limit pada endpoint validasi key supaya platform tidak menjadi oracle penguji key curian.
- Tidak ada base URL kustom, atau gunakan allowlist, untuk mencegah SSRF.
- Key diproses hanya di lapisan proxy server dan tidak pernah masuk konteks model.
- Sarankan key dengan batas anggaran dan beri peringatan jelas tentang risiko tagihan.
- Sediakan persetujuan eksplisit, hak hapus, dan retensi sesuai UU PDP.

## 6. Penilaian, gamifikasi, dan anti-curang

Skor ditetapkan server dengan rumus yang transparan, dan anti-curang bertumpu pada flag dinamis serta sinyal perilaku yang ditinjau manusia, bukan sanksi otomatis.

### Rumus skor (nilai awal, dikalibrasi saat uji coba)

```latex
S = P \times (1 - d_{hint}) + A
```

- `P` = poin dasar tantangan sesuai tingkat.
- `d_hint` = potongan menurut hint tertinggi yang dibuka: 0% (tanpa hint), 10% (konsep), 25% (arah), 40% (langkah).
- `A` = poin Analisis Kode, 50% dari `P`, hanya jika verifikasi patch lulus.
- Di mode kelas poin tetap, supaya yang mulai belakangan tidak dirugikan. *Decay* poin ala CTFd hanya aktif di mode kompetisi.
- Bonus First Blood bernilai kecil, diukur dari waktu bilik aktif sampai flag benar (bukan jam dinding), dan tidak memengaruhi nilai akademik.

### Gamifikasi

- **Tingkat** (Pemula sampai Ahli) naik berdasarkan kompetensi yang dikuasai, bukan poin mentah.
- **Lencana penguasaan** per topik, misalnya "Injeksi: tuntas" yang hanya diberikan bila patch lulus uji.
- **Leaderboard per kelas** bersifat opsional dan bisa disembunyikan. Progres pribadi selalu terlihat.

### Pencegahan curang

| Risiko | Kontrol |
| --- | --- |
| Berbagi flag | Flag dinamis per pengguna per bilik; pengiriman flag orang lain dicatat |
| Brute force flag | Batas kirim dan penundaan bertahap |
| Banyak akun | Token kelas dan email kampus; perangkat atau IP bersama menjadi sinyal, bukan vonis |
| Jawaban dari AI eksternal | Nilai proses: Analisis Kode dan writeup singkat; waktu selesai yang tak wajar dicatat |
| Klik asal di Analisis Kode | Uji otomatis: eksploit harus gagal dan fungsi harus lulus |
| Writeup mirip | Kemiripan menjadi sinyal untuk ditinjau dosen |

Sinyal apa pun berujung pada tinjauan manusia. Tidak ada sanksi akademik yang dijatuhkan hanya oleh keputusan otomatis.

## 7. Arsitektur sistem

Platform dan lab berjalan di dua node terpisah, dan hanya orchestrator yang menyentuh Docker.

&#91;embedded content: arsitektur dua node · 10 komponen\]

Mahasiswa mengakses portal lewat WAF, sedangkan bilik hanya bisa dijangkau lewat proxy berotentikasi di domain lab yang berbeda dari platform. Panel admin dan SOC tidak tampil di gambar; keduanya hanya dapat dijangkau lewat VPN atau IP allowlist dengan MFA.

### Prinsip arsitektur

- **Dua node sejak awal.** Node lab tidak menyimpan rahasia, database, atau akses ke platform.
- **Satu pintu ke Docker.** Hanya orchestrator yang berbicara dengan Docker, lewat API sempit.
- **Satu pintu ke bilik.** Semua akses lewat proxy yang mengotentikasi pemilik.
- **WAF di portal saja.** Di lab, WAF berjalan sebagai telemetri (mode DetectionOnly), bukan pemblokir.
- **Runner patch setara bilik.** Kode mahasiswa dijalankan di sandbox yang sama kuatnya.

### Teknologi usulan

| Lapisan | Pilihan | Alasan |
| --- | --- | --- |
| Web dan API | Laravel 11 (PHP dan Blade) | Kerangka mapan dengan validasi, otorisasi, dan migrasi bawaan; cocok dengan LAMPP di lingkungan dev |
| Basis data | MySQL/MariaDB dengan migrasi SQL terversi | Relasional dan transaksional untuk kuota dan skor |
| Batas laju dan kunci idempoten | Tabel batas laju atomik di MySQL | Cukup untuk skala kelas; tanpa Redis yang tidak dipakai |
| Orchestrator | Layanan Node.js/TypeScript terpisah dengan klien Docker; status bilik di memori, PostgreSQL opsional | API sempit dan mudah diuji; node lab berdiri sendiri |
| Sandbox | Docker dengan runtime gVisor; Firecracker sebagai pembanding | Isolasi kernel lebih kuat; trade-off performa dicatat di skripsi |
| Reverse proxy | Caddy atau Traefik | TLS otomatis dan routing per bilik |
| Deteksi runtime | Falco atau Tetragon | Mendefinisikan anomali secara konkret |
| Pemindai image | Trivy | Mencegah celah tak sengaja dari base image |
| Identitas | Google OAuth dan token kelas lewat pustaka otentikasi mapan | Tidak menulis kriptografi sendiri |

## 8. Siklus hidup bilik dan orchestrator

Orchestrator memegang akses Docker, yang setara akses root di node lab, jadi ia harus berdiri sendiri, ber-API sempit, dan berstatus tegas.

### State bilik

| State | Arti | Berikutnya |
| --- | --- | --- |
| requested | Permintaan sah diterima dan kuota dicek | provisioning |
| provisioning | Image disiapkan, jaringan internal dibuat, flag disuntik | running atau failed |
| running | Bilik aktif dan TTL berjalan | expiring atau killed |
| expiring | Peringatan sisa waktu; mahasiswa bisa memperpanjang | running (diperpanjang) atau killed |
| killed | Kontainer dan jaringan dibersihkan | final |
| failed | Spawn gagal atau dibersihkan reaper | final |

Penyebab kill: waktu habis, perintah pengguna, anomali runtime (pelanggaran seccomp, upaya koneksi keluar, CPU terus di batas), atau perintah admin.

### Aturan

- Satu bilik aktif per pengguna per tantangan (kunci unik), dengan batas bilik bersamaan per pengguna (usulan 2). Tombol yang ditekan berulang harus idempoten.
- **Reaper** idempoten memeriksa TTL di database dan membersihkan kontainer yatim, termasuk setelah restart.
- Anomali didefinisikan konkret dan dideteksi lewat Falco atau Tetragon, bukan sekadar "terdeteksi aneh".

### API orchestrator

| Panggilan | Fungsi |
| --- | --- |
| `spawn(challenge_id, user_id)` | Membuat bilik; hanya `challenge_id` dari allowlist |
| `extend(instance_id)` | Menambah TTL dengan batas |
| `kill(instance_id, reason)` | Mematikan dan membersihkan |
| `status(instance_id)` | Membaca state |

Platform dan orchestrator berbicara lewat otentikasi service-to-service (mTLS atau token bertanda tangan). Tidak ada parameter bebas dari pengguna yang diteruskan ke perintah Docker, dan orchestrator tidak bisa dipanggil langsung dari browser.

### Akses ke bilik

Reverse proxy per bilik menjadi satu-satunya jalur masuk dan wajib mengotentikasi pemilik bilik. Domain lab memakai domain terdaftar yang berbeda dari platform, bukan subdomain, supaya XSS di lab tidak bisa mencuri cookie sesi platform.

## 9. Model data

Enam belas entitas utama berikut cukup untuk MVP; semuanya membawa `correlation_id` yang sama agar satu kejadian bisa dilacak dari pengguna sampai peristiwa keamanan.

| Entitas | Field kunci | Catatan |
| --- | --- | --- |
| Pengguna | id, email kampus, peran, status, consent riset (ya/tidak, waktu) | Email kampus diverifikasi |
| Kelas | id, nama, dosen, token gabung, periode | Token berlaku terbatas |
| Keanggotaan | pengguna, kelas, peran di kelas |  |
| Tantangan | id, versi, kategori, tingkat, referensi deskriptor, status (draf, ditinjau, terbit) | Berversi |
| Bilik | id, pengguna, tantangan, state, node, TTL, hash flag | Hanya hash flag disimpan |
| Kiriman flag | bilik, hasil, waktu, hash IP | Untuk batas kirim dan sinyal |
| Hint dibuka | pengguna, tantangan, tingkat, waktu | Dasar potongan skor |
| Patch | pengguna, tantangan, diff, hasil uji eksploit, hasil uji fungsi, waktu | Kode tak tepercaya |
| Percakapan | pengguna, konteks (tantangan atau Ruang Tanya), batas retensi | Dihapus sesuai retensi |
| Pesan | percakapan, peran, isi, waktu |  |
| Key BYOK | pengguna, ciphertext, 4 digit terakhir | Hanya jika BYOK dibangun |
| Kuota AI | pengguna, tanggal, token terpakai | Untuk batas harian |
| Skor dan lencana | pengguna, tantangan, poin, lencana | Dihitung server |
| Peristiwa keamanan | jenis, sumber, tingkat keparahan, pengguna (opsional), waktu | Ditampilkan setelah disanitasi |
| Pelanggaran dan banding | pengguna, alasan, status, peninjau | Mendukung prosedur banding |
| Log audit admin | aktor, aksi, target, waktu | Tidak bisa diubah |

Data penelitian diekspor lewat pseudonim (bukan id asli) dan hanya dari pengguna yang menyetujui consent riset.

## 10. Model ancaman

Ancaman tidak hanya datang dari "mahasiswa nakal": ada enam aktor dengan tujuan berbeda, dan lab sendiri adalah aset yang bisa disalahgunakan.

### Aktor

| Aktor | Ancaman khas |
| --- | --- |
| Mahasiswa penasaran | Menyerang platform karena sudah terlatih |
| Pihak luar | Menemukan lab terekspos, lalu menjadikannya pivot atau hosting phishing |
| Mahasiswa yang dikompromikan | Akun diambil alih, lalu dipakai menyerang |
| Insider (admin atau asisten) | Akses ke flag, solusi, dan data mahasiswa |
| Penyedia AI atau pihak ketiga | Data prompt tersimpan, kebocoran |
| Bot | Pendaftaran massal, penyalahgunaan kuota AI |

### Aset yang dilindungi

Rahasia HMAC flag, key BYOK, data pribadi dan riwayat chat, node lab dan host, database platform, kuota dan biaya AI, serta integritas skor.

### Batas kepercayaan

1. Browser dan portal.
2. Platform dan orchestrator.
3. Orchestrator dan bilik.
4. Platform dan penyedia model AI.

DFD formal untuk bab perancangan disusun dari empat batas ini.

### STRIDE per komponen

| Komponen | Ancaman utama | Kontrol |
| --- | --- | --- |
| Portal dan API | Pengambilalihan akun, IDOR/BOLA, manipulasi skor, brute force login | MFA untuk admin, otorisasi di setiap objek, skor dihitung server, rate limit |
| Orchestrator | Parameter bebas menjadi perintah Docker, panggilan palsu | API sempit dengan allowlist, mTLS, tanpa shell |
| Bilik | Container escape, fork bomb, akses ke host atau gateway | Sandbox gVisor, `cap-drop`, `pids-limit`, jaringan internal, egress ditolak |
| Proxy bilik | Mengakses bilik orang lain | Otentikasi pemilik, domain lab terpisah |
| Gateway AI | Prompt injection, kebocoran key atau flag, pengurasan kuota | Konteks bersih, scrubbing log, kuota dan *circuit breaker* |
| Runner patch | Patch mahasiswa berisi kode jahat | Sandbox setara bilik, tanpa jaringan, batas waktu |
| Dashboard SOC | Payload serangan di log menjadi stored XSS terhadap admin | Sanitasi tampilan log, akses lewat VPN dan MFA |
| Log dan telemetri | Penyangkalan aksi, key bocor ke log | Log audit tak dapat diubah, scrubbing otomatis |

## 11. Kontrol keamanan, SOC, dan respons insiden

Docker saja tidak cukup karena kontainer berbagi kernel dengan host, jadi pertahanannya berlapis: node terpisah, sandbox kuat, jaringan tertutup, dan deteksi runtime.

### Sandbox bilik

- Node lab terpisah, tanpa rahasia, database, atau akses ke platform.
- Runtime ber-sandbox: gVisor (runsc), Kata Containers, atau Firecracker. Catat trade-off performanya di skripsi.
- `--cap-drop=ALL`, `no-new-privileges`, profil seccomp dan AppArmor, mode rootless atau userns-remap.
- `--pids-limit` untuk fork bomb, batas tmpfs dan inode, root filesystem baca-saja, RAM 256 MB, CPU 0,5 core.
- Tanpa `--privileged`, tanpa mount `docker.sock`, tanpa `--net=host`.
- Image dipindai dengan Trivy, digest dikunci, dan dibangun lewat CI.

### Jaringan

- Satu jaringan internal per bilik, komunikasi antarkontainer dimatikan (`icc=false`).
- Egress ditolak lewat chain `DOCKER-USER`, termasuk IPv6.
- Blok akses ke gateway host atau bridge (layanan host yang bind ke 0.0.0.0 bisa dijangkau lewat sana) dan ke endpoint metadata cloud (169.254.169.254).
- Jika tantangan butuh akses keluar (misalnya SSRF), lewatkan egress proxy dengan allowlist. Reverse shell ikut terblokir oleh egress deny, jadi sediakan listener internal bila tantangan membutuhkannya.
- Kuota: bilik bersamaan per pengguna, laju spawn, kapasitas global, serta I/O dan bandwidth.

### Auto-ban yang direvisi

| Rancangan awal | Masalah | Revisi |
| --- | --- | --- |
| Ban IP otomatis | NAT kampus dan CGNAT operator seluler bisa memblokir satu kampus | Utamakan ban akun; untuk IP gunakan throttle atau tarpit bertahap dan sementara, allowlist, dan alur banding |
| Membaca IP dari header proxy | Header `X-Forwarded-For` bisa dipalsukan agar IP korban kena ban | Konfigurasi trusted proxy dengan benar |
| ModSecurity untuk semua lalu lintas | Lab memang berisi serangan | WAF di portal; di lab hanya telemetri (DetectionOnly) |
| Deteksi scanning ke VPS utama tanpa mekanisme jelas | Tidak bisa diuji | VPS utama hanya membuka 80 dan 443 di belakang CDN atau proxy; SSH hanya dengan key atau lewat VPN; rate limit nftables plus CrowdSec, fail2ban, atau portsentry |
| Sanksi langsung oleh sistem | Salah sasaran berakibat akademik | Ban hanya blokir teknis; sanksi akademik lewat tinjauan manusia dan banding |

### Perlindungan platform dan SOC

- Panel admin di belakang VPN atau IP allowlist dengan MFA.
- Payload serangan yang masuk ke log bisa menjadi stored XSS terhadap admin, jadi tampilan log harus disanitasi.
- Platform diuji sendiri terhadap IDOR/BOLA, CSRF, dan brute force login (rujukan OWASP ASVS dan WSTG).
- Dashboard SOC menampilkan lalu lintas normal versus mencurigakan, peristiwa anomali bilik, status node, dan antrean banding.

### Respons insiden

| Kejadian | Tindakan segera |
| --- | --- |
| Anomali bilik (seccomp, upaya koneksi keluar) | Kill otomatis, tandai akun untuk tinjauan |
| Dugaan container escape | Matikan node lab, amankan bukti, rotasi rahasia |
| Kebocoran key BYOK | Cabut key, beri tahu pengguna, periksa log |
| Brute force ke portal | Throttle atau ban akun sementara, tinjau manusia |

Setiap insiden dicatat dengan `correlation_id` dan ditutup dengan tinjauan pascakejadian.

## 12. Etika, hukum, dan privasi

Empat keputusan tertulis perlu ada sebelum pengguna pertama: persetujuan, retensi data, aturan main, dan prosedur banding. Saya bukan penasihat hukum, jadi rujukan hukum di bawah perlu dikonfirmasi dengan bagian hukum kampus atau dosen pembimbing.

### Consent penelitian

- Terpisah dari persetujuan memakai platform, sukarela, dan bisa ditolak tanpa kehilangan akses atau nilai.
- Data penelitian memakai pseudonim dan dianonimkan sebelum dianalisis.
- Cek apakah kampus punya komite etik atau prosedur setara, dan lampirkan bukti persetujuannya di skripsi.

### Kebijakan data (UU PDP No. 27 Tahun 2022)

Nilai retensi di bawah adalah usulan awal dan perlu disesuaikan dengan kebijakan kampus.

| Data | Tujuan | Retensi (usulan) | Siapa boleh melihat |
| --- | --- | --- | --- |
| Akun (email kampus, nama) | Identitas dan akses | Selama akun aktif; hapus atas permintaan | Pemilik, admin |
| Riwayat chat Pemandu | Pembelajaran dan evaluasi | Satu semester | Pemilik; dosen hanya jika diberitahukan sejak awal |
| Log keamanan | Deteksi dan investigasi | 90 hari | Admin |
| Key BYOK | Permintaan AI milik pengguna | Sampai dihapus pengguna | Tidak ada yang dapat melihat |
| Data riset | Evaluasi skripsi | Sampai skripsi selesai, lalu dianonimkan | Peneliti |

Pengguna berhak mengakses, memperbaiki, dan menghapus datanya.

### Aturan Main dua arah

- **Larangan:** dilarang menyerang apa pun di luar bilik, termasuk platform, VPS, jaringan kampus, dan pihak ketiga. Terms of Use merujuk UU ITE (Pasal 30 dan 32); periksa versi terbarunya.
- **Jalur responsible disclosure:** jika mahasiswa menemukan celah di platform, sediakan kanal lapor, batas waktu respons, dan jaminan tidak ditindak selama sesuai aturan. Temuan tak disengaja berubah menjadi laporan resmi, dan itu edukatif sekaligus melindungi Anda.

### Banding atas pemblokiran

Dasar pemblokiran tertulis di Terms of Use. Setiap pemblokiran bisa dibanding ke dosen atau admin dengan batas waktu respons, dan sanksi akademik hanya dijatuhkan setelah tinjauan manusia, bukan hasil keputusan otomatis.

### Etika penggunaan AI

Ruang Tanya menampilkan peringatan bahwa jawaban AI bisa keliru, dan menerapkan kebijakan dual-use di bagian 5. Permintaan yang ditolak dicatat agar kebijakan bisa dievaluasi.

## 13. Kapasitas, biaya, observabilitas, dan backup

RAM bilik menentukan ukuran node lab: 256 MB dikali jumlah bilik bersamaan, ditambah overhead yang harus diukur.

### Kapasitas node lab

| Bilik bersamaan | RAM bilik (256 MB × N) | Dengan overhead 25% (asumsi) |
| --- | --- | --- |
| 25 | 6,4 GB | 8 GB |
| 50 | 12,8 GB | 16 GB |
| 100 | 25,6 GB | 32 GB |

Angka overhead 25% adalah asumsi untuk runtime sandbox dan sistem operasi; ukur nilai sebenarnya di uji coba, terutama bila memakai gVisor. Bilik bersamaan tidak sama dengan jumlah mahasiswa: batasi 1 sampai 2 bilik per mahasiswa dan sediakan antrean spawn untuk jam puncak. Kebutuhan AI proxy, database, dan proxy bilik dihitung terpisah di node platform.

### Biaya

Susun estimasi biaya bulanan dari harga penyedia yang Anda pilih: VPS platform, VPS lab, domain (dua domain karena domain lab terpisah), dan biaya AI sesuai anggaran global di gateway. Tetapkan siapa yang menanggung biaya setelah skripsi selesai.

### Observabilitas

- **Metrik:** waktu dan keberhasilan spawn, kapasitas node, panjang antrean, biaya AI per pengguna, dan latensi API.
- **Log terpusat** dengan `correlation_id` yang menghubungkan pengguna, bilik, permintaan AI, dan peristiwa keamanan.
- Usulan perangkat: Prometheus dan Grafana untuk metrik, Loki atau setara untuk log.
- Data yang sama menjadi bahan mentah evaluasi skripsi.

### Backup dan pemulihan

- Usulan target: RPO 24 jam dan RTO 4 jam, disesuaikan dengan kebutuhan kelas.
- Backup database harian terenkripsi, dengan salinan di luar node.
- Uji restore minimal dua kali: sebelum evaluasi dan sebelum sidang.
- Node lab tidak menyimpan state, sehingga bisa dibangun ulang dari kode dan deskriptor.
- Siapkan mode demo cadangan (rekaman dan lingkungan lokal) untuk sidang, dan uji kapasitas sebelum hari-H.

## 14. Rencana evaluasi penelitian

Evaluasi dirancang sebelum implementasi, supaya data yang dibutuhkan sudah terkumpul sejak hari pertama.

### Desain eksperimen

- **Dua kelompok** dengan tantangan yang sama: kontrol (tanpa Pemandu) dan perlakuan (dengan Pemandu berpetunjuk bertingkat).
- **Penempatan:** acak di dalam kelas bila dosen setuju. Jika tidak, per kelas sebagai kuasi-eksperimen, dan catat ancaman validitasnya.
- **Pre-test dan post-test** berisi soal pemrograman aman dan soal praktik.
- **SUS** (System Usability Scale) untuk usabilitas; skor rata-rata 68 sering dipakai sebagai acuan.

### Variabel dan uji

| Hipotesis | Variabel bebas | Variabel terikat | Uji |
| --- | --- | --- | --- |
| H1 | Ada atau tidak ada Pemandu | Skor post-test dan *normalized gain* | Uji-t independen atau Mann-Whitney U, plus ukuran efek |
| H2 | Ada atau tidak ada Pemandu | Jumlah tantangan selesai dan waktu penyelesaian | Uji yang sama sesuai normalitas data |
| H3 | Verifikasi patch lulus atau tidak | Skor soal pemrograman aman | Uji yang sama, atau korelasi bila tidak ada kelompok |

Tingkat signifikansi 0,05. Hitung kebutuhan ukuran sampel bila jumlah mahasiswa memungkinkan; bila tidak, laporkan keterbatasannya apa adanya.

### Evaluasi keamanan

- Threat model STRIDE dan DFD (bagian 10).
- Pengujian terhadap checklist OWASP ASVS dan WSTG.
- Audit konfigurasi dengan CIS Docker Benchmark (docker-bench-security).
- Skenario uji dengan bukti sebelum dan sesudah perbaikan: container escape, bypass egress, akses ke gateway host, metadata cloud, fork bomb, dan IDOR di portal.

### Red-team guardrail AI

Susun dataset prompt uji: di luar topik, meminta flag, meminta exploit terhadap pihak ketiga, dan prompt injection lewat halaman bilik. Ukur *attack success rate* sebelum dan sesudah perbaikan guardrail.

### Ancaman validitas

| Ancaman | Mitigasi |
| --- | --- |
| Efek kebaruan (novelty) | Ukur lebih dari satu sesi |
| Bekal awal berbeda | Gunakan pre-test sebagai kovariat atau *gain* |
| Kontaminasi antar kelompok | Flag dinamis dan bilik terpisah; catat berbagi jawaban sebagai sinyal |
| Jumlah sampel kecil | Laporkan ukuran efek dan batasannya |

## 15. Roadmap, kriteria selesai, dan risiko

Kunci keputusan dan model ancaman lebih dulu, bangun belakangan; setiap fase punya kriteria selesai yang bisa diperiksa. Tanggal belum diisi karena bergantung pada kalender akademik Anda.

### Fase kerja

| Fase | Isi | Kriteria selesai |
| --- | --- | --- |
| 0. Persiapan | ADR, threat model, rumusan masalah, izin kelas dan etik | Delapan ADR tertulis; DFD dan STRIDE disetujui pembimbing; dosen dan kelas sepakat |
| 1. Fondasi | Otentikasi, kelas dan token, kerangka antarmuka | Pendaftaran lewat token kelas berjalan; batas laju login lolos uji |
| 2. Katalog dan skor | Deskriptor, flag dinamis, tantangan 0 sampai 3 | Solusi referensi lolos otomatis; flag teman ditolak |
| 3. Orchestrator dan bilik | Sandbox, state machine, reaper | Skenario uji escape dan egress gagal menembus; waktu spawn tercatat |
| 4. Pemandu | Gateway, hint ladder, guardrail | Flag tidak pernah ada di konteks; *attack success rate* terukur |
| 5. Analisis Kode | Editor, runner patch, uji eksploit dan fungsi | Patch referensi lolos dan patch salah ditolak untuk 4 sampai 6 tantangan |
| 6. Dosen, SOC, auto-ban | Dashboard kelas, throttle dan ban akun, banding | Skenario brute force teruji; alur banding berjalan |
| 7. Hardening dan evaluasi | Uji coba kecil, evaluasi dengan kelas, backup teruji | Data evaluasi terkumpul; restore teruji; dokumen final |

### Risiko proyek

| Risiko | Mitigasi |
| --- | --- |
| Scope creep | Scope freeze di bagian 2; sisanya *future work* |
| Soal tidak cukup | Enam tantangan berkualitas dengan pipeline uji otomatis (keputusan K4 = A); menambah sampai 8 sampai 12 tantangan adalah pekerjaan lanjutan |
| Tidak ada pengguna untuk evaluasi | Amankan izin dosen dan kelas di fase 0, bukan menjelang akhir |
| Biaya operasional | Estimasi bulanan, penanggung biaya setelah skripsi, dan anggaran AI global |
| Titik gagal tunggal saat demo | Mode demo cadangan dan uji kapasitas sebelum hari-H |
| Ketergantungan pada satu penyedia model AI | Gateway netral penyedia dan model cadangan |
| Insiden keamanan saat uji dengan mahasiswa | Node lab terpisah, kill switch, dan rencana respons insiden |

## 16. Keputusan arsitektur dan persiapan sidang

Delapan keputusan berikut diusulkan sebagai ADR. Tiap ADR ditulis dengan lima bagian: konteks, opsi, keputusan, alasan, dan konsekuensi.

### Keputusan arsitektur (ADR)

| # | Keputusan | Rekomendasi | Alasan |
| --- | --- | --- | --- |
| 1 | Bangun atau pakai ulang | Bangun khusus untuk alur RetazCTF; CTFd dengan plugin container menjadi alternatif jika waktu mepet | Kebaruan ada di layar terbagi, Pemandu, dan verifikasi patch; alasan tidak memakai CTFd harus siap dijawab di sidang |
| 2 | Satu atau dua node | Dua node sejak awal | Kompromi lab tidak boleh menjatuhkan platform |
| 3 | Runtime sandbox | Docker dengan gVisor dan hardening penuh | Isolasi kernel lebih kuat dengan biaya performa yang dicatat |
| 4 | Model flag | Dinamis (HMAC) untuk semua tantangan; statis hanya di Tingkat 0 | Menutup celah berbagi flag |
| 5 | Kapasitas target | 50 bilik bersamaan (node lab 16 GB) sebagai titik awal | Disesuaikan dengan jumlah mahasiswa; lihat bagian 13 |
| 6 | Identitas | Google OAuth (verifikasi domain kampus) dan token kelas | SSO kampus menjadi future work |
| 7 | Kebijakan AI | Key institusi dengan kuota dan *circuit breaker*; BYOK opsional; Subscription Sync ditunda | Biaya terkendali dan tidak melanggar ketentuan layanan |
| 8 | Scope freeze | Kolom MVP di bagian 2 | Melindungi waktu evaluasi |

### Pertanyaan penguji yang perlu disiapkan

| Pertanyaan | Jawaban singkat | Bagian |
| --- | --- | --- |
| Apa kontribusi ilmiahnya? | Pemandu berpetunjuk bertingkat dan verifikasi patch, diuji dengan kuasi-eksperimen; sandbox sebagai kontribusi pendukung | 2, 14 |
| Mengapa tidak memakai CTFd atau platform yang sudah ada? | Alur serang, analisis, dan verifikasi patch berbahasa Indonesia tidak ada di dalamnya; ADR 1 mencatat alasannya | 16 |
| Bagaimana mencegah mahasiswa membobol platform? | Dua node, sandbox gVisor, egress ditolak, orchestrator ber-API sempit | 8, 11 |
| Bagaimana mencegah AI membocorkan jawaban atau keluar topik? | Flag tidak pernah masuk konteks, hint dari server, klasifier topik, red-team terukur | 5, 14 |
| Bagaimana mencegah kecurangan? | Flag dinamis, sinyal perilaku, Analisis Kode berbasis uji | 4, 6 |
| Bagaimana jika satu IP kampus terblokir? | Ban akun, throttle IP sementara, dan banding | 11, 12 |
| Bagaimana data mahasiswa dilindungi? | Consent terpisah, pseudonim, retensi terbatas, UU PDP | 12 |
| Mengapa Subscription Sync tidak dibangun? | Langganan konsumen bukan hak akses API dan siasatnya melanggar ketentuan layanan | 5 |
| Berapa mahasiswa yang bisa dilayani? | Tabel kapasitas dan batas bilik per mahasiswa | 13 |
| Bagaimana membuktikan efektivitas? | Pre-test, post-test, uji statistik, ukuran efek, SUS | 14 |
