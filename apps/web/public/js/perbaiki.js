/*
 * Layar Perbaiki: mahasiswa mengedit kode, peramban membuat unified diff dari perbedaannya (diff.js), dan
 * diff dikirim ke endpoint verifikasi yang sama seperti sebelumnya. Hasil ditampilkan berurutan: uji eksploit,
 * lalu uji fungsi, lalu umpan balik. Semua teks ditulis dengan textContent. Token CSRF ditambahkan oleh csrf.js.
 */
(function () {
  var root = document.querySelector("[data-perbaiki]");
  var Diff = window.KancilDiff;
  if (!root || !Diff) return;

  var base = "/api/challenges/" + encodeURIComponent(root.getAttribute("data-challenge-id"));
  var editor = root.querySelector("[data-kode]");
  var gutter = root.querySelector("[data-nomor]");
  var diffBox = root.querySelector("[data-diff]");
  var stats = root.querySelector("[data-statistik]");
  var resetBtn = root.querySelector("[data-kembalikan]");
  var primary = root.querySelector("[data-aksi-utama]");
  var say = root.querySelector("[data-umpan]");
  var feedback = root.querySelector("[data-umpan-hasil]");
  var points = root.querySelector("[data-poin]");
  var pointsValue = root.querySelector("[data-poin-angka]");
  var path = editor.getAttribute("data-path");
  var original = editor.defaultValue;
  var current = "";
  var tooBig = false;
  var busy = false;

  function setSay(text, kind) {
    say.textContent = text || "";
    if (kind) say.setAttribute("data-jenis", kind);
    else say.removeAttribute("data-jenis");
  }

  function renderGutter() {
    var n = editor.value.split("\n").length;
    var numbers = new Array(n);
    for (var i = 0; i < n; i++) numbers[i] = String(i + 1);
    gutter.textContent = numbers.join("\n");
    gutter.scrollTop = editor.scrollTop;
  }

  function line(cls, text) {
    var span = document.createElement("span");
    span.className = cls;
    span.textContent = text === "" ? " " : text;
    diffBox.appendChild(span);
  }

  function renderDiff() {
    current = Diff.unifiedDiff(path, original, editor.value);
    while (diffBox.firstChild) diffBox.removeChild(diffBox.firstChild);
    tooBig = current === null;

    if (tooBig) {
      stats.textContent = "Berkas terlalu besar untuk membuat pratinjau perubahan.";
      return;
    }
    if (current === "") {
      stats.textContent = "Belum ada perubahan.";
      return;
    }

    var s = Diff.summarize(current);
    var over = s.lines > Diff.LIMITS.maxLines || s.bytes > Diff.LIMITS.maxBytes;
    stats.textContent =
      s.removed +
      " baris dihapus, " +
      s.added +
      " baris ditambah. " +
      s.lines +
      " dari " +
      Diff.LIMITS.maxLines +
      " baris diff" +
      (over ? ". Melebihi batas, kurangi perubahan sebelum verifikasi." : ".");

    current.split("\n").forEach(function (text, i, all) {
      if (i === all.length - 1 && text === "") return;
      var cls =
        text.indexOf("@@") === 0
          ? "pb-hunk"
          : text.charAt(0) === "+" && text.indexOf("+++") !== 0
            ? "pb-tambah"
            : text.charAt(0) === "-" && text.indexOf("---") !== 0
              ? "pb-hapus"
              : "";
      line(cls, text);
    });
  }

  function onEdit() {
    renderGutter();
    renderDiff();
  }

  function setResult(key, passed, summary) {
    var li = root.querySelector('[data-uji="' + key + '"]');
    if (!li) return;
    li.setAttribute("data-hasil", passed ? "lulus" : "gagal");
    li.querySelector("[data-hasil-teks]").textContent = (passed ? "Lulus: " : "Gagal: ") + summary;
  }

  async function verify() {
    if (busy) return;
    if (tooBig) {
      setSay("Berkas terlalu besar untuk diverifikasi dari layar ini.", "galat");
      return;
    }
    if (!current) {
      setSay("Ubah kodenya dulu sebelum verifikasi.", "galat");
      return;
    }
    var s = Diff.summarize(current);
    if (s.lines > Diff.LIMITS.maxLines || s.bytes > Diff.LIMITS.maxBytes) {
      setSay(
        "Perubahan melebihi batas " +
          Diff.LIMITS.maxLines +
          " baris diff atau 10 KB. Kurangi perubahan Anda.",
        "galat",
      );
      return;
    }

    busy = true;
    primary.disabled = true;
    setSay("Menjalankan pengujian di sandbox tanpa jaringan...", null);
    var data = {};
    var ok = false;
    try {
      var res = await fetch(base + "/analysis/submit", {
        method: "POST",
        credentials: "same-origin",
        headers: { "content-type": "application/json", accept: "application/json" },
        body: JSON.stringify({ submission_type: "patch", target_file: path, patch_diff: current }),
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

    if (!ok || !data.exploitTest) {
      setSay(
        data.message || "Perbaikan belum bisa diverifikasi. Coba lagi sebentar lagi.",
        "galat",
      );
      return;
    }

    // Urutan tampil mengikuti urutan pengujian: eksploit, lalu fungsi, lalu umpan balik.
    setResult("eksploit", Boolean(data.exploitTest.passed), data.exploitTest.summary || "");
    setResult(
      "fungsi",
      Boolean(data.functionalTest && data.functionalTest.passed),
      (data.functionalTest && data.functionalTest.summary) || "",
    );
    feedback.textContent = data.feedback || "";

    if (data.passed) {
      setSay("Perbaikan lulus verifikasi.", "ok");
      if (points) points.hidden = false;
      if (pointsValue && typeof data.pointsAwarded === "number")
        pointsValue.textContent = String(data.pointsAwarded);
      primary.setAttribute("data-aksi", "lanjut");
      primary.textContent = "Lanjut ke Jelaskan";
      if (helpBtn) helpBtn.hidden = true;
      if (helpText) helpText.hidden = true;
      root.querySelectorAll("[data-lewati], [data-lewati-catatan]").forEach(function (el) {
        el.hidden = true;
      });
    } else {
      if (helpBtn) helpBtn.hidden = false;
      setSay(
        data.status === "rejected"
          ? "Patch ditolak."
          : "Perbaikan belum lulus. Ubah kodenya lalu verifikasi lagi.",
        "galat",
      );
    }
  }

  var helpBtn = root.querySelector("[data-bantuan-gagal]");
  var helpText = root.querySelector("[data-bantuan-teks]");
  var helpBusy = false;
  if (helpBtn && helpText) {
    helpBtn.addEventListener("click", async function () {
      if (helpBusy) return;
      helpBusy = true;
      helpBtn.disabled = true;
      helpText.hidden = false;
      helpText.textContent = "Menyusun penjelasan...";
      var data = {};
      try {
        var res = await fetch(
          "/api/challenges/" + encodeURIComponent(root.getAttribute("data-challenge-id")) + "/perbaiki/bantuan",
          {
            method: "POST",
            credentials: "same-origin",
            headers: { "content-type": "application/json", accept: "application/json" },
            body: "{}",
          },
        );
        try {
          data = await res.json();
        } catch (e) {
          data = {};
        }
      } catch (e) {
        data = {};
      }
      helpBusy = false;
      helpBtn.disabled = false;
      helpText.textContent =
        data.message || "Bantuan otomatis belum tersedia. Baca hasil uji di atas dan coba lagi.";
    });
  }

  primary.addEventListener("click", function () {
    if (primary.getAttribute("data-aksi") === "lanjut") {
      window.location.assign(root.getAttribute("data-next"));
      return;
    }
    verify();
  });

  resetBtn.addEventListener("click", function () {
    editor.value = original;
    onEdit();
    setSay("Kode dikembalikan ke keadaan awal.", null);
    editor.focus();
  });

  editor.addEventListener("input", onEdit);
  editor.addEventListener("scroll", function () {
    gutter.scrollTop = editor.scrollTop;
  });

  onEdit();
})();
