# Catatan teknis untuk merancang bilik

Aplikasi bilik dilayani Lab Proxy di bawah `/lab/<instanceId>/`. Dua hal berikut berlaku untuk setiap tantangan baru.

## Pakai path relatif

Tulis `action="login.php"`, `src="bilik.js"`, `fetch("verifikasi-bilik")`, bukan yang diawali `/`. Path yang diawali `/`
keluar dari bilik dan ditolak proxy. Proxy tidak menulis ulang isi balasan. Path relatif juga jalan dari Kotak Serang,
yang membuka bilik di akar (`http://sasaran:8080`). Tes `services/orchestrator/tests/booth-relative-paths.test.ts`
menolak path absolut di `challenges/*/runtime` dan `challenges/*/src`.

Relatif dihitung dari folder halaman saat itu. Halaman di bawah subfolder (misalnya `debug/akun`) perlu `../` bila
menautkan ke berkas di akar aplikasi.

## Sesi dan cookie tidak bertahan (belum diperbaiki)

Lab Proxy membuang seluruh header `Cookie` dari peramban sebelum meneruskan permintaan, supaya cookie sesi proxy tidak
masuk ke aplikasi rentan. Akibatnya cookie milik aplikasi bilik juga hilang, jadi sesi PHP (`session_start()`) tidak
bertahan antar permintaan. Tantangan 03 memakai `session_start()`, tetapi punya nilai bawaan sehingga tidak terdampak.

Sebelum membuat tantangan yang butuh login atau sesi: proxy perlu membuang hanya cookie `kancil_lab_session`, dan cookie
aplikasi perlu dibatasi ke path biliknya (semua bilik berbagi satu origin). Tiket pertama juga menimpa `Set-Cookie`
dari aplikasi.
