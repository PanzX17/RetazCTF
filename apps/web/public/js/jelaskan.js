/*
 * Layar Jelaskan: penghitung kalimat langsung (kalimat.js; server tetap yang memutuskan), pengiriman
 * penjelasan, dan mengubahnya menjadi versi baru. Semua teks ditulis dengan textContent. Token CSRF
 * ditambahkan oleh csrf.js. Replay animasi memakai skrip yang sama dengan Pahami.
 */
(function () {
  var root = document.querySelector("[data-jelaskan]");
  var K = window.KancilKalimat;
  if (!root || !K) return;

  var url =
    "/api/challenges/" + encodeURIComponent(root.getAttribute("data-challenge-id")) + "/jelaskan";
  var area = root.querySelector("[data-penjelasan]");
  var counter = root.querySelector("[data-hitung]");
  var warn = root.querySelector("[data-peringatan]");
  var say = root.querySelector("[data-umpan]");
  var primary = root.querySelector("[data-aksi-utama]");
  var editBtn = root.querySelector("[data-ubah]");
  var versionLine = root.querySelector("[data-versi]");
  var versionNumber = root.querySelector("[data-versi-angka]");
  var suggestBtn = root.querySelector("[data-saran]");
  var suggestBox = root.querySelector("[data-saran-kotak]");
  var suggestText = root.querySelector("[data-saran-teks]");
  var suggestUrl = url + "/saran";
  var busy = false;

  function setSay(text, kind) {
    say.textContent = text || "";
    if (kind) say.setAttribute("data-jenis", kind);
    else say.removeAttribute("data-jenis");
  }

  function status() {
    var text = area.value.trim();
    var sentences = K.count(text);
    var chars = text.length;
    counter.textContent = sentences + " kalimat, " + chars + " karakter";
    warn.hidden = sentences <= K.LIMITS.warnAbove;
    return { sentences: sentences, chars: chars };
  }

  function problem(s) {
    if (s.chars > K.LIMITS.maxChars)
      return "Penjelasan paling panjang " + K.LIMITS.maxChars + " karakter.";
    if (s.chars < K.LIMITS.minChars || s.sentences < K.LIMITS.minSentences) {
      return (
        "Tulis minimal " +
        K.LIMITS.minSentences +
        " kalimat (sekarang " +
        s.sentences +
        ") dan " +
        K.LIMITS.minChars +
        " karakter (sekarang " +
        s.chars +
        ")."
      );
    }
    return "";
  }

  function setAction(action, label) {
    primary.setAttribute("data-aksi", action);
    primary.textContent = label;
  }

  async function save() {
    if (busy) return;
    var s = status();
    var message = problem(s);
    if (message) {
      setSay(message, "galat");
      return;
    }

    busy = true;
    primary.disabled = true;
    setSay("Menyimpan penjelasan...", null);
    var data = {};
    var ok = false;
    try {
      var res = await fetch(url, {
        method: "POST",
        credentials: "same-origin",
        headers: { "content-type": "application/json", accept: "application/json" },
        body: JSON.stringify({ explanation: area.value }),
      });
      try {
        data = await res.json();
      } catch (e) {
        data = {};
      }
      ok = res.ok && data.ok !== false;
    } catch (e) {
      data = { message: "Tidak dapat menghubungi peladen. Periksa koneksi Anda lalu coba lagi." };
    }
    busy = false;
    primary.disabled = false;

    if (!ok) {
      setSay(data.message || "Penjelasan belum bisa disimpan. Coba lagi sebentar lagi.", "galat");
      return;
    }

    area.readOnly = true;
    editBtn.hidden = false;
    versionLine.hidden = false;
    versionNumber.textContent = String(data.version);
    setSay(
      data.warning
        ? "Penjelasan tersimpan. Usahakan lebih ringkas pada versi berikutnya."
        : "Penjelasan tersimpan.",
      "ok",
    );
    suggestBox.hidden = true;
    suggestBtn.hidden = false;
    setAction("lanjut", "Selesai, kembali ke Tantangan");
  }

  async function suggest() {
    if (busy) return;
    busy = true;
    suggestBtn.disabled = true;
    setSay("Menyusun saran otomatis...", null);
    var data = {};
    try {
      var res = await fetch(suggestUrl, {
        method: "POST",
        credentials: "same-origin",
        headers: { "content-type": "application/json", accept: "application/json" },
        body: JSON.stringify({ version: Number(versionNumber.textContent) || undefined }),
      });
      try {
        data = await res.json();
      } catch (e) {
        data = {};
      }
    } catch (e) {
      data = { ok: false, message: "Tidak dapat menghubungi peladen. Coba lagi sebentar lagi." };
    }
    busy = false;
    suggestBtn.disabled = false;

    if (data.ok && data.feedback) {
      suggestText.textContent = data.feedback;
      suggestBox.hidden = false;
      suggestBtn.hidden = true;
      setSay("", null);
      return;
    }
    setSay(data.message || "Saran otomatis belum tersedia. Penjelasan Anda tetap tersimpan.", "galat");
  }

  suggestBtn.addEventListener("click", suggest);

  primary.addEventListener("click", function () {
    if (primary.getAttribute("data-aksi") === "lanjut") {
      window.location.assign(root.getAttribute("data-next"));
      return;
    }
    save();
  });

  editBtn.addEventListener("click", function () {
    var used = Number(versionNumber.textContent) || 0;
    if (used >= Number(root.getAttribute("data-versi-maks"))) {
      setSay("Anda sudah memakai semua versi penjelasan untuk tantangan ini.", "galat");
      return;
    }
    area.readOnly = false;
    area.focus();
    setSay("", null);
    setAction("kirim", "Kirim perubahan");
  });

  area.addEventListener("input", status);
  status();
})();
