---
trigger: model_decision
description: Terapkan saat menulis atau mengubah kode yang memanggil model AI, membangun prompt, atau menyaring keluaran AI (Mentor, Penyusun, Evaluator, Asisten dosen, Pengawas)
---

# Aturan kode AI

- Semua panggilan lewat AiGateway. Tidak ada klien penyedia yang dipanggil langsung dari controller.
- Konteks prompt dibangun oleh ContextBuilder dari daftar putih field per peran. Jangan memuat seluruh model lalu membuang sebagian.
- Peran Mentor: dilarang menerima flag, jawaban, validator, rubrik, petunjuk yang belum dibuka.
- Setiap keluaran Mentor melewati OutputGuard (pola flag dan nilai jawaban tugas aktif, termasuk bentuk base64 dan hex).
- Isi dari pengguna, log, dan keluaran bilik dibungkus sebagai data tak tepercaya dan tidak pernah menjadi instruksi.
- Peran AI tidak punya alat yang menulis ke data selain tabel draf atau kasus miliknya sendiri.
- Setiap panggilan dicatat di ai_queries: peran, model, versi prompt, token, biaya, hasil guard. Isi percakapan tidak ikut ke tabel ini.
- Ada kuota per pengguna dan per hari, serta saklar mati di konfigurasi admin.
- Tes memakai FakeProvider. Sediakan tes yang membuktikan flag tidak muncul di prompt Mentor.

