{{-- Block 2: four numbers (three when the user is not in a class). Data comes from DashboardSummaryService. --}}
<section class="v2-block" data-dash-block aria-labelledby="v2-judul-ringkasan">
  <h2 class="v2-h3" id="v2-judul-ringkasan">Ringkasan</h2>
  <ul class="v2-kpis">
    <li class="v2-card v2-kpi">
      <span class="v2-kpi__num" data-kpi="selesai">{{ $ringkasan['selesai'] }}</span>
      <span class="v2-kpi__label">Tantangan selesai dari {{ $ringkasan['tersedia'] }} yang tersedia</span>
    </li>
    <li class="v2-card v2-kpi">
      <span class="v2-kpi__num" data-kpi="skor">{{ $ringkasan['totalSkor'] }}</span>
      <span class="v2-kpi__label">Total skor</span>
    </li>
    <li class="v2-card v2-kpi">
      <span class="v2-kpi__num" data-kpi="lencana">{{ $ringkasan['lencana'] }}</span>
      <span class="v2-kpi__label">Lencana</span>
    </li>
    @if (!empty($ringkasan['peringkat']))
      <li class="v2-card v2-kpi">
        <span class="v2-kpi__num" data-kpi="peringkat">{{ $ringkasan['peringkat']['posisi'] }}</span>
        <span class="v2-kpi__label">Peringkat di {{ $ringkasan['peringkat']['kelas'] }}, dari {{ $ringkasan['peringkat']['dari'] }} mahasiswa</span>
      </li>
    @endif
  </ul>
</section>
