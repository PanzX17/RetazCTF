/*
 * Layar Lab, zona Bantuan: petunjuk berurutan (tantangan bawaan dan tugas) dan panel Pemandu.
 * Petunjuk dibuka oleh mahasiswa sendiri dengan dua klik (klik pertama hanya menampilkan pengurang poin).
 * Pemandu tidak pernah membuka petunjuk dan tidak menerima isi bilik: hanya teks yang diketik mahasiswa.
 * Semua teks ditulis dengan textContent. Token CSRF ditambahkan oleh csrf.js.
 */
(function () {
  var root = document.querySelector("[data-lab]");
  if (!root) return;

  var base = "/api/challenges/" + encodeURIComponent(root.getAttribute("data-challenge-id"));
  var taskMode = root.getAttribute("data-mode") !== "lab";
  var NAMES = { 1: "Konsep", 2: "Arah", 3: "Langkah" };

  async function call(path, method, body) {
    try {
      var res = await fetch(base + path, {
        method: method,
        credentials: "same-origin",
        headers: { "content-type": "application/json", accept: "application/json" },
        body: body ? JSON.stringify(body) : undefined,
      });
      var data = null;
      try {
        data = await res.json();
      } catch (e) {
        data = null;
      }
      return { ok: res.ok && data && data.ok !== false, status: res.status, data: data || {} };
    } catch (e) {
      return {
        ok: false,
        status: 0,
        data: { message: "Tidak dapat menghubungi peladen. Periksa koneksi Anda lalu coba lagi." },
      };
    }
  }

  function node(tag, className, text) {
    var el = document.createElement(tag);
    if (className) el.className = className;
    if (text !== undefined) el.textContent = text;
    return el;
  }

  // ---- Petunjuk ----
  var list = root.querySelector("[data-petunjuk-daftar]");
  var info = root.querySelector("[data-petunjuk-info]");
  var hintStatus = root.querySelector("[data-petunjuk-status]");
  var confirmTimer = null;

  function say(el, text, kind) {
    if (!el) return;
    el.textContent = text || "";
    if (kind) el.setAttribute("data-jenis", kind);
    else el.removeAttribute("data-jenis");
  }

  function resetConfirm(btn) {
    if (!btn) return;
    btn.removeAttribute("data-konfirmasi");
    btn.textContent = "Buka petunjuk " + btn.getAttribute("data-level");
  }

  function buildRow(h) {
    var li = node("li", "lab-petunjuk");
    li.setAttribute("data-petunjuk", String(h.level));
    li.setAttribute("data-terbuka", h.unlocked ? "true" : "false");

    var head = node("div", "lab-petunjuk-kepala");
    head.appendChild(
      node("strong", "", "Petunjuk " + h.level + " · " + (NAMES[h.level] || "Tingkat " + h.level)),
    );
    head.appendChild(node("span", "lab-pengurang", "mengurangi " + h.deductionPercent + "% poin"));
    li.appendChild(head);

    if (h.unlocked) {
      var p = node("p", "modul-teks", h.text || "");
      p.setAttribute("data-petunjuk-teks", "");
      li.appendChild(p);
    } else {
      var btn = node("button", "btn-secondary", "Buka petunjuk " + h.level);
      btn.type = "button";
      btn.setAttribute("data-buka-petunjuk", "");
      btn.setAttribute("data-level", String(h.level));
      btn.setAttribute("data-pengurang", String(h.deductionPercent));
      btn.disabled = !h.canUnlock;
      li.appendChild(btn);
      if (!h.canUnlock) {
        var note = node("span", "lab-catatan", "Buka petunjuk sebelumnya lebih dulu.");
        note.setAttribute("data-petunjuk-catatan", "");
        li.appendChild(note);
      }
    }
    return li;
  }

  function renderHints(hints) {
    if (!list) return;
    while (list.firstChild) list.removeChild(list.firstChild);
    (hints || []).forEach(function (h) {
      list.appendChild(buildRow(h));
    });
  }

  function markOpened(level, text) {
    var li = list.querySelector('[data-petunjuk="' + level + '"]');
    if (li) {
      li.setAttribute("data-terbuka", "true");
      var btn = li.querySelector("[data-buka-petunjuk]");
      if (btn) btn.remove();
      var note = li.querySelector("[data-petunjuk-catatan]");
      if (note) note.remove();
      var p = node("p", "modul-teks", text || "");
      p.setAttribute("data-petunjuk-teks", "");
      li.appendChild(p);
    }
    var next = list.querySelector('[data-petunjuk="' + (level + 1) + '"]');
    if (next) {
      var nextBtn = next.querySelector("[data-buka-petunjuk]");
      if (nextBtn) nextBtn.disabled = false;
      var nextNote = next.querySelector("[data-petunjuk-catatan]");
      if (nextNote) nextNote.remove();
    }
  }

  async function unlock(btn) {
    var level = Number(btn.getAttribute("data-level"));
    var path = taskMode
      ? "/tasks/" + encodeURIComponent(root.getAttribute("data-tugas-id")) + "/hints/unlock"
      : "/hints/unlock";
    btn.disabled = true;
    var r = await call(path, "POST", { level: level });
    if (!r.ok || !r.data.hint) {
      btn.disabled = false;
      resetConfirm(btn);
      say(hintStatus, r.data.message || "Petunjuk belum bisa dibuka.", "galat");
      return;
    }
    markOpened(level, r.data.hint.text);
    say(hintStatus, "Petunjuk " + level + " dibuka.", "ok");
    var points = taskMode ? r.data.hint.projectedPoints : r.data.hint.projectedScore;
    if (typeof points === "number") {
      var target = taskMode
        ? root.querySelector("[data-tugas-poin]")
        : root.querySelector("[data-skor-maks]");
      if (target) target.textContent = String(points);
    }
  }

  if (list) {
    list.addEventListener("click", function (e) {
      var btn = e.target.closest("[data-buka-petunjuk]");
      if (!btn || btn.disabled) return;
      if (!btn.hasAttribute("data-konfirmasi")) {
        var open = list.querySelector("[data-konfirmasi]");
        if (open) resetConfirm(open);
        btn.setAttribute("data-konfirmasi", "true");
        btn.textContent =
          "Klik lagi untuk membuka (mengurangi " + btn.getAttribute("data-pengurang") + "% poin)";
        clearTimeout(confirmTimer);
        confirmTimer = setTimeout(function () {
          resetConfirm(btn);
        }, 5000);
        return;
      }
      clearTimeout(confirmTimer);
      unlock(btn);
    });
  }

  // Tugas berganti (jawaban benar): petunjuk ikut berganti ke tugas yang baru terbuka.
  document.addEventListener("lab:tugas", function (e) {
    say(hintStatus, "", null);
    if (!e.detail) {
      renderHints([]);
      if (info) info.textContent = "Semua tugas selesai. Petunjuk tidak diperlukan lagi.";
      return;
    }
    renderHints(e.detail.hints);
  });

  // ---- Pemandu ----
  var form = root.querySelector("[data-form-pemandu]");
  var prompt = root.querySelector("[data-prompt]");
  var sendBtn = root.querySelector("[data-kirim-pemandu]");
  var messages = root.querySelector("[data-pesan]");
  var pStatus = root.querySelector("[data-pemandu-status]");
  var sending = false;

  function addMessage(role, text, rejected) {
    var empty = messages.querySelector("[data-kosong]");
    if (empty) empty.remove();
    var li = node("li", "");
    li.setAttribute("data-peran", role);
    if (rejected) li.setAttribute("data-ditolak", "true");
    li.appendChild(node("span", "lab-pengirim", role === "user" ? "Anda" : "Pemandu"));
    li.appendChild(node("p", "", text));
    messages.appendChild(li);
    messages.scrollTop = messages.scrollHeight;
  }

  async function send() {
    if (sending) return;
    var text = prompt.value.trim();
    if (!text) {
      say(pStatus, "Tulis pertanyaan untuk Pemandu lebih dulu.", "galat");
      return;
    }
    sending = true;
    sendBtn.disabled = true;
    say(pStatus, "Pemandu sedang menyusun jawaban...", null);
    // Hanya teks yang diketik mahasiswa yang dikirim. Isi atau alamat bilik tidak pernah ikut.
    var r = await call("/chat", "POST", { prompt: text });
    if (r.ok && r.data.reply) {
      addMessage("user", text, false);
      addMessage("assistant", r.data.reply, Boolean(r.data.rejected));
      prompt.value = "";
      say(pStatus, "", null);
    } else {
      say(
        pStatus,
        r.data.message || "Pemandu belum bisa dihubungi. Coba lagi sebentar lagi.",
        "galat",
      );
    }
    sending = false;
    sendBtn.disabled = false;
    prompt.focus();
  }

  // Zona Bantuan tersembunyi saat halaman dimuat, jadi riwayat baru bisa digulir ke pesan terakhir saat tab dipilih.
  document.addEventListener("lab:tab", function (e) {
    if (e.detail === "bantuan" && messages) messages.scrollTop = messages.scrollHeight;
  });

  if (form && prompt && sendBtn && messages) {
    messages.scrollTop = messages.scrollHeight;
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      send();
    });
    prompt.addEventListener("keydown", function (e) {
      if (e.key === "Enter" && (e.ctrlKey || e.metaKey)) {
        e.preventDefault();
        send();
      }
    });
  }
})();
