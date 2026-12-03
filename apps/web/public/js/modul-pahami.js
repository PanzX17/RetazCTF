/*
 * Layar Pahami: menampilkan langkah animasi satu per satu atas permintaan mahasiswa (bukan otomatis).
 * Tanpa JS semua langkah tetap terbaca. Saat langkah terakhir tampil, satu permintaan dikirim ke server
 * berisi jumlah langkah dan durasi saja; token CSRF ditambahkan oleh csrf.js.
 */
(function () {
  var root = document.querySelector("[data-animasi]");
  if (!root) return;

  var items = Array.prototype.slice.call(root.querySelectorAll("[data-langkah]"));
  var button = root.querySelector("[data-langkah-berikutnya]");
  var status = root.querySelector("[data-status]");
  var total = items.length;
  var shown = 0;
  var startedAt = Date.now();
  var reported = false;

  function render() {
    items.forEach(function (li, i) {
      li.classList.toggle("is-tampil", i < shown);
      li.classList.toggle("is-aktif", i === shown - 1);
    });
    if (status) {
      status.textContent = shown < total
        ? "Langkah " + shown + " dari " + total
        : "Langkah " + total + " dari " + total + ". Semua langkah sudah ditampilkan.";
    }
    if (button) button.disabled = shown >= total;
  }

  function report() {
    if (reported) return;
    reported = true;
    var seconds = Math.min(3600, Math.max(0, Math.round((Date.now() - startedAt) / 1000)));
    fetch(root.getAttribute("data-url"), {
      method: "POST",
      headers: { "content-type": "application/json", accept: "application/json" },
      credentials: "same-origin",
      body: JSON.stringify({ steps: total, durationSeconds: seconds })
    }).catch(function () { /* pencatatan gagal tidak boleh mengganggu belajar */ });
  }

  function next() {
    if (shown >= total) return;
    shown += 1;
    render();
    if (shown === total) report();
  }

  root.classList.add("modul-animasi-js");
  shown = 1;
  render();
  if (button) button.addEventListener("click", next);
  if (total === 1) report();
})();
