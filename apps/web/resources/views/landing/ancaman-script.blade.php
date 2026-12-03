<script>
  (function() {
    var refreshBtn = document.getElementById("refresh-threats-btn");
    var refreshIcon = document.getElementById("refresh-icon");
    var container = document.getElementById("threat-feed-container");
    var newsSection = document.getElementById("berita-siber");

    // Delegasi klik akordion kartu berita interaktif
    if (container) {
      container.addEventListener("click", function(e) {
        if (e.target.closest("a")) return;

        var card = e.target.closest(".kancil-news-card");
        if (!card) return;

        var isExpanded = card.classList.contains("is-expanded");
        var textEl = card.querySelector(".expand-btn-text");

        if (isExpanded) {
          card.classList.remove("is-expanded");
          card.setAttribute("aria-expanded", "false");
          if (textEl) textEl.textContent = "Buka Detail Insiden & Remediasi";
        } else {
          card.classList.add("is-expanded");
          card.setAttribute("aria-expanded", "true");
          if (textEl) textEl.textContent = "Tutup Detail Analisis";
        }
      });

      // Dukungan aksesibilitas keyboard (Enter atau Spasi)
      container.addEventListener("keydown", function(e) {
        if (e.key === "Enter" || e.key === " ") {
          if (e.target.closest("a")) return;
          var card = e.target.closest(".kancil-news-card");
          if (card && e.target === card) {
            e.preventDefault();
            card.click();
          }
        }
      });
    }

    if (refreshBtn && container) {
      refreshBtn.addEventListener("click", async function() {
        refreshBtn.disabled = true;
        if (refreshIcon) refreshIcon.classList.add("spin-anim");

        try {
          var res = await fetch("/api/threat-intelligence");
          var data = await res.json();
          if (data && data.ok && Array.isArray(data.items)) {
            renderThreatItems(data.items);
          }
        } catch (e) {
          console.warn("Gagal menyegarkan buletin intelijen ancaman:", e);
        } finally {
          refreshBtn.disabled = false;
          if (refreshIcon) refreshIcon.classList.remove("spin-anim");
        }
      });
    }

    function renderThreatItems(items) {
      container.innerHTML = "";
      items.forEach(function(item, index) {
        var isKritis = item.severity === "Kritis";
        var isFirst = index === 0;
        var article = document.createElement("article");
        article.className = "kancil-news-card " + (isKritis ? "kancil-news-card-critical" : "kancil-news-card-high") + (isFirst ? " is-expanded" : "");
        article.tabIndex = 0;
        article.setAttribute("role", "button");
        article.setAttribute("aria-expanded", isFirst ? "true" : "false");

        var topDiv = document.createElement("div");
        topDiv.style.display = "flex";
        topDiv.style.flexDirection = "column";
        topDiv.style.gap = "14px";

        var header = document.createElement("div");
        header.style.display = "flex";
        header.style.justifyContent = "space-between";
        header.style.alignItems = "flex-start";
        header.style.gap = "10px";
        header.style.flexWrap = "wrap";

        var sevBadge = isKritis
          ? '<span class="stamp-badge v2-sev v2-sev--kritis">Keparahan: Kritis</span>'
          : '<span class="stamp-badge v2-sev v2-sev--tinggi">Keparahan: ' + escapeHtml(item.severity) + '</span>';

        var updateBadge = isFirst
          ? '<span class="stamp-badge font-mono v2-sev v2-sev--update">Update Baru</span>'
          : '';

        header.innerHTML =
          '<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">' +
            updateBadge +
            sevBadge +
            '<span class="stamp-badge font-mono" style="font-size: 12px;">' + escapeHtml(item.owasp_category) + '</span>' +
            (item.cve_id ? '<span class="stamp-badge font-mono" style="font-size: 12px; background: var(--kertas-3);">' + escapeHtml(item.cve_id) + '</span>' : '') +
          '</div>' +
          '<span class="text-xs text-muted font-mono" style="font-size: 12.5px;">' + escapeHtml(item.published_at) + '</span>';

        var title = document.createElement("h3");
        title.className = "kancil-news-card-title";
        title.textContent = item.title;

        var expandBtn = document.createElement("div");
        expandBtn.className = "kancil-news-expand-btn";
        expandBtn.innerHTML =
          '<span class="expand-btn-text">' + (isFirst ? "Tutup Detail Analisis" : "Buka Detail Insiden &amp; Remediasi") + '</span>' +
          '<svg class="kancil-news-expand-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">' +
            '<path d="m6 9 6 6 6-6"/>' +
          '</svg>';

        topDiv.appendChild(header);
        topDiv.appendChild(title);
        topDiv.appendChild(expandBtn);
        article.appendChild(topDiv);

        var detailWrapper = document.createElement("div");
        detailWrapper.className = "kancil-news-detail-wrapper";

        var detailContent = document.createElement("div");
        detailContent.className = "kancil-news-detail-content";

        var summary = document.createElement("p");
        summary.className = "kancil-news-card-desc";
        summary.textContent = item.summary;

        var metaBox = document.createElement("div");
        metaBox.className = "kancil-news-meta-box";
        metaBox.innerHTML =
          '<div style="display: flex; gap: 8px;">' +
            '<strong style="color: var(--tinta); flex-shrink: 0;">Dampak:</strong> ' +
            '<span style="color: var(--tinta-2);">' + escapeHtml(item.impact) + '</span>' +
          '</div>' +
          '<div style="display: flex; gap: 8px;">' +
            '<strong style="color: var(--tinta); flex-shrink: 0;">Mitigasi:</strong> ' +
            '<span style="color: var(--tinta-2);">' + escapeHtml(item.mitigation) + '</span>' +
          '</div>';

        var btmDiv = document.createElement("div");
        btmDiv.style.display = "flex";
        btmDiv.style.justifyContent = "space-between";
        btmDiv.style.alignItems = "center";
        btmDiv.style.paddingTop = "14px";
        btmDiv.style.borderTop = "1px solid var(--garis)";
        btmDiv.style.marginTop = "4px";
        btmDiv.style.gap = "12px";
        btmDiv.style.flexWrap = "wrap";

        if (item.related_challenge_id) {
          btmDiv.innerHTML =
            '<span class="text-xs text-muted font-mono" style="font-size: 12px;">' + escapeHtml(item.source) + '</span>' +
            '<a href="/tantangan/' + escapeHtml(item.related_challenge_id) + '" class="v2-btn v2-btn--dashboard" onclick="event.stopPropagation();">' +
              '<span>Praktikkan Remediasi</span>' +
              '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">' +
                '<path d="M5 12h14M12 5l7 7-7 7"/>' +
              '</svg>' +
            '</a>';
        } else {
          btmDiv.innerHTML = '<span class="text-xs text-muted font-mono" style="font-size: 12px;">' + escapeHtml(item.source) + '</span>';
        }

        detailContent.appendChild(summary);
        detailContent.appendChild(metaBox);
        detailContent.appendChild(btmDiv);
        detailWrapper.appendChild(detailContent);

        article.appendChild(detailWrapper);
        container.appendChild(article);
      });
    }

    function escapeHtml(str) {
      if (!str) return "";
      return String(str)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
    }

    // Animasi Gulir & Mode Waspada Ancaman Siber (#berita-siber)
    if ("IntersectionObserver" in window) {
      if (newsSection) {
        var alertObserver = new IntersectionObserver(function(entries) {
          entries.forEach(function(entry) {
            if (entry.isIntersecting) {
              newsSection.classList.add("is-alert-active");
            } else {
              newsSection.classList.remove("is-alert-active");
            }
          });
        }, { threshold: 0.12, rootMargin: "-30px 0px -30px 0px" });

        alertObserver.observe(newsSection);
      }

      // Scroll Reveal umum untuk komponen landing
      var revealObserver = new IntersectionObserver(function(entries) {
        entries.forEach(function(entry) {
          if (entry.isIntersecting) {
            entry.target.classList.add("is-revealed");
            revealObserver.unobserve(entry.target);
          }
        });
      }, { threshold: 0.08 });

      document.querySelectorAll(".kancil-reveal").forEach(function(el) {
        revealObserver.observe(el);
      });
    } else {
      if (newsSection) newsSection.classList.add("is-alert-active");
      document.querySelectorAll(".kancil-reveal").forEach(function(el) {
        el.classList.add("is-revealed");
      });
    }
  })();
</script>
