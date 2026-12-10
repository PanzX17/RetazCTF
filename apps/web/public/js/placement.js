/*
 * Tes penempatan: satu pertanyaan per layar. Pertanyaan dan hasil datang dari /api/placement/*; kunci jawaban
 * tidak pernah dikirim ke peramban, jadi tidak ada penilaian di sini. Semua teks dipasang lewat textContent.
 */
(function () {
  var root = document.querySelector("[data-placement]");
  if (!root) return;
  var skipLink = document.querySelector("[data-pl-lewati]");

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
  }

  function api(method, url, body) {
    return fetch(url, {
      method: method,
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: body ? JSON.stringify(body) : undefined,
    }).then(function (res) {
      return res.json().then(function (data) {
        return { ok: res.ok && data.ok, data: data };
      });
    });
  }

  function clear() {
    while (root.firstChild) root.removeChild(root.firstChild);
  }

  function showError(text) {
    var old = root.querySelector(".pl-galat");
    if (old) old.remove();
    var box = el("p", "pl-galat", text);
    box.setAttribute("role", "alert");
    root.appendChild(box);
  }

  function renderQuestion(st) {
    var q = st.question;
    clear();

    var bar = el("div", "k-langkah__jejak");
    var fill = el("div", "k-langkah__isi");
    fill.style.width = Math.round(((st.position - 1) / st.total) * 100) + "%";
    bar.appendChild(fill);
    root.appendChild(bar);
    root.appendChild(el("p", "pl-posisi", "Pertanyaan " + st.position + " dari " + st.total));

    var form = el("form", "k-kartu");
    var group = el("fieldset", "pl-pilihan");
    var legend = el("legend", "pl-judul", q.teks);
    group.appendChild(legend);

    var field = null;
    if (q.jenis === "singkat") {
      field = el("textarea", "k-isian");
      field.rows = 5;
      field.maxLength = q.maks || 400;
      field.required = true;
      field.setAttribute("aria-label", q.teks);
      group.appendChild(field);
      group.appendChild(el("p", "k-redup", "Jawaban ini dibaca layanan AI hanya untuk memberi saran tingkat, lalu tidak disimpan. Mengosongkan atau menjawab singkat tidak apa-apa."));
    } else {
      Object.keys(q.pilihan).forEach(function (key) {
        var label = el("label", "pl-opsi");
        var input = el("input");
        input.type = "radio";
        input.name = "jawaban";
        input.value = key;
        input.required = true;
        label.appendChild(input);
        if (q.jenis === "pilihan_ganda") label.appendChild(el("span", "pl-huruf", key));
        label.appendChild(el("span", "", q.pilihan[key]));
        group.appendChild(label);
      });
    }
    form.appendChild(group);

    var actions = el("div", "pl-aksi");
    var next = el("button", "k-btn k-btn--utama", st.position === st.total ? "Selesai" : "Lanjut");
    next.type = "submit";
    actions.appendChild(next);
    form.appendChild(actions);
    root.appendChild(form);

    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var value = field ? field.value.trim() : (form.querySelector("input:checked") || {}).value;
      if (!value) return;
      next.disabled = true;
      api("POST", "/api/placement/answer", { questionId: q.id, answer: value }).then(function (r) {
        if (!r.ok) {
          next.disabled = false;
          showError(r.data.message || "Jawaban belum bisa disimpan. Coba lagi.");
          return;
        }
        load();
      }).catch(function () {
        next.disabled = false;
        showError("Koneksi gagal. Coba lagi.");
      });
    });

    var first = form.querySelector("input, textarea");
    if (first) first.focus();
  }

  function renderResult(result) {
    clear();
    if (skipLink) skipLink.hidden = true;
    var box = el("div", "k-kartu pl-hasil");
    if (result.skipped) {
      box.appendChild(el("h2", "k-kartu__judul", "Tes dilewati"));
      box.appendChild(el("p", "k-kartu__isi", "Tingkat Anda tetap Pemula. Anda bebas memilih tantangan apa pun di katalog."));
      var only = el("div", "pl-aksi");
      var open = el("a", "k-btn k-btn--utama", "Buka katalog tantangan");
      open.href = "/tantangan";
      only.appendChild(open);
      box.appendChild(only);
      root.appendChild(box);
      return;
    }

    box.appendChild(el("h2", "k-kartu__judul", "Saran tingkat awal"));
    box.appendChild(el("p", "pl-tingkat", "Tingkat " + result.suggestedLevel + ": " + result.suggestedLabel));
    box.appendChild(el("p", "k-kartu__isi", "Anda menjawab benar " + result.correct + " dari " + result.total + " soal pilihan ganda. Ini hanya saran, bukan penilaian. Anda yang memutuskan tingkat awal."));

    var form = el("form", "pl-pilih");
    var group = el("fieldset", "pl-pilihan");
    group.appendChild(el("legend", "pl-sub", "Pilih tingkat yang ingin Anda mulai"));
    var current = result.chosenLevel === null ? result.suggestedLevel : result.chosenLevel;
    result.options.forEach(function (opt) {
      var label = el("label", "pl-opsi");
      var input = el("input");
      input.type = "radio";
      input.name = "tingkat";
      input.value = String(opt.level);
      input.checked = opt.level === current;
      label.appendChild(input);
      label.appendChild(el("span", "pl-huruf", String(opt.level)));
      label.appendChild(el("span", "", opt.label + (opt.suggested ? " (saran)" : "")));
      group.appendChild(label);
    });
    form.appendChild(group);
    form.appendChild(el("p", "k-redup", "Tantangan di tingkat lain tetap bisa dibuka kapan saja dari katalog."));

    var actions = el("div", "pl-aksi");
    var go = el("button", "k-btn k-btn--utama", "Pakai tingkat ini");
    go.type = "submit";
    actions.appendChild(go);
    form.appendChild(actions);
    box.appendChild(form);
    root.appendChild(box);

    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var picked = form.querySelector("input:checked");
      if (!picked) return;
      go.disabled = true;
      api("POST", "/api/placement/choose", { level: parseInt(picked.value, 10) }).then(function (r) {
        if (!r.ok) {
          go.disabled = false;
          showError(r.data.message || "Tingkat belum bisa disimpan. Coba lagi.");
          return;
        }
        window.location.href = "/tantangan";
      }).catch(function () {
        go.disabled = false;
        showError("Koneksi gagal. Coba lagi.");
      });
    });
  }

  function load() {
    api("GET", "/api/placement/state").then(function (r) {
      if (!r.ok) {
        clear();
        showError(r.data.message || "Pertanyaan belum bisa dimuat.");
        return;
      }
      if (r.data.done) renderResult(r.data.result);
      else renderQuestion(r.data);
    }).catch(function () {
      clear();
      showError("Koneksi gagal. Muat ulang halaman.");
    });
  }

  if (skipLink) {
    skipLink.addEventListener("click", function (e) {
      e.preventDefault();
      api("POST", "/api/placement/skip").then(function (r) {
        if (r.ok) window.location.href = "/tantangan";
        else showError(r.data.message || "Belum bisa dilewati. Coba lagi.");
      });
    });
  }

  load();
})();
