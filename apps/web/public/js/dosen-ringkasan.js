/*
 * Halaman dosen: ringkasan kelas dari asisten AI, pembanding aturan ambang, dan draf umpan balik.
 * Semua teks ditulis dengan textContent. Token CSRF ditambahkan oleh csrf.js.
 */
(function () {
  var root = document.querySelector("[data-dosen-ringkasan]");
  if (!root) return;
  var classId = encodeURIComponent(root.getAttribute("data-class-id"));
  var say = root.querySelector("[data-ringkasan]");
  var detail = root.querySelector("[data-rincian]");
  var makeBtn = root.querySelector("[data-buat]");
  var ruleKet = root.querySelector("[data-aturan-ket]");
  var ruleBox = root.querySelector("[data-aturan]");
  var draftBox = root.querySelector("[data-draf]");
  var STATUS = { draf: "Menunggu keputusan", disetujui: "Disetujui", ditolak: "Ditolak" };

  function el(tag, text, attrs) {
    var node = document.createElement(tag);
    if (text) node.textContent = text;
    Object.keys(attrs || {}).forEach(function (k) {
      node.setAttribute(k, attrs[k]);
    });
    return node;
  }

  function list(items) {
    var ul = el("ul", null, { class: "modul-teks" });
    items.forEach(function (t) {
      ul.appendChild(el("li", t));
    });
    return ul;
  }

  async function send(method, url, body) {
    var res = await fetch(url, {
      method: method,
      credentials: "same-origin",
      headers: { "content-type": "application/json", accept: "application/json" },
      body: body ? JSON.stringify(body) : undefined,
    });
    return res.json();
  }

  function renderSummary(s) {
    detail.textContent = "";
    if (!s) {
      say.textContent = "Belum ada ringkasan untuk kelas ini.";
      return;
    }
    say.textContent = (s.simulated ? "(Simulasi: layanan AI sungguhan sedang tidak aktif.) " : "") + s.ringkasan;
    if (s.tertinggal.length) {
      detail.appendChild(el("h3", "Mahasiswa yang perlu diperhatikan"));
      detail.appendChild(list(s.tertinggal.map(function (i) { return i.student + ": " + i.alasan; })));
    }
    if (s.tersulit.length) {
      detail.appendChild(el("h3", "Tantangan tersulit"));
      detail.appendChild(list(s.tersulit.map(function (i) { return i.tantangan + ": " + i.alasan; })));
    }
    if (s.kesalahpahaman.length) {
      detail.appendChild(el("h3", "Kesalahpahaman yang sering muncul"));
      detail.appendChild(list(s.kesalahpahaman));
    }
  }

  function renderRule(rule) {
    ruleKet.textContent =
      "Aturan sederhana tanpa AI: salah " + rule.threshold.wrong + " kali atau lebih pada satu tantangan, atau tidak aktif " +
      rule.threshold.idleDays + " hari. Bandingkan dengan daftar dari AI di atas.";
    ruleBox.textContent = "";
    if (!rule.students.length) {
      ruleBox.appendChild(el("p", "Tidak ada mahasiswa yang memenuhi aturan ini.", { class: "modul-teks" }));
      return;
    }
    ruleBox.appendChild(list(rule.students.map(function (r) { return r.student + ": " + r.reasons.join("; "); })));
  }

  function renderDrafts(s) {
    draftBox.textContent = "";
    var drafts = s ? s.drafts : [];
    if (!drafts.length) {
      draftBox.appendChild(el("p", "Belum ada draf umpan balik.", { class: "modul-teks" }));
      return;
    }
    drafts.forEach(function (d) {
      var box = el("article", null, { class: "modul-kartu-ringkas", "data-draf-id": d.id });
      box.appendChild(el("h3", d.student));
      box.appendChild(el("p", d.body, { class: "modul-teks" }));
      var note = el("span", STATUS[d.status] || d.status, { class: "modul-catatan", role: "status" });
      box.appendChild(note);
      if (d.status === "draf") {
        [["setuju", "Setujui"], ["tolak", "Tolak"]].forEach(function (a) {
          var b = el("button", a[1], { type: "button", class: "btn-secondary btn-sm" });
          b.addEventListener("click", async function () {
            b.disabled = true;
            try {
              var r = await send("POST", "/api/umpan-balik/" + encodeURIComponent(d.id) + "/keputusan", { keputusan: a[0] });
              if (r.ok) load();
              else note.textContent = r.message || "Keputusan belum tersimpan.";
            } catch (e) {
              note.textContent = "Tidak dapat menghubungi peladen.";
            }
            b.disabled = false;
          });
          box.appendChild(b);
        });
      }
      draftBox.appendChild(box);
    });
  }

  async function load() {
    try {
      var r = await fetch("/api/classes/" + classId + "/ringkasan", { credentials: "same-origin", headers: { accept: "application/json" } });
      var d = await r.json();
      if (!d.ok) throw new Error();
      renderSummary(d.summary);
      renderRule(d.rule);
      renderDrafts(d.summary);
    } catch (e) {
      say.textContent = "Ringkasan belum dapat dimuat.";
    }
  }

  makeBtn.addEventListener("click", async function () {
    makeBtn.disabled = true;
    say.textContent = "Menyusun ringkasan...";
    try {
      var d = await send("POST", "/api/classes/" + classId + "/ringkasan");
      if (d.ok) {
        renderSummary(d.summary);
        renderRule(d.rule);
        renderDrafts(d.summary);
      } else {
        say.textContent = d.message || "Ringkasan belum dapat dibuat.";
      }
    } catch (e) {
      say.textContent = "Tidak dapat menghubungi peladen.";
    }
    makeBtn.disabled = false;
  });

  load();
})();
