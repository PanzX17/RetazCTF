@extends('layouts.base')

@section('title', 'Placement Quiz - '.config('identitas.nama'))

@section('body')
<div class="auth-layout">
  <header class="top-bar">
    @include('partials.wordmark', ['href' => '/beranda'])
    <div style="display: flex; align-items: center; gap: 12px">
      <span class="text-sm text-muted">{{ $user['email'] }}</span>
    </div>
  </header>

  <main id="main-content" class="auth-main" style="align-items: flex-start">
    <div class="reading-container">
      <div class="page-header">
        <h1 class="heading-xl">Placement Quiz: Penentuan Tingkat Awal</h1>
        <p class="page-subtitle">
          Jawablah 5 pertanyaan singkat berikut untuk menentukan apakah Anda dapat langsung menuju tantangan Tingkat 1 (Dasar) atau memulai dari Tingkat 0 (Pengenalan).
        </p>
      </div>

      <div
        id="quiz-result-box"
        data-testid="quiz-result-box"
        class="panel"
        style="display: none; margin-bottom: 24px; border-left: 4px solid var(--aksen); background: var(--latar-kartu);"
      >
        <div style="display: flex; flex-direction: column; gap: 8px;">
          <h2 class="heading-md" id="result-title" style="margin: 0; color: var(--aksen);">Hasil Evaluasi Quiz</h2>
          <p class="text-body" id="result-desc" style="margin: 0;"></p>
          <div style="margin-top: 12px; display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
            <a id="continue-btn" href="/tantangan" class="btn-primary" data-testid="continue-after-quiz-btn">Lanjutkan ke Praktikum</a>
          </div>
        </div>
      </div>

      <form id="placement-quiz-form" data-testid="placement-quiz-form" class="form-stack">
        <div
          id="quiz-error-notice"
          class="notice-box notice-error"
          role="alert"
          data-testid="quiz-error-notice"
          style="display: none;"
        >
          <strong>Gagal mengirim jawaban: </strong>
          <span id="quiz-error-text"></span>
        </div>

        <!-- Soal 1: Protokol HTTP -->
        <section class="panel" data-testid="quiz-card-1">
          <div style="margin-bottom: 12px;">
            <span class="stamp-badge">Soal 1 dari 5</span>
            <h2 class="heading-md" style="margin-top: 8px;">
              Metode HTTP mana yang secara standar digunakan untuk mengambil data dari peladen tanpa mengubah status data?
            </h2>
          </div>
          <div class="form-stack" style="gap: 8px;">
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q1" value="A" required data-testid="q1-opt-a" />
              <span class="text-body"><strong>A.</strong> GET</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q1" value="B" />
              <span class="text-body"><strong>B.</strong> POST</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q1" value="C" />
              <span class="text-body"><strong>C.</strong> DELETE</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q1" value="D" />
              <span class="text-body"><strong>D.</strong> PUT</span>
            </label>
          </div>
        </section>

        <!-- Soal 2: Kode Status HTTP -->
        <section class="panel" data-testid="quiz-card-2">
          <div style="margin-bottom: 12px;">
            <span class="stamp-badge">Soal 2 dari 5</span>
            <h2 class="heading-md" style="margin-top: 8px;">
              Apa arti kode status HTTP 404 Not Found yang dikirimkan oleh peladen web?
            </h2>
          </div>
          <div class="form-stack" style="gap: 8px;">
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q2" value="A" required data-testid="q2-opt-a" />
              <span class="text-body"><strong>A.</strong> Sumber daya atau berkas yang diminta tidak ditemukan pada peladen.</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q2" value="B" />
              <span class="text-body"><strong>B.</strong> Pengguna belum melakukan autentikasi atau sesi telah kedaluwarsa.</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q2" value="C" />
              <span class="text-body"><strong>C.</strong> Terjadi kesalahan logika internal pada skrip peladen web.</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q2" value="D" />
              <span class="text-body"><strong>D.</strong> Permintaan dialihkan secara permanen ke alamat URL baru.</span>
            </label>
          </div>
        </section>

        <!-- Soal 3: SQL Injection -->
        <section class="panel" data-testid="quiz-card-3">
          <div style="margin-bottom: 12px;">
            <span class="stamp-badge">Soal 3 dari 5</span>
            <h2 class="heading-md" style="margin-top: 8px;">
              Mengapa penggabungan string mentah (concatenation) pada kueri SQL rentan terhadap SQL Injection?
            </h2>
          </div>
          <div class="form-stack" style="gap: 8px;">
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q3" value="A" required data-testid="q3-opt-a" />
              <span class="text-body"><strong>A.</strong> Karena masukan tak tepercaya dapat ditafsirkan sebagai perintah SQL oleh mesin basis data.</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q3" value="B" />
              <span class="text-body"><strong>B.</strong> Karena kecepatan eksekusi kueri menjadi lambat akibat penggunaan memori berlebih.</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q3" value="C" />
              <span class="text-body"><strong>C.</strong> Karena basis data tidak mendukung tipe data teks pada klausul WHERE.</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q3" value="D" />
              <span class="text-body"><strong>D.</strong> Karena indeks tabel otomatis terhapus saat kueri dijalankan.</span>
            </label>
          </div>
        </section>

        <!-- Soal 4: Cross-Site Scripting (XSS) -->
        <section class="panel" data-testid="quiz-card-4">
          <div style="margin-bottom: 12px;">
            <span class="stamp-badge">Soal 4 dari 5</span>
            <h2 class="heading-md" style="margin-top: 8px;">
              Fungsi apa yang paling tepat pada PHP untuk mencegah celah Reflected XSS saat mencetak data ke dokumen HTML?
            </h2>
          </div>
          <div class="form-stack" style="gap: 8px;">
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q4" value="A" required data-testid="q4-opt-a" />
              <span class="text-body"><strong>A.</strong> htmlspecialchars() dengan pengodean entitas HTML yang tepat.</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q4" value="B" />
              <span class="text-body"><strong>B.</strong> md5() untuk menghasilkan nilai hash string.</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q4" value="C" />
              <span class="text-body"><strong>C.</strong> base64_encode() untuk menyamarkan konten teks.</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q4" value="D" />
              <span class="text-body"><strong>D.</strong> addslashes() untuk menambahkan garis miring terbalik.</span>
            </label>
          </div>
        </section>

        <!-- Soal 5: Penyimpanan Kata Sandi -->
        <section class="panel" data-testid="quiz-card-5">
          <div style="margin-bottom: 12px;">
            <span class="stamp-badge">Soal 5 dari 5</span>
            <h2 class="heading-md" style="margin-top: 8px;">
              Mengapa algoritma hash MD5 tanpa salt dilarang untuk menyimpan kata sandi pengguna?
            </h2>
          </div>
          <div class="form-stack" style="gap: 8px;">
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q5" value="A" required data-testid="q5-opt-a" />
              <span class="text-body"><strong>A.</strong> Karena cepat dikomputasi dan rentan dibongkar dengan tabel pelangi (rainbow table).</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q5" value="B" />
              <span class="text-body"><strong>B.</strong> Karena panjang string keluarannya selalu berubah-ubah di setiap eksekusi.</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q5" value="C" />
              <span class="text-body"><strong>C.</strong> Karena algoritma MD5 memerlukan koneksi jaringan internet aktif.</span>
            </label>
            <label class="checkbox-row" style="cursor: pointer;">
              <input type="radio" name="q5" value="D" />
              <span class="text-body"><strong>D.</strong> Karena hanya dapat bekerja pada sistem operasi Linux 32-bit.</span>
            </label>
          </div>
        </section>

        <div style="display: flex; gap: 12px; align-items: center; margin-top: 8px;">
          <button
            id="submit-quiz-btn"
            type="submit"
            class="btn-primary"
            data-testid="submit-quiz-btn"
          >
            Kirim Jawaban &amp; Lihat Penempatan Tingkat
          </button>
        </div>
      </form>
    </div>
  </main>
</div>
@endsection

@push('scripts')
<script>
  (function() {
    var form = document.getElementById("placement-quiz-form");
    var submitBtn = document.getElementById("submit-quiz-btn");
    var errNotice = document.getElementById("quiz-error-notice");
    var errText = document.getElementById("quiz-error-text");
    var resultBox = document.getElementById("quiz-result-box");
    var resultTitle = document.getElementById("result-title");
    var resultDesc = document.getElementById("result-desc");
    var continueBtn = document.getElementById("continue-btn");

    form.addEventListener("submit", async function(e) {
      e.preventDefault();
      errNotice.style.display = "none";

      var q1 = (form.elements["q1"] || {}).value;
      var q2 = (form.elements["q2"] || {}).value;
      var q3 = (form.elements["q3"] || {}).value;
      var q4 = (form.elements["q4"] || {}).value;
      var q5 = (form.elements["q5"] || {}).value;

      submitBtn.disabled = true;
      submitBtn.textContent = "Memeriksa jawaban...";

      try {
        var res = await fetch("/api/placement-quiz/submit", {
          method: "POST",
          headers: { "content-type": "application/json" },
          body: JSON.stringify({ answers: { q1: q1, q2: q2, q3: q3, q4: q4, q5: q5 } })
        });
        var data = await res.json();
        if (!res.ok || !data.ok) {
          errText.textContent = data.message || "Gagal memproses placement quiz.";
          errNotice.style.display = "block";
          return;
        }

        form.style.display = "none";
        resultBox.style.display = "block";
        resultTitle.textContent = "Penempatan Tingkat: " + data.skillLevel + " (" + data.score + "/" + data.total + " Benar)";
        resultDesc.textContent = data.explanation;
        continueBtn.href = data.redirectTo;
        continueBtn.textContent = data.buttonText || "Lanjutkan ke Praktikum";
      } catch (err) {
        errText.textContent = "Tidak dapat menghubungi peladen. Silakan coba lagi.";
        errNotice.style.display = "block";
      } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = "Kirim Jawaban & Lihat Penempatan Tingkat";
      }
    });
  })();
</script>
@endpush

