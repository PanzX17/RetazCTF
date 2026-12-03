    <!-- 5. Buletin Intelijen Ancaman & Berita Serangan Siber Terkini (#berita-siber) - Pemisahan Tegas Profil & Berita -->
    <section id="berita-siber" class="v2-block kancil-reveal" data-dash-block aria-labelledby="v2-judul-buletin">
      <div class="v2-news">
        <div class="v2-news-head">
          <div>
            <p class="v2-eyebrow">Buletin kurasi tim {{ config('identitas.nama') }}</p>
            <h2 class="v2-h3" id="v2-judul-buletin">Buletin Serangan Siber &amp; Kerentanan Terkini</h2>
            <p class="v2-dim">Pembaruan berkala analisis insiden eksploitasi dunia nyata dan peringatan kerentanan aplikasi web untuk dipelajari cara mitigasinya di laboratorium {{ config('identitas.nama') }}. Klik judul untuk membuka analisis lengkap dan panduan remediasi.</p>
          </div>

          <button id="refresh-threats-btn" class="v2-btn v2-btn--ghost" type="button">
            <svg id="refresh-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/>
            </svg>
            <span>Segarkan buletin</span>
          </button>
        </div>

        <div id="threat-feed-container" class="kancil-news-grid">
          @foreach ($threats as $index => $item)
            <article class="kancil-news-card {{ $item['severity'] === 'Kritis' ? 'kancil-news-card-critical' : 'kancil-news-card-high' }} {{ $loop->first ? 'is-expanded' : '' }}" tabindex="0" role="button" aria-expanded="{{ $loop->first ? 'true' : 'false' }}">
              <div style="display: flex; flex-direction: column; gap: 14px;">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap;">
                  <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    @if ($loop->first)
                      <span class="stamp-badge font-mono v2-sev v2-sev--update">Update Baru</span>
                    @endif
                    @if ($item['severity'] === 'Kritis')
                      <span class="stamp-badge v2-sev v2-sev--kritis">
                        Keparahan: Kritis
                      </span>
                    @else
                      <span class="stamp-badge v2-sev v2-sev--tinggi">
                        Keparahan: {{ $item['severity'] }}
                      </span>
                    @endif
                    <span class="stamp-badge font-mono" style="font-size: 12px;">{{ $item['owasp_category'] }}</span>
                    @if (!empty($item['cve_id']))
                      <span class="stamp-badge font-mono" style="font-size: 12px; background: var(--kertas-3);">{{ $item['cve_id'] }}</span>
                    @endif
                  </div>
                  <span class="text-xs text-muted font-mono" style="font-size: 12.5px;">{{ $item['published_at'] }}</span>
                </div>

                <h3 class="kancil-news-card-title">
                  {{ $item['title'] }}
                </h3>

                <div class="kancil-news-expand-btn">
                  <span class="expand-btn-text">{{ $loop->first ? 'Tutup Detail Analisis' : 'Buka Detail Insiden & Remediasi' }}</span>
                  <svg class="kancil-news-expand-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m6 9 6 6 6-6"/>
                  </svg>
                </div>
              </div>

              <div class="kancil-news-detail-wrapper">
                <div class="kancil-news-detail-content">
                  <p class="kancil-news-card-desc">
                    {{ $item['summary'] }}
                  </p>

                  <div class="kancil-news-meta-box">
                    <div style="display: flex; gap: 8px;">
                      <strong style="color: var(--tinta); flex-shrink: 0;">Dampak:</strong>
                      <span style="color: var(--tinta-2);">{{ $item['impact'] }}</span>
                    </div>
                    <div style="display: flex; gap: 8px;">
                      <strong style="color: var(--tinta); flex-shrink: 0;">Mitigasi:</strong>
                      <span style="color: var(--tinta-2);">{{ $item['mitigation'] }}</span>
                    </div>
                  </div>

                  <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 14px; border-top: 1px solid var(--garis); margin-top: 4px; gap: 12px; flex-wrap: wrap;">
                    <span class="text-xs text-muted font-mono" style="font-size: 12px;">{{ $item['source'] }}</span>
                    @if (!empty($item['related_challenge_id']))
                      <a href="/tantangan/{{ $item['related_challenge_id'] }}/lanjut" class="v2-btn v2-btn--dashboard" onclick="event.stopPropagation();">
                        <span>Praktikkan Remediasi</span>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                          <path d="M5 12h14M12 5l7 7-7 7"/>
                        </svg>
                      </a>
                    @endif
                  </div>
                </div>
              </div>
            </article>
          @endforeach
        </div>
      </div>
    </section>
