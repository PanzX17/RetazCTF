/*
 * Layar Lab (zona Misi dan Bilik). Satu tombol utama yang aksinya mengikuti keadaan:
 * spawn -> flag atau jawab -> lanjut. Semua teks ditulis dengan textContent (tidak ada penyusunan HTML dari teks),
 * dan mematikan bilik memakai konfirmasi dua klik, bukan kotak dialog. Token CSRF ditambahkan oleh csrf.js.
 */
(function () {
  var root = document.querySelector("[data-lab]");
  if (!root) return;

  var base = "/api/challenges/" + encodeURIComponent(root.getAttribute("data-challenge-id"));
  var primary = root.querySelector("[data-aksi-utama]");
  var form = root.querySelector("[data-form]");
  var input = root.querySelector("[data-isian]");
  var feedback = root.querySelector("[data-umpan]");
  var timerEl = root.querySelector("[data-timer]");
  var statusText = root.querySelector("[data-status-teks]");
  var statusDot = root.querySelector("[data-titik]");
  var openLink = root.querySelector("[data-buka-bilik]");
  var extendBtn = root.querySelector("[data-perpanjang]");
  var killBtn = root.querySelector("[data-matikan]");
  var kotakLink = root.querySelector("[data-buka-kotak]");
  var kotakPick = root.querySelector("[data-kotak-pilih]");
  var kotakBox = root.querySelector("[data-pakai-kotak]");
  var busy = false;
  var remaining = Number(timerEl ? timerEl.getAttribute("data-sisa-detik") : 0) || 0;
  var interval = null;
  var killTimer = null;

  function say(text, kind) {
    if (!feedback) return;
    feedback.textContent = text || "";
    if (kind) feedback.setAttribute("data-jenis", kind);
    else feedback.removeAttribute("data-jenis");
  }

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

  function setAction(action, label) {
    primary.setAttribute("data-aksi", action);
    primary.textContent = label;
    primary.disabled = false;
    if (form) form.hidden = action === "lanjut";
    if (input) input.disabled = action === "spawn";
  }

  function pad(n) {
    return n < 10 ? "0" + n : String(n);
  }

  function showTime() {
    if (timerEl)
      timerEl.textContent =
        remaining > 0 ? pad(Math.floor(remaining / 60)) + ":" + pad(remaining % 60) : "00:00";
  }

  function setBilik(running, minutes) {
    if (statusDot) statusDot.classList.toggle("is-aktif", running);
    if (statusText) {
      statusText.textContent = running
        ? "berjalan, sisa " + minutes + " menit"
        : "belum ada bilik aktif";
    }
    [openLink, extendBtn, killBtn].forEach(function (el) {
      if (el) el.hidden = !running;
    });
    if (kotakPick) kotakPick.hidden = running;
    if (!running && kotakLink) kotakLink.hidden = true;
    if (!running && timerEl) timerEl.textContent = "-";
  }

  function stopTimer() {
    if (interval) clearInterval(interval);
    interval = null;
  }

  function startTimer(seconds) {
    stopTimer();
    remaining = seconds;
    showTime();
    interval = setInterval(function () {
      remaining -= 1;
      showTime();
      if (remaining > 0) {
        if (statusText)
          statusText.textContent = "berjalan, sisa " + Math.ceil(remaining / 60) + " menit";
        return;
      }
      stopTimer();
      setBilik(false, 0);
      if (primary.getAttribute("data-aksi") === "flag") setAction("spawn", "Jalankan bilik");
      say("Waktu bilik habis. Jalankan bilik lagi untuk melanjutkan.", "galat");
    }, 1000);
  }

  function renderTask(list) {
    var open = null;
    (list.tasks || []).forEach(function (t) {
      if (!open && t.status === "open") open = t;
    });
    if (!open) return false;
    root.setAttribute("data-tugas-id", open.id);
    var pos = root.querySelector("[data-tugas-posisi]");
    var q = root.querySelector("[data-tugas-pertanyaan]");
    if (pos) {
      pos.textContent = "Tugas " + open.number + " dari " + list.total + " · ";
      var pts = document.createElement("span");
      pts.setAttribute("data-tugas-poin", "");
      pts.textContent = open.currentPoints;
      pos.appendChild(pts);
      pos.appendChild(document.createTextNode(" poin"));
    }
    if (q) q.textContent = open.question;
    document.dispatchEvent(new CustomEvent("lab:tugas", { detail: open }));
    return true;
  }

  async function doSpawn() {
    say("Menyiapkan bilik...", null);
    var wantKotak = Boolean(kotakBox && kotakBox.checked);
    if (wantKotak) say("Menyiapkan bilik dan Kotak Serang. Desktop butuh sekitar 15 detik...", null);
    var r = await call("/instance", "POST", { kotak: wantKotak });
    if (!r.ok || !r.data.instance) {
      say(r.data.message || "Bilik belum bisa dijalankan. Coba lagi sebentar lagi.", "galat");
      return;
    }
    var minutes = r.data.instance.remainingMinutes || 60;
    if (openLink) openLink.href = r.data.instance.fakeAddress || r.data.labUrl || "#";
    setBilik(true, minutes);
    startTimer(minutes * 60);
    setAction("flag", "Kirim flag");
    var hasKotak = Boolean(r.data.instance.kotak);
    if (kotakLink) kotakLink.hidden = !hasKotak;
    if (wantKotak && !hasKotak) {
      say(
        "Bilik siap, tetapi tanpa Kotak Serang karena bilik ini sudah berjalan sebelumnya. Matikan bilik lalu jalankan lagi bila perlu desktop.",
        "galat",
      );
    } else {
      say(
        "Bilik siap. Sisa waktu " + minutes + " menit." + (hasKotak ? " Kotak Serang bisa dibuka dari zona Bilik." : ""),
        "ok",
      );
    }
    if (input) input.focus();
  }

  async function doFlag() {
    var value = input ? input.value.trim() : "";
    if (!value) {
      say("Isi flag terlebih dulu.", "galat");
      return;
    }
    var r = await call("/submit-flag", "POST", { flag: value });
    if (!r.ok) {
      say(r.data.message || "Flag salah.", "galat");
      return;
    }
    say(r.data.message || "Flag benar.", "ok");
    setAction("lanjut", root.getAttribute("data-lanjut-label") || "Lanjut");
  }

  async function doAnswer() {
    var value = input ? input.value.trim() : "";
    if (!value) {
      say("Isi jawaban terlebih dulu.", "galat");
      return;
    }
    var taskId = root.getAttribute("data-tugas-id");
    var r = await call("/tasks/" + encodeURIComponent(taskId) + "/answer", "POST", {
      answer: value,
    });
    if (!r.ok) {
      say(r.data.message || "Jawaban belum bisa dikirim.", "galat");
      return;
    }
    if (!r.data.correct) {
      say(r.data.message || "Jawaban belum tepat.", "galat");
      return;
    }
    if (input) input.value = "";
    if (r.data.challengeCompleted) {
      say("Jawaban tepat. Semua tugas selesai.", "ok");
      setAction("lanjut", "Lanjut ke Jelaskan");
      document.dispatchEvent(new CustomEvent("lab:tugas", { detail: null }));
      return;
    }
    var list = await call("/tasks", "GET");
    if (list.ok) renderTask(list.data);
    say("Jawaban tepat. Tugas berikutnya terbuka.", "ok");
  }

  async function act() {
    if (busy) return;
    var action = primary.getAttribute("data-aksi");
    if (action === "lanjut") {
      window.location.assign(root.getAttribute("data-next"));
      return;
    }
    busy = true;
    primary.disabled = true;
    try {
      if (action === "spawn") await doSpawn();
      else if (action === "flag") await doFlag();
      else if (action === "jawab") await doAnswer();
    } finally {
      busy = false;
      primary.disabled = false;
    }
  }

  if (form)
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      act();
    });
  primary.addEventListener("click", function (e) {
    if (primary.getAttribute("data-aksi") === "lanjut") {
      e.preventDefault();
      act();
    }
  });

  if (extendBtn) {
    extendBtn.addEventListener("click", async function () {
      extendBtn.disabled = true;
      var r = await call("/instance/extend", "POST");
      extendBtn.disabled = false;
      if (!r.ok) {
        say(r.data.message || "Bilik belum bisa diperpanjang.", "galat");
        return;
      }
      startTimer((r.data.remainingMinutes || 0) * 60);
      say("Bilik diperpanjang. Sisa waktu " + r.data.remainingMinutes + " menit.", "ok");
    });
  }

  if (killBtn) {
    killBtn.addEventListener("click", async function () {
      if (!killBtn.hasAttribute("data-konfirmasi")) {
        killBtn.setAttribute("data-konfirmasi", "true");
        killBtn.textContent = "Klik lagi untuk mematikan";
        killTimer = setTimeout(function () {
          killBtn.removeAttribute("data-konfirmasi");
          killBtn.textContent = "Matikan bilik";
        }, 5000);
        return;
      }
      clearTimeout(killTimer);
      killBtn.removeAttribute("data-konfirmasi");
      killBtn.textContent = "Matikan bilik";
      killBtn.disabled = true;
      var r = await call("/instance/reset", "POST");
      killBtn.disabled = false;
      if (!r.ok) {
        say(r.data.message || "Bilik belum bisa dimatikan.", "galat");
        return;
      }
      stopTimer();
      setBilik(false, 0);
      if (primary.getAttribute("data-aksi") === "flag") setAction("spawn", "Jalankan bilik");
      say("Bilik dimatikan.", "ok");
    });
  }

  // Bilah tab untuk layar sempit: satu zona terlihat, dapat dipakai dengan panah kiri dan kanan.
  var tabs = Array.prototype.slice.call(root.querySelectorAll("[data-tab]"));
  var zones = Array.prototype.slice.call(root.querySelectorAll("[data-zona]"));
  function selectTab(name, focus) {
    tabs.forEach(function (t) {
      var on = t.getAttribute("data-tab") === name;
      t.setAttribute("aria-selected", on ? "true" : "false");
      t.tabIndex = on ? 0 : -1;
      if (on && focus) t.focus();
    });
    zones.forEach(function (z) {
      if (z.getAttribute("data-zona") === name) z.setAttribute("data-aktif", "true");
      else z.removeAttribute("data-aktif");
    });
    document.dispatchEvent(new CustomEvent("lab:tab", { detail: name }));
  }
  if (tabs.length) {
    root.classList.add("lab-js");
    tabs.forEach(function (t, i) {
      t.addEventListener("click", function () {
        selectTab(t.getAttribute("data-tab"), false);
      });
      t.addEventListener("keydown", function (e) {
        if (e.key !== "ArrowRight" && e.key !== "ArrowLeft") return;
        e.preventDefault();
        // Tab yang disembunyikan (Bilik di desktop) dilewati.
        var visible = tabs.filter(function (x) {
          return x.offsetParent !== null;
        });
        var at = visible.indexOf(t);
        var next = e.key === "ArrowRight" ? at + 1 : at - 1;
        selectTab(visible[(next + visible.length) % visible.length].getAttribute("data-tab"), true);
      });
    });
    selectTab("misi", false);
  }

  if (remaining > 0) startTimer(remaining);
})();
