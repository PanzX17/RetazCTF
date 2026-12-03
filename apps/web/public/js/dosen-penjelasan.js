/*
 * Halaman dosen: penjelasan mahasiswa beserta saran AI, keputusan dosen, dan kesepakatan (kappa).
 * Semua teks ditulis dengan textContent. Token CSRF ditambahkan oleh csrf.js.
 */
(function () {
  var root = document.querySelector("[data-dosen-penjelasan]");
  if (!root) return;
  var classId = encodeURIComponent(root.getAttribute("data-class-id"));
  var list = root.querySelector("[data-daftar]");
  var kappaBox = root.querySelector("[data-kappa]");
  var say = root.querySelector("[data-umpan]");
  var ITEMS = [
    ["konsep", "Konsep"],
    ["dampak", "Dampak"],
    ["mitigasi", "Mitigasi"],
  ];

  function el(tag, text, attrs) {
    var node = document.createElement(tag);
    if (text) node.textContent = text;
    Object.keys(attrs || {}).forEach(function (k) {
      node.setAttribute(k, attrs[k]);
    });
    return node;
  }

  function fmt(v) {
    return v === null || v === undefined ? "belum terdefinisi" : Number(v).toFixed(2);
  }

  async function getJson(url) {
    var res = await fetch(url, { credentials: "same-origin", headers: { accept: "application/json" } });
    return res.json();
  }

  async function loadKappa() {
    try {
      var d = await getJson("/api/classes/" + classId + "/penjelasan/kappa");
      if (!d.ok) throw new Error();
      kappaBox.textContent =
        d.pairs +
        " pasang dinilai. Kappa gabungan: " +
        fmt(d.kappa.overall) +
        ". Konsep " +
        fmt(d.kappa.konsep) +
        ", dampak " +
        fmt(d.kappa.dampak) +
        ", mitigasi " +
        fmt(d.kappa.mitigasi) +
        ". " +
        d.note;
    } catch (e) {
      kappaBox.textContent = "Kesepakatan belum dapat dimuat.";
    }
  }

  function card(item) {
    var box = el("article", null, { class: "modul-kartu-ringkas", "data-evaluasi": item.evaluationId });
    box.appendChild(el("h3", "Mahasiswa " + item.student.slice(0, 8) + " · " + item.challengeId + " · versi " + item.version));
    box.appendChild(el("p", item.explanation, { class: "modul-teks" }));
    var ai = item.ai;
    box.appendChild(
      el(
        "p",
        "Saran AI" + (item.simulated ? " (simulasi)" : "") + ": konsep " + ai.konsep + ", dampak " + ai.dampak + ", mitigasi " + ai.mitigasi + ". " + item.aiFeedback,
        { class: "modul-catatan" },
      ),
    );

    var form = el("form", null, { class: "modul-form", novalidate: "" });
    var selects = {};
    ITEMS.forEach(function (it) {
      var id = "s-" + item.evaluationId + "-" + it[0];
      form.appendChild(el("label", it[1], { for: id }));
      var sel = el("select", null, { id: id, class: "form-select" });
      [0, 1, 2].forEach(function (n) {
        var o = el("option", String(n), { value: String(n) });
        sel.appendChild(o);
      });
      sel.value = String(item.lecturer ? item.lecturer[it[0]] : ai[it[0]]);
      selects[it[0]] = sel;
      form.appendChild(sel);
    });
    var btn = el("button", item.lecturer ? "Ubah keputusan" : "Simpan keputusan", { type: "button", class: "btn-secondary btn-sm" });
    var note = el("span", item.lecturer ? "Keputusan tersimpan." : "Belum diputuskan.", { class: "modul-catatan", role: "status" });
    btn.addEventListener("click", async function () {
      btn.disabled = true;
      var body = {};
      ITEMS.forEach(function (it) {
        body[it[0]] = Number(selects[it[0]].value);
      });
      try {
        var res = await fetch("/api/penjelasan/" + encodeURIComponent(item.evaluationId) + "/keputusan", {
          method: "POST",
          credentials: "same-origin",
          headers: { "content-type": "application/json", accept: "application/json" },
          body: JSON.stringify(body),
        });
        var d = await res.json();
        note.textContent = d.ok ? "Keputusan tersimpan." : d.message || "Keputusan belum tersimpan.";
        if (d.ok) loadKappa();
      } catch (e) {
        note.textContent = "Tidak dapat menghubungi peladen.";
      }
      btn.disabled = false;
    });
    form.appendChild(btn);
    form.appendChild(note);
    box.appendChild(form);
    return box;
  }

  async function load() {
    try {
      var d = await getJson("/api/classes/" + classId + "/penjelasan");
      if (!d.ok) throw new Error();
      list.textContent = "";
      if (d.items.length === 0) {
        say.textContent = "Belum ada penjelasan dengan saran otomatis di kelas ini.";
        return;
      }
      d.items.forEach(function (item) {
        list.appendChild(card(item));
      });
    } catch (e) {
      say.textContent = "Daftar penjelasan belum dapat dimuat.";
    }
  }

  load();
  loadKappa();
})();
