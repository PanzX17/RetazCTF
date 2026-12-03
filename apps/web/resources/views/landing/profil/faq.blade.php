  <section class="v2-section" id="faq" aria-labelledby="v2-judul-faq">
    <div class="v2-container v2-container--narrow">
      <div class="v2-head">
        <span class="v2-eyebrow">Tanya jawab</span>
        <h2 class="v2-h2" id="v2-judul-faq">Pertanyaan yang sering diajukan</h2>
      </div>

      <div class="v2-faq">
        <details open>
          <summary><span>Apa bedanya {{ config('identitas.nama') }} dengan platform CTF biasa?</span>
            <svg class="v2-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
          <div class="v2-faq__body">CTF biasa berhenti saat flag ditemukan. {{ config('identitas.nama') }} menuntut siklus penuh dari menyerang sampai bertahan: setelah menemukan celah, mahasiswa menganalisis kode sumber, menulis patch, dan membuktikan perbaikannya lolos pengujian otomatis di sandbox.</div>
        </details>
        <details>
          <summary><span>Aman atau tidak melakukan simulasi serangan di jaringan kampus?</span>
            <svg class="v2-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
          <div class="v2-faq__body">Platform dirancang dengan dua simpul terpisah: simpul web dan simpul lab. Setiap bilik berjalan di kontainer dengan runtime gVisor (runsc), firewall yang memblokir akses internet keluar, dan filesystem baca-saja. Latihan hanya boleh dilakukan terhadap target yang disediakan {{ config('identitas.nama') }}.</div>
        </details>
        <details>
          <summary><span>Bagaimana Pemandu AI membantu tanpa memberi kunci jawaban?</span>
            <svg class="v2-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
          <div class="v2-faq__body">Pemandu membimbing secara sokratik dalam tiga tingkat: pemahaman konsep, petunjuk arah, lalu langkah teknis. Flag dan kunci jawaban tidak pernah dimasukkan ke prompt model, dan keluaran difilter secara otomatis untuk menahan respons terlarang.</div>
        </details>
        <details>
          <summary><span>Bagaimana skor dan pengurangan karena petunjuk dihitung?</span>
            <svg class="v2-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
          <div class="v2-faq__body">Skor akhir <code>S = P × (1 − d_hint) + A</code>. P adalah poin eksploitasi dasar, d_hint adalah pengurangan karena petunjuk (10% untuk petunjuk 1, 25% untuk petunjuk 2, 40% untuk petunjuk 3), dan A adalah poin tambahan bila verifikasi patch lolos.</div>
        </details>
        <details>
          <summary><span>Siapa yang boleh mendaftar?</span>
            <svg class="v2-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
          <div class="v2-faq__body">Mahasiswa dan pengajar di perguruan tinggi. Akun mahasiswa memerlukan email kampus yang terverifikasi dan token kelas dari dosen pengampu mata kuliah keamanan siber.</div>
        </details>
      </div>
    </div>
  </section>
