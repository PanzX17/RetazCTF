@extends('admin.layouts.admin-shell')

@section('title', 'Pengawas - Panel Admin '.config('identitas.nama'))

@php
  $kindLabel = ['lonjakan_kiriman' => 'Lonjakan kiriman jawaban dan perbaikan', 'lonjakan_mentor' => 'Lonjakan pesan ke Pemandu', 'guard_berulang' => 'Pemandu menahan permintaan berulang'];
  $methodLabel = ['z' => 'statistik z-score', 'aturan' => 'aturan ambang', 'z+aturan' => 'z-score dan aturan ambang'];
  $statusLabel = ['baru' => 'Baru', 'ditinjau' => 'Ditinjau', 'diabaikan' => 'Diabaikan'];
@endphp

@section('content')
<div class="space-y-6" data-pengawas>
  <div>
    <h1 class="heading-xl" style="font-size: 28px; margin: 0 0 6px;">Pengawas</h1>
    <p class="text-body text-muted" style="margin: 0; font-size: 14.5px;">
      Pengawas hanya mengusulkan; tidak ada pengguna yang dikenai tindakan otomatis. Usulan memakai pseudonim.
      Melihat identitas atau isi percakapan memerlukan alasan tertulis dan tercatat di log audit.
    </p>
  </div>

  <section class="panel" style="padding: 18px 20px;" aria-labelledby="judul-pindai">
    <h2 id="judul-pindai" style="font-size: 16px; margin: 0 0 8px;">Pindai perilaku 24 jam terakhir</h2>
    <form method="POST" action="{{ \App\Support\AdminLoginPath::base() }}/pengawas/pindai" style="margin-bottom: 12px;">
      @csrf
      <button type="submit" class="admin-btn admin-btn-primary">Pindai sekarang</button>
    </form>
    <p class="text-body" style="margin: 0 0 8px;">
      @if ($overview['narrative'])
        {{ $overview['narrative'] }}
      @else
        Belum ada ringkasan dari asisten AI. Angka pada daftar di bawah tetap berlaku tanpanya.
      @endif
    </p>
    <p class="text-xs text-muted" style="margin: 0;">
      Pembanding: aturan ambang tetap (kiriman {{ $overview['baseline']['ceilings']['lonjakan_kiriman'] }}, pesan Pemandu {{ $overview['baseline']['ceilings']['lonjakan_mentor'] }}, penahanan berulang {{ $overview['baseline']['guardHits'] }} kali)
      dan z-score {{ $overview['baseline']['zThreshold'] }} atau lebih, dipakai hanya bila ada {{ $overview['baseline']['minCohort'] }} mahasiswa aktif atau lebih.
      @if ($overview['scannedAt']) Pindai terakhir: {{ $overview['scannedAt'] }} UTC. @endif
    </p>
  </section>

  <section class="panel" style="padding: 18px 20px;" aria-labelledby="judul-usulan">
    <h2 id="judul-usulan" style="font-size: 16px; margin: 0 0 12px;">Usulan untuk ditinjau</h2>
    @forelse ($overview['proposals'] as $p)
      <article style="border-top: 1px solid var(--garis, #ddd); padding: 12px 0;" data-usulan="{{ $p['id'] }}">
        <h3 style="font-size: 14.5px; margin: 0 0 4px;">{{ $kindLabel[$p['kind']] ?? $p['kind'] }} <span class="text-xs text-muted">({{ $statusLabel[$p['status']] ?? $p['status'] }})</span></h3>
        <p class="text-body" style="margin: 0 0 6px; font-size: 13.5px;">
          Pseudonim <span class="font-mono">{{ $p['pseudonym'] }}</span>.
          Jumlah {{ $p['evidence']['count'] ?? 0 }}; rata-rata kelompok {{ $p['evidence']['mean'] ?? 0 }}; z {{ $p['evidence']['z'] ?? 0 }}.
          Terdeteksi oleh {{ $methodLabel[$p['method']] ?? $p['method'] }}.
        </p>
        @if ($p['status'] === 'baru')
          <form method="POST" action="{{ \App\Support\AdminLoginPath::base() }}/pengawas/{{ $p['id'] }}/status" style="display: inline;">
            @csrf
            <input type="hidden" name="status" value="ditinjau" />
            <button type="submit" class="admin-btn">Tandai ditinjau</button>
          </form>
          <form method="POST" action="{{ \App\Support\AdminLoginPath::base() }}/pengawas/{{ $p['id'] }}/status" style="display: inline;">
            @csrf
            <input type="hidden" name="status" value="diabaikan" />
            <button type="submit" class="admin-btn">Abaikan</button>
          </form>
        @endif
        <div style="margin-top: 8px;">
          <label class="text-xs" for="alasan-{{ $p['id'] }}">Alasan membuka data pribadi (dicatat di log audit)</label>
          <input id="alasan-{{ $p['id'] }}" type="text" maxlength="500" style="width: 100%; max-width: 520px;" data-alasan />
          <button type="button" class="admin-btn" data-identitas>Lihat identitas</button>
          <div style="margin-top: 6px;">
            <label class="text-xs" for="kode-{{ $p['id'] }}">Kode autentikator, hanya untuk membaca percakapan (alasan minimal {{ \App\Services\SupervisorService::MIN_REASON_CONVERSATION }} karakter)</label>
            <input id="kode-{{ $p['id'] }}" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" data-kode />
            <button type="button" class="admin-btn" data-percakapan>Baca percakapan</button>
          </div>
          <div class="text-body" style="font-size: 13.5px; margin-top: 6px;" data-hasil role="status" aria-live="polite"></div>
        </div>
      </article>
    @empty
      <p class="text-body">Belum ada usulan. Jalankan pindai untuk memeriksa 24 jam terakhir.</p>
    @endforelse
  </section>
</div>
@endsection

@push('scripts')
<script nonce="{{ \App\Support\Csp::nonce() }}">
  (function () {
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    function post(url, reason, code) {
      return fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'content-type': 'application/json', accept: 'application/json', 'x-csrf-token': token },
        body: JSON.stringify({ reason: reason, totp_code: code })
      }).then(function (r) { return r.json(); });
    }
    document.querySelectorAll('[data-usulan]').forEach(function (box) {
      var id = encodeURIComponent(box.getAttribute('data-usulan'));
      var reason = box.querySelector('[data-alasan]');
      var out = box.querySelector('[data-hasil]');
      function show(d, render) {
        out.textContent = '';
        if (!d.ok) { out.textContent = d.message || 'Permintaan ditolak.'; return; }
        render(d);
      }
      var idBtn = box.querySelector('[data-identitas]');
      if (idBtn) idBtn.addEventListener('click', function () {
        post('{{ \App\Support\AdminLoginPath::base() }}/pengawas/' + id + '/identitas', reason.value).then(function (d) {
          show(d, function (x) { out.textContent = x.name + ' (' + x.email + ')'; });
        }).catch(function () { out.textContent = 'Tidak dapat menghubungi peladen.'; });
      });
      var cvBtn = box.querySelector('[data-percakapan]');
      if (cvBtn) cvBtn.addEventListener('click', function () {
        post('{{ \App\Support\AdminLoginPath::base() }}/pengawas/' + id + '/percakapan', reason.value, box.querySelector('[data-kode]').value).then(function (d) {
          show(d, function (x) {
            if (!x.messages.length) { out.textContent = 'Tidak ada pesan.'; return; }
            x.messages.forEach(function (m) {
              var p = document.createElement('p');
              p.textContent = m.at + ' ' + m.role + ': ' + m.content;
              out.appendChild(p);
            });
          });
        }).catch(function () { out.textContent = 'Tidak dapat menghubungi peladen.'; });
      });
    });
  })();
</script>
@endpush
